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

namespace local_privateai\task;

use local_privateai\config;
use local_privateai\local\ocr;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;

/**
 * Reads queued scans with the text recognition connection, within Night-Shift, and queues itself again while files wait.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ocr_run extends \core\task\adhoc_task {
    /** @var int Seconds before files that could not be read yet are tried again. */
    public const RETRY_DELAY = 5 * MINSECS;

    /**
     * Queue the worker unless it is queued already, also when it waits for Night-Shift.
     */
    public static function queue(): void {
        if (\core\task\manager::get_adhoc_tasks(self::class, false, true)) {
            return;
        }
        $task = new self();
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:ocrrun', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (
            !config::is_enabled() || !node_guard::enforce_or_requeue($this) || policy::defer_when_paused($this)
            || !schedule_guard::enforce_or_defer($this, 'ocr')
        ) {
            return;
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('ocrrun', 0);
        if (!$lock) {
            mtrace('local_privateai: text recognition runs on another worker.');
            return;
        }
        try {
            $stats = ocr::run(max(1, (int)config::get('maxruntime', 20)) * MINSECS, fn(string $line) => mtrace($line));
        } finally {
            $lock->release();
        }
        mtrace(sprintf(
            'local_privateai: text recognition read %d files, %d without text, %d failed, %d waiting.',
            $stats['done'],
            $stats['empty'],
            $stats['failed'],
            $stats['left']
        ));
        if ($stats['left'] && ocr::is_available()) {
            // This task is still queued while it runs, so the copy is queued directly.
            node_guard::requeue($this, time() + ($stats['done'] + $stats['empty'] ? 0 : self::RETRY_DELAY), []);
        }
    }
}
