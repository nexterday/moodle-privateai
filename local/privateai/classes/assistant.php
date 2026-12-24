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
use local_privateai\local\desk\question_facts;
use local_privateai\local\policy;
use local_privateai\local\passages;
use local_privateai\local\request_limit;
use local_privateai\local\scrubber;
use local_privateai\local\stated_facts;
use local_privateai\local\tracer;
use local_privateai\local\waiting_line;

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
     * @param callable|null $onevent Receives (string $type, mixed $data) for "sources", "cards", "token", "tool" and "done"
     *                               when streaming; null for a blocking answer.
     * @return array Keys: answer, sources (list of index, label, url), cards (calculations), messageid, mode, nosource
     *               (whether the model names none), and traceid when asked for.
     */
    public function answer(string $question, array $options = [], ?callable $onevent = null): array {
        $r = self::normalise($question, $options);
        $context = self::settings_context($r);
        if ($this->replayedby === null) {
            return $this->answer_in_line($r, $context, $onevent);
        }
        return $this->answer_now($r, $context, $onevent);
    }

    /**
     * Answer, and let others know that somebody waits until the first word is there.
     *
     * @param array $r Normalised request.
     * @param \context $context Settings context.
     * @param callable|null $onevent Event callback.
     * @return array See answer().
     */
    private function answer_in_line(array $r, \context $context, ?callable $onevent): array {
        waiting_line::enter($r['userid']);
        $waiting = true;
        $leave = function () use (&$waiting, $r): void {
            if ($waiting) {
                $waiting = false;
                waiting_line::leave($r['userid']);
            }
        };
        try {
            return $this->answer_now($r, $context, $onevent ? function (string $type, $data) use ($onevent, $leave): void {
                if ($type === 'token') {
                    $leave();
                }
                $onevent($type, $data);
            } : null);
        } finally {
            $leave();
        }
    }

    /**
     * Answer inside a trace.
     *
     * @param array $r Normalised request.
     * @param \context $context Settings context.
     * @param callable|null $onevent Event callback.
     * @return array See answer().
     */
    private function answer_now(array $r, \context $context, ?callable $onevent): array {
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

        $checkpoint = $r['mode'] === 'checkpoint' ? $r['prompt'] : '';
        if (prompt_builder::is_blocked($r['question'] . "\n" . $checkpoint, $settings)) {
            $answer = get_string('blockedtopic', 'local_privateai');
            if ($onevent) {
                $onevent('sources', []);
                $onevent('token', $answer);
            }
            return $trace->span('record', fn() => $this->finish($r, $context, $answer, null, $onevent));
        }

        $courseid = $r['courseid'] ?: (int)($context->get_course_context(false)?->instanceid ?? 0);
        $chunks = $trace->span('retrieve', fn() => $this->retrieve($r, $courseid, $settings));
        $sources = passages::describe($chunks);
        if ($onevent) {
            $onevent('sources', $sources);
        }

        // The browser sends the checkpoint question along, so it is no more than what a learner can write.
        $asked = $checkpoint === '' ? $r['question']
            : "Checkpoint question:\n$checkpoint\n\nAnswer of the learner:\n" . $r['question'];
        $messages = $trace->span('build', function () use ($r, $settings, $chunks, $asked, $courseid): array {
            $messages = [['role' => 'system', 'content' => prompt_builder::system($r['mode'], $settings, $chunks)]];
            if ($r['remember'] && in_array($r['mode'], ['tutor', 'socratic'], true)) {
                $messages = array_merge($messages, $this->history($r['userid'], $courseid));
            }
            $messages[] = ['role' => 'user', 'content' => $asked];
            tracer::note(['messages' => count($messages)]);
            return $messages;
        });
        $written = array_filter($messages, static fn(array $message): bool => $message['role'] === 'user');
        $facts = new stated_facts(array_column($written, 'content'), array_map(static fn(\stdClass $chunk): array
            => ['name' => $chunk->sourcelabel, 'text' => $chunk->chunktext, 'url' => $chunk->url ?? ''], $chunks));
        $cards = [];
        $owndata = null;
        $scrubber = scrubber::is_enabled() ? $trace->span('scrub', function () use (&$messages, $r, $context): scrubber {
            $scrubber = scrubber::for_request($r['userid'], $context);
            $messages = $scrubber->scrub_messages($messages);
            tracer::note(['scrubbed' => $scrubber->replaced()]);
            return $scrubber;
        }) : null;

        $tools = self::tools($r, $courseid, $settings);
        if (isset($tools['explain_grade']) && question_facts::asks_about_total($r['question'])) {
            // The card answers this alone. Models that skip the tool make up how the total is calculated.
            $done = agent_tools::execute(
                $tools,
                'explain_grade',
                ['course' => $r['question']],
                $r['userid'],
                $courseid,
                $facts
            );
            $cards[] = $done['card'];
            $owndata = $done['links'];
            unset($tools['explain_grade']);
            $messages[0]['content'] .= "\n" . json_decode($done['content'])->note;
            if ($onevent) {
                $onevent('cards', $cards);
            }
        }
        // Under the Grounded-Only Lock an answer needs a source: course material, or the learner's own data from a tool.
        $needstool = !$chunks && $owndata === null && policy::is_grounded_only();
        if ($needstool && !$tools) {
            $answer = get_string('notincourse', 'local_privateai');
            if ($onevent) {
                $onevent('token', $answer);
            }
            return $trace->span('record', fn() => $this->finish($r, $context, $answer, null, $onevent));
        }
        $backend = $this->backend ?? factory::for_purpose('chat', $r['component'], $courseid);
        $options = $tools ? ['tools' => agent_tools::definitions($tools)] : [];
        if ($hint = agent_tools::calculation_hint($tools)) {
            $messages[0]['content'] .= "\n" . $hint;
        }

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
                if (empty($result['tool_calls']) && $options && trim((string)$result['content']) === '') {
                    // Small models sometimes fail to write the call of a tool. They answer when there is none.
                    $options = [];
                    continue;
                }
                if (empty($result['tool_calls']) || !$options) {
                    break;
                }
                $messages[] = ['role' => 'assistant', 'content' => $result['content'], 'tool_calls' => $result['tool_calls']];
                $answers = $trace->span('tools', function () use (
                    $result,
                    $tools,
                    $r,
                    $courseid,
                    $onevent,
                    $scrubber,
                    $facts,
                    &$cards,
                    &$needstool,
                    &$owndata
                ): array {
                    $answers = [];
                    foreach ($result['tool_calls'] as $call) {
                        if ($onevent) {
                            $onevent('tool', $call['name']);
                        }
                        $arguments = $scrubber ? (array)$scrubber->restore_value($call['arguments']) : $call['arguments'];
                        $done = agent_tools::execute($tools, $call['name'], $arguments, $r['userid'], $courseid, $facts);
                        $content = $done['content'];
                        // A calculation is no source: 1 + 1 must not open the way to an answer without one.
                        $needstool = $needstool && !$done['issource'];
                        $owndata = $done['issource'] ? array_merge($owndata ?? [], $done['links']) : $owndata;
                        if ($done['card']) {
                            // A second try takes the place of the first.
                            $cards = array_filter($cards, static fn(array $card): bool
                                => $card['possible'] || $card['title'] !== $done['card']['title']);
                            $cards[] = $done['card'];
                        }
                        $answers[] = ['role' => 'tool', 'tool_call_id' => $call['id'], 'name' => $call['name'],
                            'content' => $scrubber ? $scrubber->scrub((string)$content) : $content];
                    }
                    tracer::note(['toolcalls' => count($answers)]);
                    return $answers;
                });
                $messages = array_merge($messages, $answers);
                if ($cards && !$needstool && $onevent) {
                    $onevent('cards', array_values($cards));
                }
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
        $cards = $needstool ? [] : array_values($cards);
        $answer = $needstool ? '' : trim((string)($result['content'] ?? ''));
        if ($scrubber && $scrubber->replaced() && $answer !== '') {
            $answer = $trace->span('restore', function () use ($scrubber, $answer): string {
                $before = $scrubber->restored();
                $answer = $scrubber->restore($answer);
                tracer::note(['restored' => $scrubber->restored() - $before]);
                return $answer;
            });
        }
        if ($owndata !== null) {
            $sources = array_merge(passages::own_data($owndata), $sources);
        }
        if ($answer === '') {
            $sources = null;
            $answer = get_string($needstool ? 'notincourse' : 'emptyanswer', 'local_privateai');
            if ($onevent) {
                $onevent('token', $answer);
            }
        }
        return $trace->span('record', fn() => $this->finish($r, $context, $answer, $sources, $onevent, $cards));
    }

    /**
     * Tools for a request.
     *
     * @param array $r Request.
     * @param int $courseid Course, 0 for all courses.
     * @param array $settings Effective settings.
     * @return tool\tool_interface[]
     */
    private static function tools(array $r, int $courseid, array $settings): array {
        if (empty($settings['feature_chat'])) {
            return [];
        }
        $tools = agent_tools::get_available($r['userid'], $courseid);
        if (empty($settings['feature_teachertools'])) {
            unset($tools['get_missing_submissions']);
        }
        if ($r['mode'] !== 'tutor') {
            // Where learners should find the solution themselves, nothing calculates it for them.
            unset($tools['calculate']);
        }
        return $tools;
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
        if (in_array($r['mode'], ['tutor', 'socratic'], true) && isset(self::tools($r, $courseid, $settings)['get_requirements'])) {
            $scope = context_collector::resolve_scope($r['userid'], $courseid);
            // They stand last, next to the question, because small models overlook what stands before a longer text.
            $chunks = array_merge($chunks, question_facts::find($r['question'], $r['userid'], $scope));
        }
        $useglobal = !empty($settings['useglobalknowledge']) && config::get('globalknowledge', 1);
        if ($courseid && $courseid !== (int)SITEID && $useglobal) {
            $chunks = array_merge($chunks, $this->collector->collect($query, $r['userid'], (int)SITEID, 0, 2));
        }
        if (!$courseid) {
            // Two courses can both have a lab report, so each text names its course.
            foreach ($chunks as $chunk) {
                if ((int)$chunk->courseid && (int)$chunk->courseid !== (int)SITEID) {
                    $chunk->sourcelabel .= ' (' . format_string(get_course((int)$chunk->courseid)->fullname) . ')';
                }
            }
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
     * @param array[]|null $sources Sources, null when the answer is not from the model.
     * @param callable|null $onevent Event callback.
     * @param array[] $cards Calculations.
     * @return array
     */
    private function finish(
        array $r,
        \context $context,
        string $answer,
        ?array $sources,
        ?callable $onevent,
        array $cards = []
    ): array {
        global $DB;
        $result = ['answer' => $answer, 'sources' => $sources ?? [], 'cards' => $cards, 'messageid' => 0, 'mode' => $r['mode'],
            'nosource' => passages::names_none($answer, $sources, $cards)];
        if ($this->replayedby !== null) {
            return $result;
        }
        $courseid = $r['courseid'] ?: (int)($context->get_course_context(false)?->instanceid ?? 0);
        $now = time();
        $messageid = 0;
        if (config::get('storehistory', 1)) {
            $DB->insert_record(self::TABLE, (object)['userid' => $r['userid'], 'courseid' => $courseid, 'role' => 'user',
                'mode' => $r['mode'], 'content' => $r['question'], 'sources' => null, 'timecreated' => $now]);
            $messageid = (int)$DB->insert_record(self::TABLE, (object)['userid' => $r['userid'], 'courseid' => $courseid,
                'role' => 'assistant', 'mode' => $r['mode'], 'content' => $answer,
                'sources' => $sources === null ? null : json_encode($sources),
                'cards' => $cards ? json_encode($cards) : null, 'timecreated' => $now]);
        }
        $eventcontext = $courseid && $courseid !== (int)SITEID ? \context_course::instance($courseid)
            : \context_user::instance($r['userid']);
        event\question_asked::create([
            'objectid' => $messageid ?: null,
            'context' => $eventcontext,
            'userid' => $r['userid'],
            'other' => ['mode' => $r['mode'], 'cmid' => $r['cmid'], 'sources' => count($sources ?? []),
                'component' => $r['component']],
        ])->trigger();
        $result['messageid'] = $messageid;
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
        clients::require_allowed($r['component'], $r['userid'], $context);
        if ($r['question'] === '') {
            throw new \invalid_parameter_exception('Empty question.');
        }
        if (\core_text::strlen($r['question']) > config::max_question_length()) {
            throw new \moodle_exception('error:toolong', 'local_privateai', '', config::max_question_length());
        }
        if ($r['userid'] && !self::may_ask($r['userid'], $context)) {
            throw new \moodle_exception('error:nocourseaccess', 'local_privateai');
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
        if ($r['userid'] && $this->replayedby === null) {
            request_limit::require_left($r['userid'], $context, $settings);
        }
    }

    /**
     * Whether a person may use the assistant. Guests share one account, so they would share a conversation as well.
     *
     * @param int $userid User.
     * @param \context $context Course or activity, or the site for a question about all courses.
     * @return bool
     */
    private static function may_ask(int $userid, \context $context): bool {
        if (isguestuser($userid)) {
            return false;
        }
        return has_capability('local/privateai:use', $context, $userid)
            || ($context->contextlevel == CONTEXT_SYSTEM && context_collector::get_accessible_course_ids($userid));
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
        [$opensql, $params] = self::open_attempt_sql($userid);
        $coursesql = '';
        if ($courseid && $courseid !== (int)SITEID) {
            $coursesql = ' AND q.course = :courseid';
            $params['courseid'] = $courseid;
        }
        return $DB->record_exists_sql("SELECT 1
                                         FROM {quiz_attempts} qa
                                         JOIN {quiz} q ON q.id = qa.quiz
                                        WHERE $opensql $coursesql", $params);
    }

    /**
     * SQL condition for the running attempts of a user, with the tables quiz_attempts as qa and quiz as q.
     *
     * Moodle keeps the end of an attempt in timecheckstate and includes the extra time of a person or group there.
     *
     * @param int $userid User.
     * @return array SQL and parameters.
     */
    public static function open_attempt_sql(int $userid): array {
        $now = time();
        $sql = "qa.userid = :userid AND qa.state = :state AND qa.preview = 0
                AND (qa.timecheckstate IS NULL OR qa.timecheckstate = 0 OR qa.timecheckstate > :now1)
                AND (qa.timestart > :recent
                     OR (q.timelimit > 0 AND qa.timestart + q.timelimit > :now2)
                     OR (qa.timecheckstate > :now3 AND EXISTS (
                         SELECT 1
                           FROM {quiz_overrides} qo
                          WHERE qo.quiz = q.id AND qo.timelimit > 0
                                AND (qo.userid = qa.userid OR qo.groupid IN (
                                    SELECT gm.groupid FROM {groups_members} gm WHERE gm.userid = qa.userid)))))";
        return [$sql, ['userid' => $userid, 'state' => 'inprogress', 'now1' => $now, 'now2' => $now, 'now3' => $now,
            'recent' => $now - 4 * HOURSECS]];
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
}
