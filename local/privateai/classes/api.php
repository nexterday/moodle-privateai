<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace local_privateai;

use local_privateai\backend\factory;
use local_privateai\engine\runner;
use local_privateai\local\clients;
use local_privateai\local\context_settings;
use local_privateai\local\engine;
use local_privateai\local\extractor;
use local_privateai\local\material;
use local_privateai\local\media;
use local_privateai\local\model_change;
use local_privateai\local\ocr;
use local_privateai\local\policy;
use local_privateai\local\right_of_way;
use local_privateai\local\schedule_guard;
use local_privateai\local\scrubber;
use local_privateai\local\tracer;
use local_privateai\local\waiting_line;
use local_privateai\local\web_page;
use local_privateai\task\reindex_item;

/**
 * Public service facade for other plugins. This is the supported integration contract.
 *
 * The contract follows semantic versioning through api::VERSION: minor versions only add methods or optional
 * option keys; a major version change is announced in UPGRADING.md one release ahead. Check
 * api::get_capabilities() before using optional features.
 *
 * Every method takes an "options" array. Common keys:
 * - component (string): your component, for routing, quotas and the usage report. Required for third-party calls.
 * - userid (int): the user the call is made for. Defaults to the current user; 0 for automatic work.
 * - context (\context): where the call happens, so per-course and per-activity teacher settings apply.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class api {
    /** @var string Version of this integration contract. */
    public const VERSION = '1.18.0';

    /** @var int Job status: queued. */
    public const JOB_QUEUED = 0;
    /** @var int Job status: running. */
    public const JOB_RUNNING = 1;
    /** @var int Job status: done. */
    public const JOB_DONE = 2;
    /** @var int Job status: failed. */
    public const JOB_FAILED = 3;

    /**
     * Whether the suite is switched on and configured.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return config::is_enabled() && config::endpoint() !== '';
    }

    /**
     * What this installation offers, for feature detection.
     *
     * @param string $component Your plugin. It can have an AI server of its own, so 'local' and 'models' depend on it.
     * @param int $courseid Course, which may try a new chat model. 0 for none.
     * @return array Keys: version, available, local (all inference on private hosts), features (list), models,
     *               media (extensions the hub can listen to, timeout in seconds for one recording, speech with
     *               maxchars and timeout for one text to read aloud, and video and clip, each with timeout for making one),
     *               engine (tasks the Private AI Engine offered at the last check),
     *               documents (extensions of documents, and code with those of program code, that
     *               read_file() can read).
     */
    public static function get_capabilities(string $component = 'local_privateai', int $courseid = 0): array {
        $chat = factory::for_purpose('chat', $component, $courseid);
        $vision = factory::for_purpose('vision', $component, $courseid);
        return [
            'version' => self::VERSION,
            'available' => self::is_available(),
            'local' => $chat->is_local() && factory::for_purpose('embed')->is_local() && $vision->is_local()
                && media::is_local() && engine::is_local() && !model_change::sends_outside(),
            'features' => array_values(array_filter([
                'query', 'stream', 'search', 'embed', 'complete', 'chat', 'complete_structured', 'jobs', 'tools', 'policy',
                'trace', 'scrub', 'nightshift',
                ocr::is_available() ? 'ocr' : null,
                media::is_available() ? 'transcribe' : null,
                media::is_available('speak') ? 'speak' : null,
                media::is_available('render') ? 'render' : null,
                media::is_available('clip') ? 'clip' : null,
                engine::is_available() ? 'engine' : null,
                $vision->get_model('vision') !== '' ? 'vision' : null,
            ])),
            'models' => ['chat' => $chat->get_model('chat'), 'embed' => factory::for_purpose('embed')->get_model('embed'),
                'vision' => $vision->get_model('vision')],
            'media' => media::limits(),
            'engine' => ['tasks' => engine::tasks()],
            'documents' => ['extensions' => extractor::EXTENSIONS, 'code' => extractor::CODE_EXTENSIONS],
        ];
    }

    /**
     * Whether AI, or one feature, is switched on in a context (respects teacher settings).
     *
     * @param \context $context Context.
     * @param string $feature Feature name (see local\context_settings::FEATURES) or empty.
     * @return bool
     */
    public static function is_enabled_for(\context $context, string $feature = ''): bool {
        return self::is_available() && context_settings::is_available($context, $feature);
    }

    /**
     * Whether administrators let a plugin use Private AI, see the page Connected plugins. Calls of a plugin that is switched
     * off are refused in any case; ask before you offer something, or in is_enabled() of your source provider.
     *
     * @param string $component Component of the plugin, for example mod_example.
     * @return bool
     */
    public static function is_client_enabled(string $component): bool {
        return (bool)clients::get_policy($component)['enabled'];
    }

    /**
     * Whether the site-wide breakers let AI answer a user right now. Use it to hide or replace your AI controls; calls
     * are refused with the same message in any case.
     *
     * @param \context|null $context Where the request would happen, null for no particular place.
     * @param int|null $userid User, defaults to the current user. 0 for automatic work.
     * @return array Keys: resting (bool), breaker (pause, lockdown or empty), message (for the user), until (timestamp,
     *               0 when unknown), groundedonly (bool).
     */
    public static function get_policy_state(?\context $context = null, ?int $userid = null): array {
        global $USER;
        return policy::get_state($userid ?? (isloggedin() ? (int)$USER->id : 0), $context);
    }

    /**
     * Whether an exam lockdown is on for any part of the site. Ask this when you answer programs or people the hub does not
     * know: get_policy_state() can only tell for a user of this site.
     *
     * @return bool
     */
    public static function is_exam_lockdown(): bool {
        return policy::get(policy::LOCKDOWN)['active'];
    }

    /**
     * Whether a person has a quiz attempt open right now. Ask this before you let learners talk to a model about anything they
     * like: the assistant is locked during a quiz, and no other plugin should be a way around that.
     *
     * @param \context $context Where the request happens. Attempts in its course count, or in all courses outside of a course.
     * @param int|null $userid User, defaults to the current user.
     * @return bool
     */
    public static function has_open_quiz_attempt(\context $context, ?int $userid = null): bool {
        global $USER;
        $courseid = (int)($context->get_course_context(false)?->instanceid ?? 0);
        return assistant::has_open_quiz_attempt($userid ?? (int)$USER->id, $courseid);
    }

    /**
     * Effective teacher settings in a context (tone, language, guardrails, custom instructions).
     *
     * @param \context $context Context.
     * @return array
     */
    public static function get_settings(\context $context): array {
        return context_settings::resolve($context);
    }

    /**
     * Ask a grounded question as a user (retrieval, access checks, tools and memory included).
     *
     * @param string $question Question.
     * @param array $options Keys: userid, courseid, cmid, contextid, mode (tutor, socratic, checkpoint, coach),
     *                       prompt, remember, component, trace (true adds the X-ray id of the request to the result).
     * @return array Keys: answer, sources, messageid, mode, and traceid when asked for.
     */
    public static function query(string $question, array $options = []): array {
        return (new assistant())->answer($question, $options);
    }

    /**
     * Same as query(), streaming events to a callback: sources, token, tool, done.
     *
     * @param string $question Question.
     * @param callable $onevent Receives (string $type, mixed $data).
     * @param array $options See query().
     * @return array
     */
    public static function stream(string $question, callable $onevent, array $options = []): array {
        return (new assistant())->answer($question, $options, $onevent);
    }

    /**
     * Prepare study material from an activity or a course, for a user who may read it.
     *
     * The material comes from the search index with the access checks of the assistant, never from the browser. What the teacher
     * and the site set applies: features, limits, safety controls, and the lock during a quiz.
     *
     * @param string $tool summary, explain, flashcards, practice or map (needs the Private AI Engine).
     * @param \context $context Course or activity.
     * @param array $options Keys: userid, topic, count, component.
     * @return array Keys: tool, text, items, sources, and html, ready to show. Start local_privateai/study_result for the
     *               cards and questions in it.
     */
    public static function study(string $tool, \context $context, array $options = []): array {
        self::require_available();
        $course = $context->get_course_context(false);
        if (!$course || (int)$course->instanceid === (int)SITEID) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        [$component, $userid] = self::caller($options);
        $result = study_tools::run(
            $tool,
            $userid,
            (int)$course->instanceid,
            (int)$context->contextlevel === CONTEXT_MODULE ? (int)$context->instanceid : 0,
            (string)($options['topic'] ?? ''),
            (int)($options['count'] ?? 5),
            $component
        );
        return $result + ['html' => local\study_view::render($result, $context)];
    }

    /**
     * Search the index as a user, with access checks.
     *
     * @param string $query Query.
     * @param array $options Keys: userid, courseid, cmid, limit, component.
     * @return array List of label, url, text, score, courseid, cmid, source (type of the source, such as page) and
     *               shared. Only show other people what is shared: the rest is for this user or a group, such as own grades.
     */
    public static function search(string $query, array $options = []): array {
        global $USER;
        self::require_available();
        $userid = (int)($options['userid'] ?? $USER->id);
        $context = assistant::settings_context(assistant::normalise($query, $options));
        $component = (string)($options['component'] ?? 'local_privateai');
        $chunks = tracer::run($component, 'search', $userid, $context, function (tracer $trace) use (
            $query,
            $options,
            $userid,
            $context
        ): array {
            $trace->span('breakers', fn() => policy::require_open($userid, $context));
            return $trace->span('retrieve', function () use ($query, $options, $userid): array {
                $chunks = (new context_collector(null, factory::for_purpose('embed')))->collect(
                    $query,
                    $userid,
                    (int)($options['courseid'] ?? 0),
                    (int)($options['cmid'] ?? 0),
                    min(50, max(1, (int)($options['limit'] ?? 10)))
                );
                tracer::note([], $chunks ? null : tracer::EMPTY);
                return $chunks;
            });
        });
        return array_map(fn($c) => ['label' => helper::source_label((string)$c->sourcelabel), 'url' => $c->url,
            'text' => $c->chunktext,
            'score' => (float)$c->score, 'courseid' => (int)$c->courseid, 'cmid' => (int)$c->cmid, 'source' => $c->sourcetype,
            'shared' => !(int)$c->isprivate && !(int)$c->userid && !(int)$c->groupid], $chunks);
    }

    /**
     * Have the content of an activity or course read again in the background, because something your source provider reads
     * has changed. Moodle's own events for activities and courses do this already. Many calls before the next cron run cost
     * one task.
     *
     * @param \context $context Activity, or course for the content outside of activities. Others are ignored.
     */
    public static function refresh_index(\context $context): void {
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext && in_array((int)$context->contextlevel, [CONTEXT_COURSE, CONTEXT_MODULE], true)) {
            $cmid = (int)$context->contextlevel === CONTEXT_MODULE ? (int)$context->instanceid : 0;
            reindex_item::queue((int)$coursecontext->instanceid, $cmid);
        }
    }

    /**
     * The teaching material of an activity as plain text, for a user who works with it.
     *
     * What participants wrote is left out, and so is what only some of them may see: hidden chapters and what belongs to one
     * group. Of a quiz only the description is read, never its questions.
     *
     * @param \context_module $context Activity.
     * @param int $userid User the material is for.
     * @return array[] List of label, text and url. Empty when there is no text.
     * @throws \moodle_exception When the user cannot open the activity, or AI is switched off in it.
     */
    public static function read_activity(\context_module $context, int $userid): array {
        self::require_available();
        return material::of_activity($context, $userid);
    }

    /**
     * The text of a document, see get_capabilities()['documents'].
     *
     * A scan has no text of its own. It is queued for text recognition when the site has that, so ask again later. The hub does
     * not check who may read the file: do that before you call.
     *
     * @param \stored_file $file Document.
     * @return string|null Null while text recognition is still working on it, empty when there is no text.
     */
    public static function read_file(\stored_file $file): ?string {
        self::require_available();
        return material::of_file($file);
    }

    /**
     * The text of a public web page or PDF. Call this from a background task.
     *
     * Only addresses on the internet that Moodle's HTTP security allows are opened, never servers in the network of the site.
     * The other side sees the address of your Moodle server and nothing else.
     *
     * @param string $url Address with http or https.
     * @return array Keys label (title of the page), text and url.
     * @throws \moodle_exception When the page cannot be read, with a message for the user.
     */
    public static function read_url(string $url): array {
        self::require_available();
        return web_page::read($url);
    }

    /**
     * Find out whether an address on the internet still leads somewhere. Call this from a background task. Needs no AI, so it also
     * works while Private AI is switched off. The same addresses are opened as in read_url().
     *
     * @param string $url Address with http or https.
     * @return string ok, gone (the server says the page does not exist), nohost (no server with that name, or this site cannot
     *                look up names) or unknown.
     */
    public static function check_url(string $url): string {
        return web_page::check($url);
    }

    /**
     * Embed texts with the site embedding model. When it runs outside the network of the site and the privacy filter is on,
     * personal details are replaced before the texts are sent.
     *
     * @param string[] $texts Texts.
     * @param array $options Keys: component, userid, context (its course tells whose names to look for).
     * @return array<int, float[]>
     */
    public static function embed(array $texts, array $options = []): array {
        return self::call('embed', $options, static function ($backend) use ($texts, $options): array {
            [, $userid, $context] = self::caller($options);
            $scrubber = scrubber::for_vectors($backend, $userid, $context);
            $texts = $scrubber ? array_map([$scrubber, 'mask'], array_values($texts)) : array_values($texts);
            return ['vectors' => $backend->embed($texts)];
        })['vectors'];
    }

    /**
     * Chat completion with your own messages (no retrieval). Teacher settings are added when a context is given.
     *
     * @param array $messages Messages, see backend\backend_interface.
     * @param array $options Keys: component, userid, context, tools, format, temperature, longtext (true makes room for a prompt
     *                       of up to about 45,000 characters, which needs more memory), ontoken (callable, gets the text
     *                       piece by piece while it is written), trace (true adds the X-ray id of the request to the result).
     * @return array Keys: content, tool_calls, model, prompttokens, completiontokens, finishreason, and traceid when asked for.
     */
    public static function chat(array $messages, array $options = []): array {
        if (!empty($options['context']) && $options['context'] instanceof \context) {
            $settings = context_settings::resolve($options['context']);
            if (trim((string)$settings['instructions']) !== '') {
                array_unshift($messages, ['role' => 'system', 'content' => "Teacher instructions:\n" . $settings['instructions']]);
            }
        }
        if (policy::is_grounded_only()) {
            array_unshift($messages, ['role' => 'system', 'content' => prompt_builder::GROUNDED_ONLY]);
        }
        $chatoptions = array_intersect_key($options, array_flip(['tools', 'format', 'temperature', 'longtext']));
        $ontoken = $options['ontoken'] ?? null;
        return self::call('chat', $options, static function (
            $backend,
            array $scrubbed,
            ?scrubber $scrubber
        ) use (
            $chatoptions,
            $ontoken
        ): array {
            foreach ($scrubber ? ['tools', 'format'] : [] as $name) {
                if (is_array($chatoptions[$name] ?? null)) {
                    $chatoptions[$name] = $scrubber->scrub_definition($chatoptions[$name]);
                }
            }
            if (!is_callable($ontoken)) {
                return (new right_of_way())->chat($backend, $scrubbed, $chatoptions);
            }
            // Placeholders are replaced by the real details before the caller sees a word.
            $write = $scrubber ? static fn(string $piece) => $scrubber->stream($piece, $ontoken) : $ontoken;
            $result = $backend->chat_stream($scrubbed, $write, $chatoptions);
            $scrubber?->flush($ontoken);
            return $result;
        }, $messages);
    }

    /**
     * Generate text from a prompt.
     *
     * @param string $prompt Prompt.
     * @param array $options Keys: system, component, userid, context, temperature, longtext.
     * @return string Text, never empty.
     * @throws \moodle_exception When the server cannot be reached or gives no answer.
     */
    public static function complete(string $prompt, array $options = []): string {
        $messages = [];
        if (!empty($options['system'])) {
            $messages[] = ['role' => 'system', 'content' => (string)$options['system']];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];
        $text = trim((string)self::chat($messages, $options)['content']);
        if ($text === '') {
            // Small models sometimes stop before the first word. Callers would otherwise show or save nothing as a result.
            throw new \moodle_exception('emptyanswer', 'local_privateai');
        }
        return $text;
    }

    /**
     * Generate JSON that follows a schema, decoded.
     *
     * @param string $prompt Prompt.
     * @param array $schema JSON schema of the result (type object).
     * @param array $options See complete().
     * @return array
     * @throws \moodle_exception When the model did not return valid JSON.
     */
    public static function complete_structured(string $prompt, array $schema, array $options = []): array {
        $messages = [];
        if (!empty($options['system'])) {
            $messages[] = ['role' => 'system', 'content' => (string)$options['system']];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt . "\n\nRespond with JSON only."];
        $options['format'] = $schema;
        $options['temperature'] = $options['temperature'] ?? 0.1;
        $options += ['purpose' => 'structured'];
        self::require_available();
        [$component, $userid, $context] = self::caller($options);
        return tracer::run($component, $options['purpose'], $userid, $context, function (tracer $trace) use (
            $messages,
            $options
        ): array {
            $content = (string)self::chat($messages, $options)['content'];
            return $trace->span('validate', function () use ($content): array {
                $content = trim(preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/', '', trim($content)) ?? $content);
                $data = json_decode($content, true);
                if (!is_array($data)) {
                    throw new \moodle_exception('error:structured', 'local_privateai');
                }
                return $data;
            });
        });
    }

    /**
     * Describe an image with the vision model, for example to draft alt text.
     *
     * The privacy filter covers the instruction and the answer. It cannot see what the picture itself shows.
     *
     * @param string $image Image bytes (PNG, JPEG, GIF or WebP).
     * @param string $prompt Instruction.
     * @param array $options Keys: component, userid, context.
     * @return string
     */
    public static function vision_analyze(string $image, string $prompt, array $options = []): string {
        $messages = [['role' => 'user', 'content' => $prompt, 'images' => [base64_encode($image)]]];
        return trim((string)self::look($messages, $options)['content']);
    }

    /**
     * Whether render_pdf() works on this server.
     *
     * @return bool
     */
    public static function can_render_pdf(): bool {
        return local\pdf_pages::renderer() !== '';
    }

    /**
     * Pictures of some pages of a PDF, for vision_analyze() or a task of the engine. Asks no model.
     *
     * @param \stored_file $file PDF.
     * @param int $first First page, from 1.
     * @param int $count Most pages. Pictures need memory, so ask for a few at a time.
     * @return string[] JPEG images with 150 dots per inch. Fewer than asked for when the file ends before.
     */
    public static function render_pdf(\stored_file $file, int $first = 1, int $count = 10): array {
        $path = $file->copy_content_to_temp('local_privateai');
        if (!$path) {
            throw new \moodle_exception('error:ocrfile', 'local_privateai');
        }
        try {
            return local\pdf_pages::render($path, max(1, $first), max(1, min(50, $count)), true);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Put messages with images to the vision model. The privacy filter covers the texts, never the images.
     *
     * @param array $messages Messages, see backend\backend_interface.
     * @param array $options Keys: component, userid, context.
     * @param array $chatoptions Options for the model.
     * @return array See chat().
     */
    private static function look(array $messages, array $options, array $chatoptions = []): array {
        $course = ($options['context'] ?? null)?->get_course_context(false);
        $courseid = $course ? (int)$course->instanceid : 0;
        $backend = factory::for_purpose('vision', (string)($options['component'] ?? 'local_privateai'), $courseid);
        if ($backend->get_model('vision') === '') {
            throw new \moodle_exception('error:novision', 'local_privateai');
        }
        $describe = fn($b, array $scrubbed): array
            => (new right_of_way())->chat($b, $scrubbed, ['model' => $b->get_model('vision')] + $chatoptions);
        return self::call('vision', $options, $describe, $messages);
    }

    /**
     * Whether a feature that needs the Private AI Engine can be used, and what to tell the user when it cannot. Sends no request.
     *
     * @param string $task Task the feature needs, empty for any.
     * @return array Keys ready (bool), message (for the current user, empty when ready) and url (page where the user can solve it,
     *               null when somebody else has to).
     */
    public static function get_engine_state(string $task = ''): array {
        return engine::state($task);
    }

    /**
     * Have the Private AI Engine lead a task. It says what to ask, the hub asks the model with all its safety features, and the
     * engine checks the answers. A task can put many questions to the model, so call this from a background task.
     *
     * The engine gets the input before the privacy filter, which works when the model is called. It never gets the images: it
     * names them by number, and the hub adds them to the question. The privacy filter cannot remove a name from an image, so keep
     * names off them or cover them first, and warn the user when that is not certain.
     *
     * @param string $task Name of the task.
     * @param array $input Input of the task: texts, numbers and lists, without ids of Moodle.
     * @param array $options Keys: component, userid, context, purpose, trace, images (list of \stored_file or image bytes, the
     *                       first one is number 1), maxsteps (highest number of questions to the model).
     * @return array Result of the task, and traceid when asked for. Check it before you store it, and escape it on output.
     * @throws \moodle_exception When no engine is connected, or the task fails.
     */
    public static function run_task(string $task, array $input, array $options = []): array {
        self::require_available();
        [$component, $userid, $context] = self::caller($options);
        $images = array_values($options['images'] ?? []);
        $purpose = (string)($options['purpose'] ?? 'task');
        $modeloptions = ['component' => $component, 'userid' => $userid, 'context' => $context, 'purpose' => $purpose];
        return tracer::run($component, $purpose, $userid, $context, function (tracer $trace) use (
            $task,
            $input,
            $options,
            $component,
            $userid,
            $context,
            $images,
            $modeloptions
        ): array {
            // Before anything leaves Moodle. Every question to the model checks this again.
            self::check_access($trace, $component, $userid, $context);
            $engine = engine::current();
            $send = fn(array $body): array => $trace->span('engine', fn(): array => $engine->step($task, $body));
            $ask = fn(array $messages, ?array $schema, array $wishes): string
                => self::ask_for_engine($messages, $images, $wishes + ($schema ? ['format' => $schema] : []), $modeloptions);
            $steps = (int)($options['maxsteps'] ?? runner::MAX_STEPS);
            $result = (new runner($send, $ask))->run($input, count($images), $steps);
            return empty($options['trace']) ? $result : $result + ['traceid' => $trace->id];
        });
    }

    /**
     * Put a question of the engine to a model.
     *
     * @param array $messages Checked messages, with numbers of images.
     * @param array $images Images of the task.
     * @param array $wishes Options for the model.
     * @param array $options Keys: component, userid, context, purpose.
     * @return string What the model wrote.
     */
    private static function ask_for_engine(array $messages, array $images, array $wishes, array $options): string {
        $looks = false;
        foreach ($messages as $i => $message) {
            foreach ($message['images'] ?? [] as $j => $number) {
                $image = $images[$number - 1];
                $image = $image instanceof \stored_file ? $image->get_content() : (string)$image;
                $messages[$i]['images'][$j] = base64_encode($image);
                $looks = true;
            }
        }
        return (string)($looks ? self::look($messages, $options, $wishes) : self::chat($messages, $wishes + $options))['content'];
    }

    /**
     * Stop a person who uses a plugin much faster than anybody can speak or read. Call this before the work starts, in pages
     * and web services that learners can call as often as they like.
     *
     * @param string $component Your plugin.
     * @param int $userid User.
     * @param int $most Calls of models your plugin may make for this person in an hour.
     * @throws \moodle_exception When there were more.
     */
    public static function require_calls_left(string $component, int $userid, int $most = 300): void {
        local\request_limit::require_calls_left($component, $userid, $most);
    }

    /**
     * Write down what is said in an audio or video file, with times. Needs a media worker, see get_capabilities().
     *
     * A long recording takes minutes or more, so call this from a background task. The hub does not check who may read
     * the file: do that before you call, and before you show the result.
     *
     * @param \stored_file $file Audio or video file.
     * @param array $options Keys: component, userid, context, language (code of the spoken language; without it the setting of
     *                       the connection is used), trace.
     * @return array Keys: text, language, duration (seconds), segments (list of start, end, text), and traceid when asked for.
     * @throws \moodle_exception When no worker is set up, or it cannot read the file.
     */
    public static function transcribe(\stored_file $file, array $options = []): array {
        $language = (string)($options['language'] ?? media::default_language());
        return self::call('transcribe', $options, fn($worker): array => $worker->transcribe($file, $language));
    }

    /**
     * Read a short text aloud. Needs a media worker with a voice, see get_capabilities().
     *
     * A paragraph takes seconds on a graphics card and longer without one, so call this from a background task. Cut longer
     * texts at the end of a sentence and append the pieces to each other: the sound comes without tags for that purpose.
     *
     * @param string $text Plain text, at most get_capabilities()['media']['speech']['maxchars'] characters.
     * @param array $options Keys: component, userid, context, language (code of the language of the text, decides about the
     *                       voice), trace.
     * @return array Keys: audio (MP3), duration (seconds), and traceid when asked for.
     * @throws \moodle_exception When no worker is set up, or it cannot read the text.
     */
    public static function speak(string $text, array $options = []): array {
        $language = (string)($options['language'] ?? '');
        return self::call('speak', $options, fn($worker): array => $worker->speak($text, $language));
    }

    /**
     * Have a video made from a storyboard, sound and pictures. Needs a video worker, see get_capabilities().
     *
     * The worker takes minutes, so the video is only handed in: ask with get_video(), fetch it with fetch_video() and let the
     * worker forget it with remove_video(). Do all of that in background tasks.
     *
     * @param array $storyboard Storyboard as described in SDK.md. It holds nothing about people.
     * @param array $files MP3 sound (string) and pictures (\stored_file) by the names used in the storyboard.
     * @param array $options Keys: component, userid, context, trace.
     * @return array Keys: id (for the other methods), and traceid when asked for.
     * @throws \moodle_exception When no video worker is set up, or it does not take the video.
     */
    public static function render_video(array $storyboard, array $files, array $options = []): array {
        return self::call('render', $options, fn($worker): array => [
            'id' => substr($worker->get_id(), strlen('conn')) . ':' . $worker->submit($storyboard, $files)]);
    }

    /**
     * Have a short silent clip filmed. Needs a connected ComfyUI, see get_capabilities().
     *
     * It takes minutes, so the clip is only asked for: go on with get_video(), fetch_video() and remove_video(), as for videos,
     * in background tasks.
     *
     * @param string $prompt What the clip shows, in English. It holds nothing about people of the site.
     * @param array $options Keys: component, userid, context, trace.
     * @return array Keys: id (for the other methods), seconds (length of the clip), and traceid when asked for.
     * @throws \moodle_exception When ComfyUI is not connected, or does not take the clip.
     */
    public static function make_clip(string $prompt, array $options = []): array {
        return self::call('clip', $options, fn($worker): array => [
            'id' => substr($worker->get_id(), strlen('conn')) . ':' . $worker->submit($prompt),
            'seconds' => $worker->get_seconds()]);
    }

    /**
     * How far a video or clip is. Not counted as an AI call.
     *
     * @param string $id Id from render_video() or make_clip().
     * @return array Keys: status (queued, working, done, failed, or gone when the worker does not know the video), progress
     *               (0 to 100) and error (technical text, empty for none).
     * @throws \moodle_exception When the worker does not answer or is not connected any more.
     */
    public static function get_video(string $id): array {
        [$worker, $videoid] = media::video($id);
        return $worker->state($videoid);
    }

    /**
     * Fetch a finished video or clip.
     *
     * @param string $id Id from render_video() or make_clip().
     * @return string Path of a temporary MP4 file. Store it before the request ends.
     * @throws \moodle_exception When there is no usable video.
     */
    public static function fetch_video(string $id): string {
        [$worker, $videoid] = media::video($id);
        return $worker->fetch($videoid);
    }

    /**
     * Let the worker forget a video or clip, finished or not.
     *
     * @param string $id Id from render_video() or make_clip().
     * @throws \moodle_exception When the worker does not answer or is not connected any more.
     */
    public static function remove_video(string $id): void {
        [$worker, $videoid] = media::video($id);
        $worker->remove($videoid);
    }

    /**
     * Queue a background job. Jobs wait while a breaker keeps AI from answering and run afterwards. Built-in job types:
     * complete, complete_structured, vision_analyze, reindex_course.
     * Register more with the register_extensions hook. Name heavy work with the option "heavy" so it waits for
     * Night-Shift when the site uses it.
     *
     * @param string $component Calling component.
     * @param string $jobtype Job type.
     * @param array $payload Job input (JSON serialisable).
     * @param \context|null $context Context, defaults to system.
     * @param array $options Keys: userid (default current user), notify (send a notification when finished), heavy (kind of
     *                       heavy work, see local\schedule_guard::KINDS, for example grading or video).
     * @return int Job id.
     */
    public static function enqueue_job(
        string $component,
        string $jobtype,
        array $payload,
        ?\context $context = null,
        array $options = []
    ): int {
        global $DB, $USER;
        self::require_available();
        $userid = (int)($options['userid'] ?? (isloggedin() ? $USER->id : 0));
        clients::require_allowed($component, $userid, $context);
        if (!job\registry::get_handler($jobtype)) {
            throw new \moodle_exception('error:unknownjob', 'local_privateai', '', s($jobtype));
        }
        $context = $context ?? \context_system::instance();
        $payload['_notify'] = !empty($options['notify']);
        if (!empty($options['heavy'])) {
            if (!in_array($options['heavy'], schedule_guard::KINDS, true)) {
                throw new \coding_exception('Unknown kind of heavy work: ' . $options['heavy']);
            }
            $payload['_heavy'] = (string)$options['heavy'];
        }
        $now = time();
        $jobid = (int)$DB->insert_record('local_privateai_jobs', (object)[
            'component' => $component,
            'jobtype' => $jobtype,
            'userid' => $userid,
            'contextid' => $context->id,
            'status' => self::JOB_QUEUED,
            'payload' => json_encode($payload),
            'attempts' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $task = new task\batch_worker();
        $task->set_custom_data(['jobid' => $jobid]);
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task);
        event\job_queued::create(['objectid' => $jobid, 'context' => $context, 'userid' => helper::actor(),
            'relateduserid' => $userid ?: null, 'other' => ['component' => $component, 'jobtype' => $jobtype]])->trigger();
        return $jobid;
    }

    /**
     * For your own ad hoc tasks: whether AI work may run now, on this server. When it may not, a copy of the task is queued
     * for later, so just return from execute().
     *
     * Heavy work waits for a worker node the administrator named, for the safety controls and, with the option "heavy",
     * for Night-Shift. Jobs queued with enqueue_job() are checked already.
     *
     * @param \core\task\adhoc_task $task The running task. The copy keeps its custom data, user and component.
     * @param array $options Keys: userid (user the work is for, defaults to 0 for automatic work), context, heavy (kind of heavy
     *                       work, see local\schedule_guard::KINDS, for example video).
     * @return bool False when the task was queued again.
     */
    public static function may_run(\core\task\adhoc_task $task, array $options = []): bool {
        if (!node_guard::enforce_or_requeue($task)) {
            return false;
        }
        $context = ($options['context'] ?? null) instanceof \context ? $options['context'] : null;
        if (policy::get_block((int)($options['userid'] ?? 0), $context)) {
            policy::defer($task);
            return false;
        }
        $heavy = (string)($options['heavy'] ?? '');
        return $heavy === '' || schedule_guard::enforce_or_defer($task, $heavy);
    }

    /**
     * A job with decoded payload and result.
     *
     * @param int $jobid Job id.
     * @return \stdClass|null
     */
    public static function get_job(int $jobid): ?\stdClass {
        global $DB;
        $job = $DB->get_record('local_privateai_jobs', ['id' => $jobid]);
        if (!$job) {
            return null;
        }
        foreach (['id', 'userid', 'contextid', 'status', 'attempts', 'timecreated', 'timemodified'] as $field) {
            $job->$field = (int)$job->$field;
        }
        $job->payload = json_decode((string)$job->payload, true) ?: [];
        $job->result = $job->result !== null ? json_decode((string)$job->result, true) : null;
        return $job;
    }

    /**
     * Run a backend call with availability checks, quotas, usage logging and a trace. Chat messages pass the scrubber:
     * personal details are replaced before the call and put back in the result.
     *
     * @param string $purpose chat, embed, vision, transcribe, speak, render or clip.
     * @param array $options Options with component, userid, context, trace.
     * @param callable $call Receives the backend or media worker, the scrubbed messages and the scrubber (or null).
     *                       Returns the result.
     * @param array $messages Chat messages, empty for other purposes.
     * @return array
     */
    private static function call(string $purpose, array $options, callable $call, array $messages = []): array {
        self::require_available();
        [$component, $userid, $context] = self::caller($options);
        // A question to the assistant is a chat too, and only questions count towards the limits of a person.
        $logpurpose = (string)($options['purpose'] ?? ($purpose === 'chat' ? 'text' : $purpose));
        return tracer::run($component, $logpurpose, $userid, $context, function (tracer $trace) use (
            $purpose,
            $logpurpose,
            $options,
            $component,
            $userid,
            $context,
            $call,
            $messages
        ): array {
            self::check_access($trace, $component, $userid, $context);
            $scrubber = $messages && scrubber::is_enabled() ? $trace->span('scrub', function () use (
                &$messages,
                $userid,
                $context
            ): scrubber {
                $scrubber = scrubber::for_request($userid, $context);
                $messages = $scrubber->scrub_messages($messages);
                tracer::note(['scrubbed' => $scrubber->replaced()]);
                return $scrubber;
            }) : null;
            $course = $context ? $context->get_course_context(false) : false;
            $backend = isset(media::PURPOSES[$purpose]) ? media::current($purpose)
                : factory::for_purpose($purpose, $component, $course ? (int)$course->instanceid : 0);
            $waits = false;
            if ($purpose === 'chat' || $purpose === 'vision') {
                // Programs behind the gateway have no user, and nobody knows whether a person waits for them.
                $waits = $userid && waiting_line::enter($userid);
                (new right_of_way())->wait();
            }
            $start = microtime(true);
            $result = [];
            $success = false;
            try {
                $result = $trace->span('infer', function () use ($call, $backend, $messages, $scrubber): array {
                    $result = $call($backend, $messages, $scrubber);
                    tracer::note($result);
                    return $result;
                });
                $success = true;
                if ($scrubber && $scrubber->replaced()) {
                    $result = $trace->span('restore', fn(): array => self::restore($scrubber, $result));
                }
            } finally {
                if ($waits) {
                    waiting_line::leave($userid);
                }
                clients::log(
                    $component,
                    $logpurpose,
                    $userid,
                    $context ? (int)$context->id : 0,
                    $backend->get_id(),
                    $backend->get_model($purpose),
                    $result,
                    $start,
                    $success
                );
            }
            return empty($options['trace']) ? $result : $result + ['traceid' => $trace->id];
        });
    }

    /**
     * Throw unless the safety controls, the settings of the course and those of the plugin allow a call.
     *
     * @param tracer $trace Open trace.
     * @param string $component Calling component.
     * @param int $userid User, 0 for automatic work.
     * @param \context|null $context Context.
     */
    private static function check_access(tracer $trace, string $component, int $userid, ?\context $context): void {
        $trace->span('breakers', fn() => policy::require_open($userid, $context));
        $trace->span('access', function () use ($component, $userid, $context): void {
            if ($context && $context->get_course_context(false) && !context_settings::is_available($context)) {
                throw new \moodle_exception('error:notavailablehere', 'local_privateai');
            }
            clients::require_allowed($component, $userid, $context);
        });
    }

    /**
     * Put personal details back into a chat result.
     *
     * @param scrubber $scrubber Scrubber of the request.
     * @param array $result Result with content and tool calls.
     * @return array
     */
    private static function restore(scrubber $scrubber, array $result): array {
        $before = $scrubber->restored();
        if (isset($result['content']) && is_string($result['content'])) {
            $result['content'] = $scrubber->restore($result['content']);
        }
        if (!empty($result['tool_calls']) && is_array($result['tool_calls'])) {
            $result['tool_calls'] = $scrubber->restore_value($result['tool_calls']);
        }
        tracer::note(['restored' => $scrubber->restored() - $before]);
        return $result;
    }

    /**
     * Who makes a call, for whom and where.
     *
     * @param array $options Options with component, userid, context.
     * @return array Component, user id (0 for automatic work) and context or null.
     */
    private static function caller(array $options): array {
        global $USER;
        return [
            (string)($options['component'] ?? 'local_privateai'),
            (int)($options['userid'] ?? (isloggedin() ? $USER->id : 0)),
            ($options['context'] ?? null) instanceof \context ? $options['context'] : null,
        ];
    }

    /**
     * Throw when the suite is off.
     */
    private static function require_available(): void {
        if (!self::is_available()) {
            throw new \moodle_exception('error:disabled', 'local_privateai');
        }
    }
}
