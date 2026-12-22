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

use local_privateai\backend\backend_interface;
use local_privateai\backend\factory;
use local_privateai\local\clients;
use local_privateai\local\context_settings;
use local_privateai\local\policy;
use local_privateai\local\scrubber;
use local_privateai\local\tracer;

/**
 * The question answering pipeline shared by the chat page, the drawer, streaming, web services and the filter.
 *
 * Steps: check settings, limits and academic integrity guards; retrieve permitted course material; add the
 * conversation history; let the model call live tools (at most three rounds); store the turn and log the event.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assistant {
    /** @var string Conversation table. */
    public const TABLE = 'local_privateai_messages';

    /** @var int Maximum tool rounds per answer. */
    private const MAX_TOOL_ROUNDS = 3;

    /** @var context_collector Retrieval. */
    private context_collector $collector;

    /** @var backend_interface|null Chat backend override. */
    private ?backend_interface $backend;

    /** @var int|null Administrator who runs a replay, null for a normal request. */
    private ?int $replayedby = null;

    /**
     * Constructor.
     *
     * @param context_collector|null $collector Retrieval.
     * @param backend_interface|null $backend Chat backend, defaults to the routed backend.
     */
    public function __construct(?context_collector $collector = null, ?backend_interface $backend = null) {
        $this->collector = $collector ?? new context_collector(null, factory::for_purpose('embed'));
        $this->backend = $backend;
    }

    /**
     * Normalise request options.
     *
     * @param string $question Question.
     * @param array $options Keys: userid, courseid, cmid, contextid, mode, prompt, remember, component, trace.
     * @return array
     */
    public static function normalise(string $question, array $options): array {
        global $USER;
        $mode = (string)($options['mode'] ?? '');
        return [
            'question' => trim($question),
            'userid' => (int)($options['userid'] ?? $USER->id),
            'courseid' => (int)($options['courseid'] ?? 0),
            'cmid' => (int)($options['cmid'] ?? 0),
            'contextid' => (int)($options['contextid'] ?? 0),
            'mode' => $mode,
            'prompt' => trim((string)($options['prompt'] ?? '')),
            'remember' => (bool)($options['remember'] ?? true),
            'component' => (string)($options['component'] ?? 'local_privateai'),
            'trace' => !empty($options['trace']),
        ];
    }

    /**
     * The context whose settings apply to a request.
     *
     * @param array $r Normalised request.
     * @return \context
     */
    public static function settings_context(array $r): \context {
        if ($r['cmid']) {
            return \context_module::instance($r['cmid']);
        }
        if ($r['contextid']) {
            $context = \context::instance_by_id($r['contextid'], IGNORE_MISSING);
            if ($context && $context->get_course_context(false)) {
                return $context;
            }
        }
        if ($r['courseid'] && $r['courseid'] !== (int)SITEID) {
            return \context_course::instance($r['courseid']);
        }
        return \context_system::instance();
    }

    /**
     * Answer a question.
     *
     * @param string $question Question.
     * @param array $options See normalise().
     * @param callable|null $onevent Receives (string $type, mixed $data) for "sources", "token", "tool" and "done" when
     *                               streaming; null for a blocking answer.
     * @return array Keys: answer, sources (list of index, label, url), messageid, mode, and traceid when asked for.
     */
    public function answer(string $question, array $options = [], ?callable $onevent = null): array {
        $r = self::normalise($question, $options);
        $context = self::settings_context($r);
        return tracer::run(
            $r['component'],
            $this->replayedby === null ? 'chat' : 'replay',
            $this->replayedby ?? $r['userid'],
            $context,
            function (tracer $trace) use ($r, $context, $onevent): array {
                $result = $this->process($r, $context, $trace, $onevent);
                return $r['trace'] ? $result + ['traceid' => $trace->id] : $result;
            }
        );
    }

    /**
     * Answer a question the way a user would get it, without storing anything for that user. The caller checks that the
     * administrator may see what the user sees.
     *
     * @param string $question Question.
     * @param array $options See normalise(). The conversation so far is never used.
     * @param int $adminid Administrator who runs the replay; owns the trace and the usage record.
     * @return array See answer().
     */
    public function replay(string $question, array $options, int $adminid): array {
        $this->replayedby = $adminid;
        try {
            return $this->answer($question, ['remember' => false] + $options);
        } finally {
            $this->replayedby = null;
        }
    }

    /**
     * Run the stages of a request.
     *
     * @param array $r Normalised request.
     * @param \context $context Settings context.
     * @param tracer $trace Trace.
     * @param callable|null $onevent Event callback.
     * @return array See answer().
     */
    private function process(array $r, \context $context, tracer $trace, ?callable $onevent): array {
        $settings = context_settings::resolve($context);
        if ($r['mode'] === '') {
            $r['mode'] = (string)$settings['defaultmode'];
        }
        $trace->span('breakers', function () use ($r, $context): void {
            if (!config::is_enabled()) {
                throw new \moodle_exception('error:disabled', 'local_privateai');
            }
            policy::require_open($r['userid'], $context);
        });
        $trace->span('access', fn() => $this->check_allowed($r, $context, $settings));

        if (prompt_builder::is_blocked($r['question'], $settings)) {
            $answer = get_string('blockedtopic', 'local_privateai');
            if ($onevent) {
                $onevent('sources', []);
                $onevent('token', $answer);
            }
            return $trace->span('record', fn() => $this->finish($r, $context, $answer, [], $onevent));
        }

        $courseid = $r['courseid'] ?: (int)($context->get_course_context(false)?->instanceid ?? 0);
        $chunks = $trace->span('retrieve', fn() => $this->retrieve($r, $courseid, $settings));
        $sources = self::sources($chunks);
        if ($onevent) {
            $onevent('sources', $sources);
        }

        $extra = $r['mode'] === 'checkpoint' && $r['prompt'] !== ''
            ? "Checkpoint question from the teacher:\n" . $r['prompt'] : '';
        $messages = $trace->span('build', function () use ($r, $settings, $chunks, $extra, $courseid): array {
            $messages = [['role' => 'system', 'content' => prompt_builder::system($r['mode'], $settings, $chunks, $extra)]];
            if ($r['remember'] && in_array($r['mode'], ['tutor', 'socratic'], true)) {
                $messages = array_merge($messages, $this->history($r['userid'], $courseid));
            }
            $messages[] = ['role' => 'user', 'content' => $r['question']];
            tracer::note(['messages' => count($messages)]);
            return $messages;
        });
        $scrubber = scrubber::is_enabled() ? $trace->span('scrub', function () use (&$messages, $r, $context): scrubber {
            $scrubber = scrubber::for_request($r['userid'], $context);
            $messages = $scrubber->scrub_messages($messages);
            tracer::note(['scrubbed' => $scrubber->replaced()]);
            return $scrubber;
        }) : null;

        $tools = [];
        if (!empty($settings['feature_chat'])) {
            $tools = agent_tools::get_available($r['userid'], $courseid);
            if (empty($settings['feature_teachertools'])) {
                unset($tools['get_missing_submissions']);
            }
        }
        // Under the Grounded-Only Lock an answer needs a source: course material, or the learner's own data from a tool.
        $needstool = !$chunks && policy::is_grounded_only();
        if ($needstool && !$tools) {
            $answer = get_string('notincourse', 'local_privateai');
            if ($onevent) {
                $onevent('token', $answer);
            }
            return $trace->span('record', fn() => $this->finish($r, $context, $answer, [], $onevent));
        }
        $backend = $this->backend ?? factory::for_purpose('chat', $r['component']);
        $options = $tools ? ['tools' => agent_tools::definitions($tools)] : [];

        $start = microtime(true);
        $result = [];
        try {
            for ($round = 0; $round <= self::MAX_TOOL_ROUNDS; $round++) {
                if ($round === self::MAX_TOOL_ROUNDS) {
                    // Last round: no more tools, so the model has to answer.
                    $options = [];
                }
                // Nothing is streamed before a tool ran, because an answer without a source is replaced below.
                $result = $trace->span('infer', function () use (
                    $backend,
                    $messages,
                    $options,
                    $onevent,
                    $needstool,
                    $scrubber
                ): array {
                    if (!$onevent || $needstool) {
                        $result = $backend->chat($messages, $options);
                    } else {
                        $emit = fn(string $text) => $onevent('token', $text);
                        // Placeholders are replaced by the real details before the learner sees a word.
                        $result = $backend->chat_stream(
                            $messages,
                            $scrubber ? fn(string $t) => $scrubber->stream($t, $emit) : $emit,
                            $options
                        );
                        $scrubber?->flush($emit);
                    }
                    tracer::note($result);
                    return $result;
                });
                if (empty($result['tool_calls']) || !$options) {
                    break;
                }
                $needstool = false;
                $messages[] = ['role' => 'assistant', 'content' => $result['content'], 'tool_calls' => $result['tool_calls']];
                $answers = $trace->span('tools', function () use ($result, $tools, $r, $courseid, $onevent, $scrubber): array {
                    $answers = [];
                    foreach ($result['tool_calls'] as $call) {
                        if ($onevent) {
                            $onevent('tool', $call['name']);
                        }
                        $arguments = $scrubber ? (array)$scrubber->restore_value($call['arguments']) : $call['arguments'];
                        $content = agent_tools::execute($tools, $call['name'], $arguments, $r['userid'], $courseid);
                        $answers[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'name' => $call['name'],
                            'content' => $scrubber ? $scrubber->scrub((string)$content) : $content];
                    }
                    tracer::note(['toolcalls' => count($answers)]);
                    return $answers;
                });
                $messages = array_merge($messages, $answers);
            }
            clients::log(
                $r['component'],
                'chat',
                $this->replayedby ?? $r['userid'],
                (int)$context->id,
                $backend->get_id(),
                $backend->get_model('chat'),
                $result,
                $start,
                true
            );
        } catch (\Throwable $e) {
            clients::log(
                $r['component'],
                'chat',
                $this->replayedby ?? $r['userid'],
                (int)$context->id,
                $backend->get_id(),
                $backend->get_model('chat'),
                [],
                $start,
                false
            );
            throw $e;
        }
        $answer = $needstool ? '' : trim((string)($result['content'] ?? ''));
        if ($scrubber && $scrubber->replaced() && $answer !== '') {
            $answer = $trace->span('restore', function () use ($scrubber, $answer): string {
                $before = $scrubber->restored();
                $answer = $scrubber->restore($answer);
                tracer::note(['restored' => $scrubber->restored() - $before]);
                return $answer;
            });
        }
        if ($answer === '') {
            $answer = get_string($needstool ? 'notincourse' : 'emptyanswer', 'local_privateai');
            if ($onevent) {
                $onevent('token', $answer);
            }
        }
        return $trace->span('record', fn() => $this->finish($r, $context, $answer, $sources, $onevent));
    }

    /**
     * Find the course material for a request. Course scope follows the request; module scope narrows to one activity.
     *
     * @param array $r Request.
     * @param int $courseid Course, 0 for all courses.
     * @param array $settings Effective settings.
     * @return \stdClass[] Chunks in prompt order.
     */
    private function retrieve(array $r, int $courseid, array $settings): array {
        $query = $r['question'] . ($r['prompt'] !== '' ? "\n" . $r['prompt'] : '');
        $chunks = $this->collector->collect($query, $r['userid'], $courseid, $r['mode'] === 'checkpoint' ? $r['cmid'] : 0);
        $useglobal = !empty($settings['useglobalknowledge']) && config::get('globalknowledge', 1);
        if ($courseid && $courseid !== (int)SITEID && $useglobal) {
            $chunks = array_merge($chunks, $this->collector->collect($query, $r['userid'], (int)SITEID, 0, 2));
        }
        tracer::note([], $chunks ? null : tracer::EMPTY);
        return $chunks;
    }

    /**
     * Store the turn, fire the event and build the result.
     *
     * @param array $r Request.
     * @param \context $context Settings context.
     * @param string $answer Answer.
     * @param array $sources Sources.
     * @param callable|null $onevent Event callback.
     * @return array
     */
    private function finish(array $r, \context $context, string $answer, array $sources, ?callable $onevent): array {
        global $DB;
        if ($this->replayedby !== null) {
            return ['answer' => $answer, 'sources' => $sources, 'messageid' => 0, 'mode' => $r['mode']];
        }
        $courseid = $r['courseid'] ?: (int)($context->get_course_context(false)?->instanceid ?? 0);
        $now = time();
        $messageid = 0;
        if (config::get('storehistory', 1)) {
            $DB->insert_record(self::TABLE, (object)['userid' => $r['userid'], 'courseid' => $courseid, 'role' => 'user',
                'mode' => $r['mode'], 'content' => $r['question'], 'sources' => null, 'timecreated' => $now]);
            $messageid = (int)$DB->insert_record(self::TABLE, (object)['userid' => $r['userid'], 'courseid' => $courseid,
                'role' => 'assistant', 'mode' => $r['mode'], 'content' => $answer, 'sources' => json_encode($sources),
                'timecreated' => $now]);
        }
        $eventcontext = $courseid && $courseid !== (int)SITEID ? \context_course::instance($courseid)
            : \context_user::instance($r['userid']);
        event\question_asked::create([
            'objectid' => $messageid ?: null,
            'context' => $eventcontext,
            'userid' => $r['userid'],
            'other' => ['mode' => $r['mode'], 'cmid' => $r['cmid'], 'sources' => count($sources),
                'component' => $r['component']],
        ])->trigger();
        $result = ['answer' => $answer, 'sources' => $sources, 'messageid' => $messageid, 'mode' => $r['mode']];
        if ($onevent) {
            $onevent('done', ['messageid' => $messageid]);
        }
        return $result;
    }

    /**
     * Throw when the request is not allowed.
     *
     * @param array $r Request.
     * @param \context $context Settings context.
     * @param array $settings Effective settings.
     */
    private function check_allowed(array $r, \context $context, array $settings): void {
        global $DB;
        clients::require_allowed($r['component'], $r['userid']);
        if ($r['question'] === '') {
            throw new \invalid_parameter_exception('Empty question.');
        }
        if (\core_text::strlen($r['question']) > config::max_question_length()) {
            throw new \moodle_exception('error:toolong', 'local_privateai', '', config::max_question_length());
        }
        if ($context->contextlevel != CONTEXT_SYSTEM && !$settings['available']) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        $feature = match ($r['mode']) {
            'socratic' => 'socratic',
            'checkpoint' => 'checkpoints',
            'coach' => 'quizcoach',
            default => 'chat',
        };
        if ($context->contextlevel != CONTEXT_SYSTEM && empty($settings['feature_' . $feature])) {
            throw new \moodle_exception('error:featureoff', 'local_privateai');
        }
        if (!in_array($r['mode'], prompt_builder::CHAT_MODES, true)) {
            throw new \invalid_parameter_exception('Unknown mode.');
        }
        // Never help while the learner has a quiz attempt open in this course (or, from the Dashboard, in any course):
        // otherwise a second browser tab would turn the assistant into an exam aid. Attempts abandoned long ago do
        // not count, so a forgotten attempt cannot switch the assistant off for good.
        $attemptcourse = (int)($r['courseid'] ?: ($context->get_course_context(false)?->instanceid ?? 0));
        if (self::has_open_quiz_attempt($r['userid'], $attemptcourse)) {
            throw new \moodle_exception('error:assessmentactive', 'local_privateai');
        }
        // Hourly site limit and daily course limit.
        $limit = config::rate_limit();
        if (
            $limit && $DB->count_records_select(
                self::TABLE,
                "userid = :u AND role = 'user' AND timecreated > :t",
                ['u' => $r['userid'], 't' => time() - HOURSECS]
            ) >= $limit
        ) {
            throw new \moodle_exception('error:ratelimit', 'local_privateai');
        }
        $daily = (int)($settings['dailylimit'] ?? 0);
        if (
            $daily && $r['courseid'] && $DB->count_records_select(
                self::TABLE,
                "userid = :u AND courseid = :c AND role = 'user' AND timecreated > :t",
                ['u' => $r['userid'], 'c' => $r['courseid'], 't' => time() - DAYSECS]
            ) >= $daily
        ) {
            throw new \moodle_exception('error:dailylimit', 'local_privateai');
        }
    }

    /**
     * Whether a user has a quiz attempt in progress that is still running.
     *
     * @param int $userid User.
     * @param int $courseid Course, or 0 or (int)SITEID for any course.
     * @return bool
     */
    public static function has_open_quiz_attempt(int $userid, int $courseid): bool {
        global $DB;
        $now = time();
        $params = ['userid' => $userid, 'state' => 'inprogress', 'now1' => $now, 'now2' => $now, 'recent' => $now - 4 * HOURSECS];
        $coursesql = '';
        if ($courseid && $courseid !== (int)SITEID) {
            $coursesql = ' AND q.course = :courseid';
            $params['courseid'] = $courseid;
        }
        return $DB->record_exists_sql("SELECT 1
                                         FROM {quiz_attempts} qa
                                         JOIN {quiz} q ON q.id = qa.quiz
                                        WHERE qa.userid = :userid AND qa.state = :state AND qa.preview = 0
                                              AND (q.timeclose = 0 OR q.timeclose > :now1)
                                              AND (qa.timestart > :recent
                                                   OR (q.timelimit > 0 AND qa.timestart + q.timelimit > :now2))
                                              $coursesql", $params);
    }

    /**
     * Recent conversation turns.
     *
     * @param int $userid User id.
     * @param int $courseid Course id, 0 for all courses.
     * @return array Messages, oldest first.
     */
    public function history(int $userid, int $courseid): array {
        global $DB;
        $turns = config::history_turns();
        if (!$turns) {
            return [];
        }
        $rows = $DB->get_records_select(
            self::TABLE,
            'userid = :u AND courseid = :c AND timecreated > :t',
            ['u' => $userid, 'c' => $courseid, 't' => time() - DAYSECS],
            'timecreated DESC, id DESC',
            'id, role, content',
            0,
            $turns * 2
        );
        $messages = [];
        foreach (array_reverse($rows) as $row) {
            $messages[] = ['role' => $row->role === 'assistant' ? 'assistant' : 'user',
                'content' => \core_text::substr((string)$row->content, 0, 2000)];
        }
        return $messages;
    }

    /**
     * Delete a user's conversation in a course.
     *
     * @param int $userid User id.
     * @param int $courseid Course id, 0 for the all-courses conversation.
     * @return int Deleted messages.
     */
    public static function clear(int $userid, int $courseid): int {
        global $DB;
        $count = $DB->count_records(self::TABLE, ['userid' => $userid, 'courseid' => $courseid]);
        $DB->delete_records(self::TABLE, ['userid' => $userid, 'courseid' => $courseid]);
        return $count;
    }

    /**
     * Numbered, de-duplicated source list for the user interface.
     *
     * @param \stdClass[] $chunks Chunks in prompt order.
     * @return array
     */
    public static function sources(array $chunks): array {
        $sources = [];
        foreach (array_values($chunks) as $i => $chunk) {
            $sources[] = ['index' => $i + 1, 'label' => (string)$chunk->sourcelabel, 'url' => (string)($chunk->url ?? '')];
        }
        return $sources;
    }
}
