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

namespace local_aivideo\task;

use local_aivideo\local\engine;
use local_aivideo\local\jobs;
use local_aivideo\local\pipelines;
use local_privateai\api;

/**
 * Does one step of a job and queues itself again for the next. Custom data: jobid, polls.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_job extends \core\task\adhoc_task {
    /** @var int Wait while Private AI is switched off. */
    public const OFF_DELAY = HOURSECS;

    /**
     * Queue the next step of a job.
     *
     * @param int $jobid Job id.
     * @param int $delay Seconds to wait.
     * @param int $polls How often the media worker was asked already.
     */
    public static function queue(int $jobid, int $delay = 0, int $polls = 0): void {
        $task = new self();
        $task->set_custom_data(['jobid' => $jobid, 'polls' => $polls]);
        if ($delay > 0) {
            $task->set_next_run_time(jobs::now() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Jobs that have a task, waiting or running.
     *
     * @return int[] Job ids.
     */
    public static function waiting_jobs(): array {
        $tasks = \core\task\manager::get_adhoc_tasks(self::class);
        return array_values(array_map(fn(self $task): int => (int)($task->get_custom_data()->jobid ?? 0), $tasks));
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:processjob', 'local_aivideo');
    }

    #[\Override]
    public function execute(): void {
        $data = (array)$this->get_custom_data();
        $polls = (int)($data['polls'] ?? 0);
        $job = jobs::get((int)($data['jobid'] ?? 0));
        if (!$job || !jobs::is_active($job)) {
            return;
        }
        $context = \context::instance_by_id($job->contextid, IGNORE_MISSING);
        if (!$context) {
            jobs::delete_where('id = :id', ['id' => $job->id]);
            return;
        }
        if (!api::is_available()) {
            mtrace('local_aivideo: Private AI is switched off, the job waits.');
            self::queue($job->id, self::OFF_DELAY, $polls);
            return;
        }
        $pipeline = pipelines::get($job->jobkind);
        if (!$pipeline) {
            $claimed = engine::claim($job, MINSECS);
            if ($claimed) {
                engine::fail($claimed, get_string('error:nopipeline', 'local_aivideo'), 'nopipeline');
            }
            return;
        }
        $options = ['userid' => $job->userid, 'context' => $context];
        if (!api::may_run($this, $options + ($pipeline->is_heavy($job) ? ['heavy' => 'video'] : []))) {
            return;
        }
        engine::run($job, $pipeline, $polls);
    }
}
