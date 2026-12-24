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

use assignfeedback_privateai\event\draft_approved;
use assignfeedback_privateai\event\draft_created;

/**
 * Drafts of feedback. Only graders see them.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class drafts {
    /** @var string Table. */
    public const TABLE = 'assignfeedback_privateai_drafts';

    /** @var string Status: waiting for a grader. */
    public const DRAFT = 'draft';

    /** @var string Status: a grader took it into the feedback and saved. */
    public const APPROVED = 'approved';

    /** @var int How long drafts are kept. */
    public const KEEP = 180 * DAYSECS;

    /**
     * Store a draft in place of an earlier one.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission.
     * @param criterion $criterion Criterion.
     * @param array $data Fields of the draft.
     * @return \stdClass
     */
    public static function store(\assign $assign, \stdClass $submission, criterion $criterion, array $data): \stdClass {
        global $DB;
        $key = ['submission' => $submission->id, 'method' => $criterion->method, 'criterionid' => $criterion->id];
        $record = (object)($key + $data + ['assignment' => $assign->get_instance()->id, 'userid' => (int)$submission->userid,
            'status' => self::DRAFT, 'approvedby' => 0, 'timeapproved' => 0]);
        $lock = \core\lock\lock_config::get_lock_factory(gate::COMPONENT)->get_lock('draft' . implode('-', $key), 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $record->id = (int)$DB->get_field(self::TABLE, 'id', $key);
            if ($record->id) {
                $DB->update_record(self::TABLE, $record);
            } else {
                unset($record->id);
                $record->id = $DB->insert_record(self::TABLE, $record);
            }
        } finally {
            $lock->release();
        }
        draft_created::create_from_draft($assign, $record, CLI_SCRIPT && !PHPUNIT_TEST ? 0 : (int)$record->draftedby)->trigger();
        return self::get((int)$record->id);
    }

    /**
     * A draft.
     *
     * @param int $id Id.
     * @return \stdClass
     */
    private static function get(int $id): \stdClass {
        global $DB;
        return self::cast($DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Drafts for a submission that still fit the way the assignment is graded.
     *
     * @param int $submissionid Submission.
     * @param criterion[] $criteria Criteria by id.
     * @return \stdClass[] By criterion id.
     */
    public static function of_submission(int $submissionid, array $criteria): array {
        global $DB;
        $drafts = [];
        foreach ($DB->get_records(self::TABLE, ['submission' => $submissionid]) as $record) {
            $criterion = $criteria[(int)$record->criterionid] ?? null;
            if ($criterion && $criterion->method === $record->method) {
                $drafts[$criterion->id] = self::cast($record);
            }
        }
        return $drafts;
    }

    /**
     * Whether a draft was made before the learner changed the work.
     *
     * @param \stdClass $draft Draft.
     * @param \stdClass $submission Submission.
     * @return bool
     */
    public static function is_outdated(\stdClass $draft, \stdClass $submission): bool {
        return $draft->timemodified < (int)$submission->timemodified;
    }

    /**
     * Criteria that have no draft for the present state of the work.
     *
     * @param \stdClass $submission Submission.
     * @param criterion[] $criteria Criteria by id.
     * @return criterion[]
     */
    public static function missing(\stdClass $submission, array $criteria): array {
        $drafts = self::of_submission((int)$submission->id, $criteria);
        return array_filter($criteria, static fn(criterion $criterion): bool => !isset($drafts[$criterion->id])
            || self::is_outdated($drafts[$criterion->id], $submission));
    }

    /**
     * Note that a grader took drafts into the feedback and saved it.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission that is graded.
     * @param int[] $ids Drafts. Those of other submissions are ignored.
     * @param int $graderid Grader.
     */
    public static function approve(\assign $assign, \stdClass $submission, array $ids, int $graderid): void {
        global $DB;
        foreach ($DB->get_records(self::TABLE, ['submission' => $submission->id, 'status' => self::DRAFT]) as $draft) {
            if (in_array((int)$draft->id, $ids, true)) {
                $draft->status = self::APPROVED;
                $draft->approvedby = $graderid;
                $draft->timeapproved = time();
                $DB->update_record(self::TABLE, $draft);
                draft_approved::create_from_draft($assign, $draft, $graderid)->trigger();
            }
        }
    }

    /**
     * Number of submissions of an assignment that have drafts.
     *
     * @param int $assignmentid Assignment.
     * @param int[]|null $submissions Only these submissions, null for all.
     * @return int
     */
    public static function count_submissions(int $assignmentid, ?array $submissions = null): int {
        global $DB;
        [$only, $params] = requests::only($submissions);
        return $DB->count_records_sql(
            'SELECT COUNT(DISTINCT submission) FROM {' . self::TABLE . '} WHERE assignment = :id' . $only,
            $params + ['id' => $assignmentid]
        );
    }

    /**
     * Remove drafts nobody needs any more.
     *
     * @return int Number of drafts.
     */
    public static function clean_up(): int {
        global $DB;
        $select = 'timemodified < :before OR NOT EXISTS (SELECT 1 FROM {assign_submission} s WHERE s.id = submission)';
        $params = ['before' => time() - self::KEEP];
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        $DB->delete_records_select(self::TABLE, $select, $params);
        return $count;
    }

    /**
     * Give the fields their types.
     *
     * @param \stdClass $record Record.
     * @return \stdClass
     */
    private static function cast(\stdClass $record): \stdClass {
        foreach (['id', 'submission', 'criterionid', 'incomplete', 'draftedby', 'timemodified'] as $field) {
            $record->$field = (int)$record->$field;
        }
        $record->suggestedlevel = $record->suggestedlevel === null ? null : (int)$record->suggestedlevel;
        $record->suggestedscore = $record->suggestedscore === null ? null : (float)$record->suggestedscore;
        return $record;
    }
}
