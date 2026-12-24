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
use local_privateai\library\harvester;
use local_privateai\local\connections;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;

/**
 * Imports a research library in slices, within Night-Shift. Only one import runs at a time.
 *
 * Custom data: connectionid.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class harvest_library extends \core\task\adhoc_task {
    /** @var int Seconds before an import tries again while another one runs. */
    private const LOCK_DELAY = 5 * MINSECS;

    /**
     * Queue an import unless it waits already.
     *
     * @param int $connectionid Connection.
     * @param bool $changed Whether the selection may have changed, so an import that runs now is not enough.
     */
    public static function queue(int $connectionid, bool $changed = false): void {
        foreach (\core\task\manager::get_adhoc_tasks(self::class, false, $changed) as $task) {
            if ((int)($task->get_custom_data()->connectionid ?? 0) === $connectionid) {
                return;
            }
        }
        $task = new self();
        $task->set_custom_data(['connectionid' => $connectionid]);
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:harvestlibrary', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (
            !config::is_enabled() || !node_guard::enforce_or_requeue($this) || policy::defer_when_paused($this)
            || !schedule_guard::enforce_or_defer($this, 'index')
        ) {
            return;
        }
        $id = (int)($this->get_custom_data()->connectionid ?? 0);
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('harvest', 0);
        if (!$lock) {
            node_guard::requeue($this, time() + self::LOCK_DELAY, ['connectionid' => $id]);
            return;
        }
        try {
            $connection = connections::get($id);
            if (!$connection || !$connection->enabled || $connection->driver !== connections::LIBRARY) {
                return;
            }
            mtrace('local_privateai: importing from ' . $connection->name);
            $deadline = time() + max(1, (int)config::get('maxruntime', 20)) * MINSECS;
            $delay = (new harvester($connection))->work($deadline, fn(string $line) => mtrace('  ' . $line));
        } finally {
            $lock->release();
        }
        if ($delay !== null) {
            node_guard::requeue($this, time() + $delay, ['connectionid' => $id]);
        }
    }
}
