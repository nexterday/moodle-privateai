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

use local_aivideo\local\jobs;
use local_privateai\api;
use local_privateai\server_exception;

/**
 * Lets the video worker remove a video, or ComfyUI a clip, that was fetched, cancelled or given up. Custom data: videoid.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class forget_video extends \core\task\adhoc_task {
    /**
     * Queue the task.
     *
     * @param string $videoid Id of the video or clip at the hub.
     * @param int $delay Seconds to wait.
     */
    public static function queue(string $videoid, int $delay = 0): void {
        $task = new self();
        $task->set_custom_data(['videoid' => $videoid]);
        if ($delay > 0) {
            $task->set_next_run_time(jobs::now() + $delay);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:forgetvideo', 'local_aivideo');
    }

    #[\Override]
    public function execute(): void {
        try {
            api::remove_video((string)$this->get_custom_data()->videoid);
        } catch (\moodle_exception $e) {
            // Workers forget old work by themselves, so there is no need to try again.
            mtrace('local_aivideo: a media worker could not remove a video or clip: ' . server_exception::detail_of($e));
        }
    }
}
