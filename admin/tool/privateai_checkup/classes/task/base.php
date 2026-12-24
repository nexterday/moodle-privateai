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

namespace tool_privateai_checkup\task;

use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\course_scan;

/**
 * A part of a check-up that runs in the background.
 *
 * Custom data: runid and started.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\task\adhoc_task {
    /**
     * Queue the task for a check-up.
     *
     * @param \stdClass $run Check-up.
     */
    public static function queue(\stdClass $run): void {
        $task = new static();
        $task->set_custom_data(['runid' => (int)$run->id, 'started' => (int)$run->timestarted]);
        $task->set_component(checkup::COMPONENT);
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $run = $DB->get_record(checkup::RUNS, ['id' => $data->runid, 'timestarted' => $data->started]);
        $course = $run ? $DB->get_record('course', ['id' => $run->courseid]) : null;
        // Without them the course was checked again or deleted in the meantime.
        if ($course) {
            $this->work($run, new course_scan($course));
        }
    }

    /**
     * Do the work and write down how it went.
     *
     * @param \stdClass $run Check-up.
     * @param course_scan $scan Course.
     */
    abstract protected function work(\stdClass $run, course_scan $scan): void;
}
