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

namespace qbank_privateai\local;

use qbank_privateai\task\run_job;

/**
 * Work that runs in the background: writing questions, and checking the questions of a quiz.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class jobs {
    /** @var string Table. */
    public const TABLE = 'qbank_privateai_jobs';

    /** @var string Kind: write questions. */
    public const WRITE = 'write';

    /** @var string Kind: check the questions of a quiz. */
    public const CHECK = 'check';

    /** @var string Status: waiting or being worked on. */
    public const QUEUED = 'queued';

    /** @var string Status: finished. */
    public const DONE = 'done';

    /** @var string Status: given up. */
    public const FAILED = 'failed';

    /** @var int How long jobs are kept after their last change. */
    public const KEEP = 90 * DAYSECS;

    /**
     * Start a job.
     *
     * @param string $kind WRITE or CHECK. An earlier check of the same quiz is replaced.
     * @param \context $context Question bank or quiz.
     * @param int $userid Who asks.
     * @param array $params What is asked for.
     * @return int Job.
     */
    public static function start(string $kind, \context $context, int $userid, array $params = []): int {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        if ($kind === self::CHECK) {
            $DB->delete_records(self::TABLE, ['contextid' => $context->id, 'kind' => $kind]);
        }
        $now = time();
        $id = (int)$DB->insert_record(self::TABLE, (object)[
            'kind' => $kind,
            'contextid' => $context->id,
            'courseid' => $context->get_course_context(false)->instanceid ?? SITEID,
            'userid' => $userid,
            'status' => self::QUEUED,
            'attempts' => 0,
            'params' => self::encode($params),
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        run_job::queue($id);
        $transaction->allow_commit();
        return $id;
    }

    /**
     * A job.
     *
     * @param int $id Job.
     * @return \stdClass|null With params and result as arrays.
     */
    public static function get(int $id): ?\stdClass {
        global $DB;
        return self::decode($DB->get_record(self::TABLE, ['id' => $id]));
    }

    /**
     * The check of a quiz.
     *
     * @param \context_module $context Quiz.
     * @return \stdClass|null
     */
    public static function check_of(\context_module $context): ?\stdClass {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['contextid' => $context->id, 'kind' => self::CHECK], 'id DESC', '*', 0, 1);
        return self::decode(reset($records));
    }

    /**
     * Questions somebody had written for a question bank, the latest first.
     *
     * @param \context $context Question bank.
     * @param int $userid User.
     * @return \stdClass[]
     */
    public static function written_for(\context $context, int $userid): array {
        global $DB;
        $where = ['contextid' => $context->id, 'kind' => self::WRITE, 'userid' => $userid];
        return array_map([self::class, 'decode'], array_values($DB->get_records(self::TABLE, $where, 'id DESC', '*', 0, 10)));
    }

    /**
     * Keep what is finished so far.
     *
     * @param \stdClass $job Job, with the new result.
     * @return bool False when the job was deleted or replaced meanwhile.
     */
    public static function save_result(\stdClass $job): bool {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['id' => $job->id])) {
            return false;
        }
        $DB->update_record(self::TABLE, (object)['id' => $job->id, 'result' => self::encode($job->result),
            'timemodified' => time()]);
        return true;
    }

    /**
     * Close a job.
     *
     * @param \stdClass $job Job.
     * @param string $error Why it failed, empty when it did not.
     */
    public static function finish(\stdClass $job, string $error = ''): void {
        global $DB;
        $job->status = $error === '' ? self::DONE : self::FAILED;
        $DB->update_record(self::TABLE, (object)['id' => $job->id, 'status' => $job->status,
            'error' => $error === '' ? null : \core_text::substr($error, 0, 1000), 'timemodified' => time()]);
    }

    /**
     * Count a try that went wrong.
     *
     * @param \stdClass $job Job.
     * @return int Tries so far.
     */
    public static function count_attempt(\stdClass $job): int {
        global $DB;
        $job->attempts = (int)$job->attempts + 1;
        $DB->update_record(self::TABLE, (object)['id' => $job->id, 'attempts' => $job->attempts, 'timemodified' => time()]);
        return $job->attempts;
    }

    /**
     * Delete a job. Work that runs right now stops after the current request.
     *
     * @param int $id Job.
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id]);
    }

    /**
     * Remove old jobs, and those of question banks and quizzes that are gone.
     *
     * @return int Number.
     */
    public static function clean_up(): int {
        global $DB;
        $where = "timemodified < :before OR NOT EXISTS (SELECT 1 FROM {context} ctx WHERE ctx.id = contextid)";
        $ids = $DB->get_fieldset_select(self::TABLE, 'id', $where, ['before' => time() - self::KEEP]);
        $DB->delete_records_list(self::TABLE, 'id', $ids);
        return count($ids);
    }

    /**
     * A record with its lists.
     *
     * @param \stdClass|false $record Record.
     * @return \stdClass|null
     */
    private static function decode(\stdClass|false $record): ?\stdClass {
        if (!$record) {
            return null;
        }
        foreach (['id', 'contextid', 'courseid', 'userid', 'attempts', 'timecreated', 'timemodified'] as $field) {
            $record->$field = (int)$record->$field;
        }
        foreach (['params', 'result'] as $field) {
            $record->$field = json_decode((string)$record->$field, true) ?: [];
        }
        return $record;
    }

    /**
     * Lists as text.
     *
     * @param array $data Lists.
     * @return string
     */
    private static function encode(array $data): string {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
