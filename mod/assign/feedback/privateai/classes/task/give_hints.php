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

namespace assignfeedback_privateai\task;

use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\hints;
use assignfeedback_privateai\local\scan_pending_exception;
use local_privateai\api;
use local_privateai\policy_exception;
use local_privateai\server_exception;

/**
 * Writes the hints for one learner in the background, so that a whole class can ask on the last evening.
 *
 * Custom data: requestid.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class give_hints extends \core\task\adhoc_task {
    /** @var int Tries before a request is given up. The learner can ask again, because a failure does not count. */
    private const MAX_ATTEMPTS = 3;

    /** @var int Wait after an error. Shorter than for teachers, because learners have a deadline. */
    private const RETRY_DELAY = 3 * MINSECS;

    /** @var int Wait while AI rests or a scan is read. */
    private const RESTING_DELAY = 10 * MINSECS;

    /** @var int How long to wait altogether. */
    private const PATIENCE = DAYSECS;

    /**
     * Queue the work on a request.
     *
     * @param int $requestid Request.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $requestid, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['requestid' => $requestid]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:givehints', gate::COMPONENT);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $row = hints::get_waiting((int)$this->get_custom_data()->requestid);
        if (!$row) {
            return;
        }
        $cm = get_coursemodule_from_instance('assign', $row->assignment);
        if (!$cm || $cm->deletioninprogress) {
            $DB->delete_records(hints::TABLE, ['id' => $row->id]);
            return;
        }
        $assign = gate::assign((int)$cm->id);
        if (time() - $row->timecreated > self::PATIENCE) {
            $this->give_up($assign, $row, get_string('error:hintslate', gate::COMPONENT));
            return;
        }
        // The rules for exams and pauses count for the learner who asked.
        if (!api::may_run($this, ['userid' => (int)$row->userid, 'context' => $assign->get_context()])) {
            return;
        }
        // The draft is read now, not when the learner asked, so it could hold questions of a quiz that has started since.
        if (api::has_open_quiz_attempt($assign->get_context(), (int)$row->userid)) {
            self::queue((int)$row->id, self::RESTING_DELAY);
            return;
        }
        try {
            hints::work($assign, $row);
            hints::notify($assign, $row, true);
        } catch (policy_exception | scan_pending_exception) {
            self::queue((int)$row->id, self::RESTING_DELAY);
        } catch (\Throwable $e) {
            mtrace('assignfeedback_privateai: hints ' . $row->id . ' failed: ' . server_exception::detail_of($e));
            $attempts = $row->attempts + 1;
            hints::update($row, ['attempts' => $attempts]);
            if ($attempts >= self::MAX_ATTEMPTS) {
                $this->give_up($assign, $row, server_exception::message_for_user($e));
                return;
            }
            self::queue((int)$row->id, self::RETRY_DELAY);
        }
    }

    /**
     * Say that it did not work.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $row Request.
     * @param string $error Reason for the learner.
     */
    private function give_up(\assign $assign, \stdClass $row, string $error): void {
        hints::update($row, ['status' => hints::FAILED, 'error' => \core_text::substr($error, 0, 1000)]);
        hints::notify($assign, $row, false);
    }
}
