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
use local_privateai\local\clients;
use local_privateai\local\context_settings;
use local_privateai\local\ocr;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\local\scrubber;
use local_privateai\local\tracer;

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
    public const VERSION = '1.7.0';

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
     * @return array Keys: version, available, local (all inference on private hosts), features (list), models.
     */
    public static function get_capabilities(): array {
        $chat = factory::for_purpose('chat');
        $vision = factory::for_purpose('vision');
        return [
            'version' => self::VERSION,
            'available' => self::is_available(),
            'local' => $chat->is_local() && factory::for_purpose('embed')->is_local() && $vision->is_local(),
            'features' => array_values(array_filter([
                'query', 'stream', 'search', 'embed', 'complete', 'chat', 'complete_structured', 'jobs', 'tools', 'policy',
                'trace', 'scrub', 'nightshift',
                ocr::is_available() ? 'ocr' : null,
                $vision->get_model('vision') !== '' ? 'vision' : null,
            ])),
            'models' => ['chat' => $chat->get_model('chat'), 'embed' => factory::for_purpose('embed')->get_model('embed'),
                'vision' => $vision->get_model('vision')],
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
     * Search the index as a user, with access checks.
     *
     * @param string $query Query.
     * @param array $options Keys: userid, courseid, cmid, limit, component.
     * @return array List of label, url, text, score, courseid, cmid.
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
        return array_map(fn($c) => ['label' => $c->sourcelabel, 'url' => $c->url, 'text' => $c->chunktext,
            'score' => (float)$c->score, 'courseid' => (int)$c->courseid, 'cmid' => (int)$c->cmid], $chunks);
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
     * @param array $options Keys: component, userid, context, tools, format, temperature, trace (true adds the X-ray id of the
     *                       request to the result).
     * @return array Keys: content, tool_calls, model, prompttokens, completiontokens, and traceid when asked for.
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
        $chatoptions = array_intersect_key($options, array_flip(['tools', 'format', 'temperature']));
        return self::call('chat', $options, fn($backend, array $scrubbed) => $backend->chat($scrubbed, $chatoptions), $messages);
    }

    /**
     * Generate text from a prompt.
     *
     * @param string $prompt Prompt.
     * @param array $options Keys: system, component, userid, context, temperature.
     * @return string
     */
    public static function complete(string $prompt, array $options = []): string {
        $messages = [];
        if (!empty($options['system'])) {
            $messages[] = ['role' => 'system', 'content' => (string)$options['system']];
        }
        $messages[] = ['role' => 'user', 'content' => $prompt];
        return trim((string)self::chat($messages, $options)['content']);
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
        $backend = factory::for_purpose('vision', (string)($options['component'] ?? 'local_privateai'));
        if ($backend->get_model('vision') === '') {
            throw new \moodle_exception('error:novision', 'local_privateai');
        }
        $messages = [['role' => 'user', 'content' => $prompt, 'images' => [base64_encode($image)]]];
        $describe = fn($b, array $scrubbed): array => $b->chat($scrubbed, ['model' => $b->get_model('vision')]);
        $result = self::call('vision', $options, $describe, $messages);
        return trim((string)$result['content']);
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
        clients::require_allowed($component, $userid);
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
     * @param string $purpose chat, embed or vision.
     * @param array $options Options with component, userid, context, trace.
     * @param callable $call Receives the backend and the scrubbed messages, and returns the result array.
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
            $trace->span('breakers', fn() => policy::require_open($userid, $context));
            $trace->span('access', function () use ($component, $userid, $context): void {
                if ($context && $context->get_course_context(false) && !context_settings::is_available($context)) {
                    throw new \moodle_exception('error:notavailablehere', 'local_privateai');
                }
                clients::require_allowed($component, $userid);
            });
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
            $backend = factory::for_purpose($purpose, $component);
            $start = microtime(true);
            $result = [];
            $success = false;
            try {
                $result = $trace->span('infer', function () use ($call, $backend, $messages): array {
                    $result = $call($backend, $messages);
                    tracer::note($result);
                    return $result;
                });
                $success = true;
                if ($scrubber && $scrubber->replaced()) {
                    $result = $trace->span('restore', fn(): array => self::restore($scrubber, $result));
                }
            } finally {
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
