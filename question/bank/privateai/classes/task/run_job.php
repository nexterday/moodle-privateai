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

namespace qbank_privateai\task;

use local_privateai\api;
use local_privateai\policy_exception;
use local_privateai\server_exception;
use qbank_privateai\event\questions_written;
use qbank_privateai\event\quiz_checked;
use qbank_privateai\local\checker;
use qbank_privateai\local\gate;
use qbank_privateai\local\jobs;
use qbank_privateai\local\messenger;
use qbank_privateai\local\writer;

/**
 * Writes questions or checks a quiz in the background.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_job extends \core\task\adhoc_task {
    /** @var int Tries before a job is given up. */
    public const MAX_ATTEMPTS = 3;

    /** @var int Wait after an error. */
    private const RETRY_DELAY = 5 * MINSECS;

    /** @var int Wait while AI rests or is switched off. */
    private const RESTING_DELAY = 15 * MINSECS;

    /**
     * Queue the work on a job.
     *
     * @param int $id Job.
     * @param int $delay Seconds to wait.
     */
    public static function queue(int $id, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['id' => $id]);
        if ($delay) {
            $task->set_next_run_time(time() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:runjob', 'qbank_privateai');
    }

    #[\Override]
    public function execute(): void {
        $job = jobs::get((int)($this->get_custom_data()->id ?? 0));
        $context = $job ? \context::instance_by_id($job->contextid, IGNORE_MISSING) : false;
        if (!$context || $job->status !== jobs::QUEUED) {
            return;
        }
        if (!api::is_available()) {
            self::queue($job->id, self::RESTING_DELAY);
            return;
        }
        if (!api::may_run($this, ['userid' => $job->userid, 'context' => $context])) {
            return;
        }
        try {
            self::work($job, $context);
        } catch (policy_exception $e) {
            // AI was paused meanwhile. That is not the fault of the job.
            self::queue($job->id, self::RESTING_DELAY);
            return;
        } catch (\Throwable $e) {
            mtrace('qbank_privateai: job ' . $job->id . ' failed: ' . server_exception::detail_of($e));
            if (jobs::count_attempt($job) < self::MAX_ATTEMPTS) {
                self::queue($job->id, self::RETRY_DELAY);
                return;
            }
            jobs::finish($job, server_exception::message_for_user($e));
            messenger::finished($job, $context);
            return;
        }
        // After a deletion there is nothing to report.
        if (jobs::get($job->id)) {
            jobs::finish($job);
            self::log($job);
            messenger::finished($job, $context);
        }
    }

    /**
     * Do the work, when the person who asked still may have it done.
     *
     * @param \stdClass $job Job.
     * @param \context $context Question bank or quiz.
     */
    private static function work(\stdClass $job, \context $context): void {
        $ischeck = $job->kind === jobs::CHECK;
        if (!($ischeck ? gate::can_check($context, $job->userid) : gate::can_write($context, $job->userid))) {
            throw new \moodle_exception('error:notallowed', gate::COMPONENT);
        }
        if ($ischeck) {
            checker::run($job);
        } else {
            writer::run($job);
        }
    }

    /**
     * Write the log.
     *
     * @param \stdClass $job Job.
     */
    private static function log(\stdClass $job): void {
        if ($job->kind === jobs::CHECK) {
            quiz_checked::create_from_job($job, ['findings' => count($job->result['findings'])])->trigger();
        } else {
            questions_written::create_from_job($job, ['questions' => count($job->result['questions'])])->trigger();
        }
    }
}
