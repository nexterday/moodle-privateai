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

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\requests;
use assignfeedback_privateai\local\scan_pending_exception;
use local_privateai\api;
use local_privateai\policy_exception;
use local_privateai\server_exception;

/**
 * Drafts the feedback for one submission in the background. Custom data: requestid, learnerid.
 *
 * Every criterion is stored as soon as it is ready, so another try goes on where the last one stopped.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft_submission extends \core\task\adhoc_task {
    /** @var int Tries before a request is given up. */
    public const MAX_ATTEMPTS = 3;

    /** @var int Wait after an error. */
    private const RETRY_DELAY = 10 * MINSECS;

    /** @var int Wait while AI rests or is switched off. */
    private const RESTING_DELAY = 15 * MINSECS;

    /** @var int Wait while text recognition reads a scan. */
    private const SCAN_DELAY = HOURSECS;

    /** @var int How long to wait for text recognition altogether. */
    private const SCAN_PATIENCE = 3 * DAYSECS;

    /**
     * Queue the work on a request. It runs with the rights of the teacher who asked.
     *
     * @param int $requestid Request.
     * @param int $learnerid Learner, or one member of the group.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $requestid, int $learnerid, int $delay = 0): void {
        global $DB;
        $task = new self();
        $task->set_custom_data(['requestid' => $requestid, 'learnerid' => $learnerid]);
        $task->set_userid((int)$DB->get_field(requests::TABLE, 'requestedby', ['id' => $requestid]));
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:draftsubmission', 'assignfeedback_privateai');
    }

    #[\Override]
    public function execute(): void {
        $data = (array)$this->get_custom_data();
        $request = requests::get_waiting((int)($data['requestid'] ?? 0));
        if (!$request) {
            return;
        }
        $cm = get_coursemodule_from_instance('assign', $request->assignment);
        if (!$cm || $cm->deletioninprogress) {
            requests::forget((int)$request->submission);
            return;
        }
        $learnerid = (int)$data['learnerid'];
        $graderid = (int)$request->requestedby;
        $context = \context_module::instance($cm->id);
        if (!api::is_available()) {
            self::queue((int)$request->id, $learnerid, self::RESTING_DELAY);
            return;
        }
        if (!api::may_run($this, ['userid' => $graderid, 'context' => $context, 'heavy' => 'grading'])) {
            return;
        }
        $assign = gate::assign((int)$cm->id);
        try {
            self::work($assign, $request, $learnerid);
            // After a cancellation there is nothing to report.
            if (requests::get_waiting((int)$request->id)) {
                requests::finish($assign, $request);
            }
        } catch (policy_exception $e) {
            // AI was paused meanwhile. That is not the fault of the request.
            self::queue((int)$request->id, $learnerid, self::RESTING_DELAY);
        } catch (scan_pending_exception $e) {
            if (time() - $request->timecreated > self::SCAN_PATIENCE) {
                requests::finish($assign, $request, $e->getMessage());
                return;
            }
            self::queue((int)$request->id, $learnerid, self::SCAN_DELAY);
        } catch (\Throwable $e) {
            mtrace('assignfeedback_privateai: request ' . $request->id . ' failed: ' . server_exception::detail_of($e));
            if (requests::count_attempt($request) >= self::MAX_ATTEMPTS) {
                requests::finish($assign, $request, server_exception::message_for_user($e));
                return;
            }
            self::queue((int)$request->id, $learnerid, self::RETRY_DELAY);
        }
    }

    /**
     * Draft what is missing.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $request Request.
     * @param int $learnerid Learner.
     */
    private static function work(\assign $assign, \stdClass $request, int $learnerid): void {
        $graderid = (int)$request->requestedby;
        if (!gate::plugin($assign) || !gate::can_draft($assign, $graderid)) {
            throw new \moodle_exception('error:notenabled', gate::COMPONENT);
        }
        // The task runs as the teacher who asked, and groups may have changed since then.
        gate::require_learner($assign, $learnerid);
        $submission = gate::submission($assign, $learnerid);
        if (!gate::is_submitted($submission) || (int)$submission->id !== (int)$request->submission) {
            // The learner took the work back or started a new attempt. There is nothing to grade now.
            return;
        }
        $drafter = new drafter($assign, $submission, $learnerid, $graderid);
        foreach (drafts::missing($submission, criterion::all($assign)) as $criterion) {
            if (!requests::get_waiting((int)$request->id)) {
                // Somebody cancelled the rest.
                return;
            }
            $drafter->draft($criterion);
        }
    }
}
