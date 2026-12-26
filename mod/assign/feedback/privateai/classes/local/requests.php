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

namespace assignfeedback_privateai\local;

use assignfeedback_privateai\task\draft_submission;

/**
 * Submissions that wait for drafts in the background. Finished ones leave the list, failed ones stay with the reason.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class requests {
    /** @var string Table. */
    public const TABLE = 'assignfeedback_privateai_reqs';

    /** @var string Status: waiting or being worked on. */
    public const QUEUED = 'queued';

    /** @var string Status: given up. */
    public const FAILED = 'failed';

    /**
     * Ask for drafts for the submissions of learners.
     *
     * @param \assign $assign Assignment.
     * @param int[] $learnerids Learners. Those without a submission or with a complete draft are left out.
     * @param int $graderid Who asks.
     * @param bool $ungraded Whether to leave out submissions that have a grade.
     * @return int Number of submissions.
     */
    public static function add(\assign $assign, array $learnerids, int $graderid, bool $ungraded = false): int {
        global $DB;
        $criteria = criterion::all($assign);
        // Cron drops the work of somebody whose account was closed, so another teacher can ask for it again.
        $waiting = $DB->get_records_sql_menu(
            "SELECT r.submission, r.id
               FROM {" . self::TABLE . "} r
               JOIN {user} u ON u.id = r.requestedby
              WHERE r.assignment = :assignment AND r.status = :status AND u.deleted = 0 AND u.suspended = 0
                    AND u.auth <> :nologin",
            ['assignment' => $assign->get_instance()->id, 'status' => self::QUEUED, 'nologin' => 'nologin']
        );
        $count = 0;
        foreach ($learnerids as $learnerid) {
            $submission = gate::submission($assign, (int)$learnerid);
            if (!gate::is_submitted($submission) || isset($waiting[$submission->id])) {
                continue;
            }
            if (($ungraded && self::is_graded($assign, (int)$learnerid, $submission)) || !drafts::missing($submission, $criteria)) {
                continue;
            }
            $waiting[$submission->id] = self::queue($assign, $submission, (int)$learnerid, $graderid);
            $count++;
        }
        return $count;
    }

    /**
     * Put a submission on the list.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission.
     * @param int $learnerid Learner, or one member of the group.
     * @param int $graderid Who asks.
     * @return int Request.
     */
    private static function queue(\assign $assign, \stdClass $submission, int $learnerid, int $graderid): int {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        self::forget((int)$submission->id);
        $now = time();
        $id = (int)$DB->insert_record(self::TABLE, (object)['assignment' => $assign->get_instance()->id,
            'submission' => $submission->id, 'userid' => (int)$submission->userid, 'requestedby' => $graderid,
            'status' => self::QUEUED, 'attempts' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        draft_submission::queue($id, $learnerid);
        $transaction->allow_commit();
        return $id;
    }

    /**
     * Whether a submission has a grade.
     *
     * @param \assign $assign Assignment.
     * @param int $learnerid Learner.
     * @param \stdClass $submission Submission.
     * @return bool
     */
    private static function is_graded(\assign $assign, int $learnerid, \stdClass $submission): bool {
        $grade = $assign->get_user_grade($learnerid, false, (int)$submission->attemptnumber);
        return $grade && $grade->grade !== null && $grade->grade >= 0;
    }

    /**
     * A request that waits.
     *
     * @param int $id Request.
     * @return \stdClass|null
     */
    public static function get_waiting(int $id): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'status' => self::QUEUED]) ?: null;
    }

    /**
     * The request for a submission.
     *
     * @param int $submissionid Submission.
     * @return \stdClass|null
     */
    public static function of_submission(int $submissionid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['submission' => $submissionid]) ?: null;
    }

    /**
     * Take a submission off the list.
     *
     * @param int $submissionid Submission.
     */
    public static function forget(int $submissionid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['submission' => $submissionid]);
    }

    /**
     * Take everything that waits in an assignment off the list. A submission that is being read right now is finished.
     *
     * @param int $assignmentid Assignment.
     * @param int[]|null $submissions Only these submissions, null for all.
     */
    public static function cancel(int $assignmentid, ?array $submissions = null): void {
        global $DB;
        [$only, $params] = self::only($submissions);
        $DB->delete_records_select(self::TABLE, 'assignment = :assignment AND status = :status' . $only, $params + [
            'assignment' => $assignmentid, 'status' => self::QUEUED]);
    }

    /**
     * Limit a query to some submissions.
     *
     * @param int[]|null $submissions Submissions, null for all.
     * @return array [SQL that starts with AND or is empty, parameters]
     */
    public static function only(?array $submissions): array {
        global $DB;
        if ($submissions === null) {
            return ['', []];
        }
        [$sql, $params] = $DB->get_in_or_equal($submissions, SQL_PARAMS_NAMED, 'only', true, 0);
        return [" AND submission $sql", $params];
    }

    /**
     * Count a try that went wrong.
     *
     * @param \stdClass $request Request.
     * @return int Tries so far.
     */
    public static function count_attempt(\stdClass $request): int {
        global $DB;
        $attempts = (int)$request->attempts + 1;
        $DB->update_record(self::TABLE, (object)['id' => $request->id, 'attempts' => $attempts, 'timemodified' => time()]);
        return $attempts;
    }

    /**
     * A request is done. Tell the teacher once nothing they asked for in this assignment waits any more.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $request Request.
     * @param string $error Why it failed, empty when it did not.
     */
    public static function finish(\assign $assign, \stdClass $request, string $error = ''): void {
        global $DB;
        if ($error === '') {
            $DB->delete_records(self::TABLE, ['id' => $request->id]);
        } else {
            $DB->update_record(self::TABLE, (object)['id' => $request->id, 'status' => self::FAILED,
                'error' => \core_text::substr($error, 0, 1000), 'timemodified' => time()]);
        }
        $mine = ['assignment' => $request->assignment, 'requestedby' => $request->requestedby];
        if (!$DB->record_exists(self::TABLE, $mine + ['status' => self::QUEUED])) {
            self::notify($assign, (int)$request->requestedby, $DB->count_records(self::TABLE, $mine + ['status' => self::FAILED]));
        }
    }

    /**
     * State of an assignment.
     *
     * @param int $assignmentid Assignment.
     * @param int[]|null $submissions Only these submissions, null for all.
     * @return array Keys waiting (number), failed (number) and reasons (list of text and number).
     */
    public static function summary(int $assignmentid, ?array $submissions = null): array {
        global $DB;
        [$only, $params] = self::only($submissions);
        $where = 'assignment = :assignment AND status = :status' . $only;
        $params += ['assignment' => $assignmentid];
        $reasons = [];
        foreach ($DB->get_records_select(self::TABLE, $where, $params + ['status' => self::FAILED], 'id') as $request) {
            $reasons[$request->error] = ($reasons[$request->error] ?? 0) + 1;
        }
        return [
            'waiting' => $DB->count_records_select(self::TABLE, $where, $params + ['status' => self::QUEUED]),
            'failed' => array_sum($reasons),
            'reasons' => array_map(
                static fn(string $text, int $number): array => ['text' => $text, 'number' => $number],
                array_keys($reasons),
                array_values($reasons)
            ),
        ];
    }

    /**
     * Tell a teacher that their drafts are finished. The message names no learner.
     *
     * @param \assign $assign Assignment.
     * @param int $graderid Teacher.
     * @param int $failed Number of submissions without a draft.
     */
    private static function notify(\assign $assign, int $graderid, int $failed): void {
        $user = \core_user::get_user($graderid);
        if (!$user || $user->deleted || $user->suspended) {
            return;
        }
        $context = $assign->get_context();
        $language = $user->lang ?: null;
        $text = static fn(string $key, mixed $a = null): string
            => get_string_manager()->get_string($key, gate::COMPONENT, $a, $language);
        $name = format_string($assign->get_instance()->name, true, ['context' => $context, 'escape' => false]);
        $message = new \core\message\message();
        $message->component = gate::COMPONENT;
        $message->name = 'draftsfinished';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $text('message:subject', $name);
        $message->fullmessage = $text('message:body', $name) . ($failed ? "\n\n" . $text('message:failed', $failed) : '');
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->courseid = $assign->get_course()->id;
        $message->contexturl = (new \moodle_url(
            '/mod/assign/feedback/privateai/overview.php',
            ['id' => $assign->get_course_module()->id]
        ))->out(false);
        $message->contexturlname = $text('overview');
        message_send($message);
    }
}
