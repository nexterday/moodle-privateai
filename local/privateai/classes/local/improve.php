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

namespace local_privateai\local;

use local_privateai\api;
use local_privateai\event\answer_improved;
use local_privateai\helper;
use local_privateai\server_exception;

/**
 * Improving weak answers of the assistant: finds them, tries a change, and keeps what is needed to undo it.
 *
 * A try changes nothing. Texts of learners follow the rules of the course insights: no names, and nothing in small groups.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class improve {
    /** @var string Table of the changes. */
    public const TABLE = 'local_privateai_fixes';

    /** @var string Capability. */
    public const CAPABILITY = 'local/privateai:configure';

    /** @var string Task of the engine that says why an answer was weak. */
    public const TASK = 'explain_answer';

    /** @var string Change: an answer of the teacher. */
    public const ANSWER = 'answer';

    /** @var string Change: the instructions of the assistant in this course. */
    public const INSTRUCTIONS = 'instructions';

    /** @var string Change that can only be tried here: another model. */
    public const MODEL = 'model';

    /** @var int Test questions that are asked before and after a change. */
    public const TESTS = 10;

    /** @var int Days to look back. */
    private const DAYS = 90;

    /** @var int Below this percentage an answer to a test question is weak. */
    private const WEAK = 50;

    /** @var int Longest text of a change. */
    private const LONGEST = 5000;

    /** @var int Questions a teacher can try within an hour. */
    private const PER_HOUR = 100;

    /** @var int Changes that are listed. */
    private const LISTED = 50;

    /**
     * Questions with weak answers.
     *
     * @param \context_course $context Course.
     * @return array[] Keys: question, cmid, why (text).
     */
    public static function questions(\context_course $context): array {
        $courseid = (int)$context->instanceid;
        $since = time() - self::DAYS * DAYSECS;
        $found = [];
        $add = static function (string $question, string $why, int $cmid = 0) use (&$found): void {
            $found[\core_text::strtolower(trim($question))] ??= ['question' => $question, 'cmid' => $cmid,
                'why' => get_string('improve:why_' . $why, 'local_privateai')];
        };
        if (
            has_capability('local/privateai:viewinsights', $context) && context_settings::is_available($context, 'insights')
                && insights::shows_questions($courseid, $since)
        ) {
            foreach (insights::reported($courseid, $since) as $question) {
                $add($question, 'reported');
            }
            foreach (insights::unanswered($courseid, $since) as $question) {
                $add($question, 'unanswered');
            }
        }
        foreach (self::weak_tests($courseid) as $result) {
            $add($result->question, 'test', (int)$result->cmid);
        }
        return array_values($found);
    }

    /**
     * Test questions the current model answered badly in its last test.
     *
     * @param int $courseid Course.
     * @return \stdClass[]
     */
    private static function weak_tests(int $courseid): array {
        global $DB;
        [$connectionid, $model] = explode('|', evaluation::current(), 2);
        $runs = $DB->get_records(evaluation::TABLE, ['courseid' => $courseid, 'status' => evaluation::DONE, 'model' => $model,
            'connectionid' => (int)$connectionid], 'id DESC', 'id', 0, 1);
        return $runs ? $DB->get_records_select(
            evaluation::RESULTS,
            'runid = :runid AND scored = 1 AND (grounded < :low OR citations < :few)',
            ['runid' => (int)reset($runs)->id, 'low' => self::WEAK, 'few' => self::WEAK],
            'id'
        ) : [];
    }

    /**
     * Changes a user may make here.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool[] By kind.
     */
    public static function kinds(\context_course $context, int $userid): array {
        return [
            self::ANSWER => context_settings::is_available($context, teacher_questions::FEATURE)
                && has_capability(teacher_questions::CAPABILITY, $context, $userid)
                && isset(teacher_questions::audiences($context, $userid)[teacher_questions::COURSE]),
            self::INSTRUCTIONS => context_settings::group_overridable('guardrails')
                && has_capability(self::CAPABILITY, $context, $userid),
            self::MODEL => has_capability('local/privateai:manage', \context_system::instance(), $userid),
        ];
    }

    /**
     * Refuse a change a user may not make.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @param string $kind Kind.
     */
    private static function require_kind(\context_course $context, int $userid, string $kind): void {
        if (empty(self::kinds($context, $userid)[$kind])) {
            throw new \moodle_exception('improve:notallowed', 'local_privateai');
        }
    }

    /**
     * Ask a question, as it is now or with a change. Nothing is saved.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param string $question Question.
     * @param int $cmid Activity a good answer cites, 0 for any.
     * @param string $kind Change, empty for none.
     * @param string $value New text or model.
     * @return array See evaluation::try_out().
     */
    public static function try_out(
        \context_course $context,
        int $userid,
        string $question,
        int $cmid = 0,
        string $kind = '',
        string $value = ''
    ): array {
        global $DB;
        $question = trim($question);
        $most = \local_privateai\config::max_question_length();
        if ($question === '' || \core_text::strlen($question) > $most) {
            throw new \moodle_exception($question === '' ? 'improve:empty' : 'error:toolong', 'local_privateai', '', $most);
        }
        $change = ['cmid' => $cmid];
        if ($kind !== '') {
            self::require_kind($context, $userid, $kind);
            $value = $kind === self::MODEL ? $value : self::clean($value, $kind === self::ANSWER);
            $change[$kind === self::MODEL ? 'candidate' : $kind] = $value;
        }
        $select = 'userid = :userid AND purpose = :purpose AND timecreated > :since';
        $params = ['userid' => $userid, 'purpose' => 'evaluate', 'since' => time() - HOURSECS];
        if (
            $DB->count_records_select('local_privateai_usage', $select, $params) >= self::PER_HOUR
                && !has_capability('local/privateai:manage', \context_system::instance(), $userid)
        ) {
            throw new \moodle_exception('error:ratelimit', 'local_privateai');
        }
        $result = evaluation::try_out((int)$context->instanceid, $userid, $question, $change);
        if (trim((string)$result['answer']) === '') {
            throw new \moodle_exception('emptyanswer', 'local_privateai');
        }
        return $result;
    }

    /**
     * Text of a change.
     *
     * @param string $value Text.
     * @param bool $needed Whether it cannot be empty.
     * @return string
     */
    private static function clean(string $value, bool $needed): string {
        $value = trim(fix_utf8($value));
        if (($needed && $value === '') || \core_text::strlen($value) > self::LONGEST) {
            throw new \moodle_exception($value === '' ? 'improve:empty' : 'improve:toolong', 'local_privateai', '', self::LONGEST);
        }
        return $value;
    }

    /**
     * Why an answer was weak. Needs the engine; without it teachers judge for themselves.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param string $question Question.
     * @param array $result Result of try_out().
     * @return array Keys: cause (missing, overlooked, none or empty) and evidence (sentences).
     */
    public static function explain(\context_course $context, int $userid, string $question, array $result): array {
        $nothing = ['cause' => '', 'evidence' => []];
        if (!api::get_engine_state(self::TASK)['ready']) {
            return $nothing;
        }
        try {
            $found = api::run_task(self::TASK, [
                'question' => $question,
                'answer' => \core_text::substr($result['answer'], 0, 12000),
                'passages' => array_map(static fn(array $passage): array => [
                    'name' => \core_text::substr($passage['name'], 0, 300),
                    'text' => \core_text::substr($passage['text'], 0, 8000),
                ], array_slice($result['passages'], 0, 12)),
            ], ['userid' => $userid, 'context' => $context]);
        } catch (\Throwable $e) {
            // The comparison is useful without the reason.
            debugging('local_privateai: no reason for a weak answer: ' . server_exception::detail_of($e), DEBUG_DEVELOPER);
            return $nothing;
        }
        $cause = in_array($found['cause'] ?? '', ['missing', 'overlooked', 'none'], true) ? $found['cause'] : '';
        $evidence = array_filter(array_column((array)($found['evidence'] ?? []), 'text'), 'is_string');
        return ['cause' => $cause, 'evidence' => array_values($evidence)];
    }

    /**
     * Make a change that was tried.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param string $question Question.
     * @param string $kind ANSWER or INSTRUCTIONS.
     * @param string $value New text.
     * @return int Id of the change.
     */
    public static function apply(\context_course $context, int $userid, string $question, string $kind, string $value): int {
        global $DB;
        if (!in_array($kind, [self::ANSWER, self::INSTRUCTIONS], true)) {
            throw new \invalid_parameter_exception('This change cannot be made here.');
        }
        self::require_kind($context, $userid, $kind);
        $value = self::clean($value, $kind === self::ANSWER);
        $question = self::clean($question, true);
        $fix = (object)['courseid' => (int)$context->instanceid, 'kind' => $kind, 'question' => $question, 'itemid' => 0,
            'oldvalue' => null, 'newvalue' => $value, 'usermodified' => $userid, 'timecreated' => time()];
        $transaction = $DB->start_delegated_transaction();
        if ($kind === self::ANSWER) {
            $data = (object)['question' => $question, 'answer' => $value, 'audience' => teacher_questions::COURSE, 'timeend' => 0];
            $fix->itemid = teacher_questions::answer($context, $userid, $data, []);
        } else {
            $fix->oldvalue = context_settings::get_overrides((int)$context->id)[self::INSTRUCTIONS] ?? null;
            context_settings::save_overrides($context, [self::INSTRUCTIONS => $value]);
        }
        $fix->id = (int)$DB->insert_record(self::TABLE, $fix);
        $transaction->allow_commit();
        answer_improved::create(['objectid' => $fix->id, 'context' => $context, 'userid' => helper::actor(),
            'other' => ['action' => 'applied', 'kind' => $kind]])->trigger();
        return $fix->id;
    }

    /**
     * Undo a change.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @param int $id Change.
     */
    public static function undo(\context_course $context, int $userid, int $id): void {
        global $DB;
        $fix = $DB->get_record(self::TABLE, ['id' => $id, 'courseid' => (int)$context->instanceid], '*', MUST_EXIST);
        self::require_kind($context, $userid, $fix->kind);
        if (!self::is_current($context, $fix)) {
            throw new \moodle_exception('improve:changedsince', 'local_privateai');
        }
        $transaction = $DB->start_delegated_transaction();
        if ($fix->kind === self::ANSWER) {
            teacher_questions::withdraw($context, $userid, (int)$fix->itemid);
        } else {
            context_settings::save_overrides($context, [self::INSTRUCTIONS => $fix->oldvalue]);
        }
        $DB->delete_records(self::TABLE, ['id' => $id]);
        $transaction->allow_commit();
        answer_improved::create(['objectid' => $id, 'context' => $context, 'userid' => helper::actor(),
            'other' => ['action' => 'undone', 'kind' => $fix->kind]])->trigger();
    }

    /**
     * Whether a change is still as it was made. Undoing it would otherwise take away the work of somebody else.
     *
     * @param \context_course $context Course.
     * @param \stdClass $fix Change.
     * @return bool
     */
    private static function is_current(\context_course $context, \stdClass $fix): bool {
        global $DB;
        if ($fix->kind === self::INSTRUCTIONS) {
            return (context_settings::get_overrides((int)$context->id)[self::INSTRUCTIONS] ?? null) === (string)$fix->newvalue;
        }
        return $DB->get_field(
            teacher_questions::ANSWERS,
            'answer',
            ['id' => $fix->itemid, 'courseid' => (int)$context->instanceid, 'shared' => 1]
        ) === $fix->newvalue;
    }

    /**
     * Changes of a course, the newest first.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @return array Context of local_privateai/improve_changes.
     */
    public static function export_changes(\context_course $context, int $userid): array {
        global $DB;
        $kinds = self::kinds($context, $userid);
        $changes = [];
        $fixes = $DB->get_records(self::TABLE, ['courseid' => (int)$context->instanceid], 'id DESC', '*', 0, self::LISTED);
        foreach ($fixes as $fix) {
            $current = self::is_current($context, $fix);
            $changes[] = [
                'id' => (int)$fix->id,
                'question' => $fix->question,
                'kind' => get_string('improve:kind_' . $fix->kind, 'local_privateai'),
                'value' => $fix->newvalue,
                'time' => userdate((int)$fix->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'canundo' => $current && !empty($kinds[$fix->kind]),
                'outdated' => !$current,
            ];
        }
        return ['changes' => $changes, 'haschanges' => (bool)$changes];
    }

    /**
     * The page of a course.
     *
     * @param \context_course $context Course.
     * @param int $userid Teacher.
     * @return array Context of local_privateai/improve.
     */
    public static function export(\context_course $context, int $userid): array {
        $courseid = (int)$context->instanceid;
        $kinds = self::kinds($context, $userid);
        $current = evaluation::current();
        $models = [];
        foreach ($kinds[self::MODEL] ? array_diff_key(evaluation::candidates(), [$current => 1]) : [] as $key => $name) {
            $models[] = ['key' => $key, 'name' => $name];
        }
        $questions = self::questions($context);
        $url = static fn(string $path, array $params): string => (new \moodle_url($path, $params))->out(false);
        $tests = array_slice(array_values(golden_set::get_all($courseid)), 0, self::TESTS);
        return [
            'courseid' => $courseid,
            'questions' => $questions,
            'hasquestions' => (bool)$questions,
            'minlearners' => insights::MIN_LEARNERS,
            'days' => self::DAYS,
            'cananswer' => $kinds[self::ANSWER],
            'caninstruct' => $kinds[self::INSTRUCTIONS],
            'instructions' => (string)context_settings::resolve($context)[self::INSTRUCTIONS],
            'models' => $models,
            'hasmodels' => (bool)$models,
            'courseurl' => $url('/course/view.php', ['id' => $courseid]),
            'modelsurl' => $kinds[self::MODEL] ? $url('/local/privateai/models.php', []) : '',
            'testsurl' => $url('/local/privateai/golden_questions.php', ['courseid' => $courseid]),
            'tests' => array_map(static fn(\stdClass $test): array
                => ['question' => $test->question, 'cmid' => (int)$test->cmid], $tests),
            'testcount' => count($tests),
            'engine' => api::get_engine_state(self::TASK)['ready'],
        ] + self::export_changes($context, $userid);
    }
}
