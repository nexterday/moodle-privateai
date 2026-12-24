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
use local_privateai\node_guard;
use local_privateai\server_exception;
use local_privateai\source\connection_source;

/**
 * Imports external knowledge sources into the index.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_sources extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:syncsources', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (!config::is_enabled() || policy::is_paused() || !node_guard::is_allowed_worker()) {
            return;
        }
        foreach (connections::get_all('source', true) as $connection) {
            if (policy::is_paused_now()) {
                break;
            }
            if ($connection->driver === connections::LIBRARY) {
                if (harvester::is_due($connection)) {
                    harvest_library::queue($connection->id);
                }
                continue;
            }
            $interval = max(1, (int)($connection->mapping['interval'] ?? 24)) * HOURSECS;
            if ($connection->lastsync && $connection->lastsync + $interval > time() + 60) {
                continue;
            }
            mtrace('local_privateai: syncing knowledge source ' . $connection->name);
            try {
                $stats = (new connection_source($connection))->sync(fn($line) => mtrace('  ' . $line));
                connections::set_status($connection->id, get_string('conn:syncstatus', 'local_privateai', $stats), true);
            } catch (\Throwable $e) {
                $reason = server_exception::detail_of($e);
                connections::set_status($connection->id, get_string('conn:syncfailed', 'local_privateai', $reason));
                mtrace('  failed: ' . $reason);
            }
        }
    }
}
