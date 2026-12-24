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

namespace local_privateai;

/**
 * Keeps heavy AI work on designated back-end cron nodes in a load-balanced cluster.
 *
 * With an empty allowlist every node may run the work (single server setups). Otherwise a scheduled task started
 * on another node returns at once, and an ad hoc task is queued again for 15 seconds later so a listed worker
 * picks it up. Web nodes serving students never touch Ollama for background work.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class node_guard {
    /** @var int Delay before a requeued task runs again. */
    public const REQUEUE_DELAY = 15;

    /** @var int Requeues after which a task runs anywhere, so work is never stuck when no worker node is alive. */
    public const MAX_REQUEUES = 240;

    /** @var string Heartbeat table. */
    public const TABLE = 'local_privateai_nodes';

    /** @var int Seconds between two heartbeats of the same node. */
    public const BEAT = 60;

    /** @var int A node that has not been seen for this long counts as gone (the index task runs every 30 minutes). */
    public const ALIVE = 65 * MINSECS;

    /**
     * This node's host name, lower case.
     *
     * @return string
     */
    public static function hostname(): string {
        return \core_text::strtolower((string)gethostname());
    }

    /**
     * Whether this node may run heavy work.
     *
     * @return bool
     */
    public static function is_allowed_worker(): bool {
        $nodes = config::worker_nodes();
        return !$nodes || in_array(self::hostname(), $nodes, true);
    }

    /**
     * For ad hoc tasks: return true when the task may run here; otherwise queue a copy for later and return false.
     *
     * @param \core\task\adhoc_task $task Running task.
     * @return bool
     */
    public static function enforce_or_requeue(\core\task\adhoc_task $task): bool {
        if (self::is_allowed_worker()) {
            return true;
        }
        $data = (array)($task->get_custom_data() ?? []);
        $requeues = (int)($data['requeues'] ?? 0);
        if ($requeues >= self::MAX_REQUEUES) {
            mtrace('local_privateai: no allowed worker picked this task up in time; running it on ' . self::hostname());
            return true;
        }
        $data['requeues'] = $requeues + 1;
        self::requeue($task, time() + self::REQUEUE_DELAY, $data);
        mtrace('local_privateai: ' . self::hostname() . ' is not an allowed worker node; task requeued.');
        return false;
    }

    /**
     * Queue a copy of a running ad hoc task for later, keeping its user and component. Night-Shift and the breakers use it too.
     *
     * @param \core\task\adhoc_task $task Running task.
     * @param int $runtime When the copy may run.
     * @param array|null $data Custom data of the copy, null to keep the task's own.
     */
    public static function requeue(\core\task\adhoc_task $task, int $runtime, ?array $data = null): void {
        $class = get_class($task);
        $copy = new $class();
        $copy->set_custom_data($data ?? ($task->get_custom_data() ?? []));
        $copy->set_component($task->get_component());
        $copy->set_next_run_time($runtime);
        if ($task->get_userid()) {
            $copy->set_userid($task->get_userid());
        }
        \core\task\manager::queue_adhoc_task($copy);
    }

    /**
     * Record that this node runs cron, at most once a minute.
     *
     * @param int|null $now Time, for tests.
     */
    public static function heartbeat(?int $now = null): void {
        global $CFG, $DB;
        $now = $now ?? time();
        $hostname = \core_text::substr(self::hostname(), 0, 255);
        $record = $DB->get_record(self::TABLE, ['hostname' => $hostname]);
        if ($record && (int)$record->lastseen > $now - self::BEAT) {
            return;
        }
        $values = [
            'hostname' => $hostname,
            'role' => self::is_allowed_worker() ? 'worker' : 'web',
            'lastseen' => $now,
            'info' => json_encode(['php' => PHP_VERSION, 'moodle' => (string)$CFG->release]),
        ];
        try {
            if ($record) {
                $DB->update_record(self::TABLE, (object)(['id' => $record->id] + $values));
            } else {
                $DB->insert_record(self::TABLE, (object)$values);
            }
        } catch (\dml_write_exception $e) {
            // Two cron processes of the same node started together; one heartbeat is enough.
            debugging('local_privateai: heartbeat not saved: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Nodes seen in the last 30 days, newest first.
     *
     * @param int|null $now Time, for tests.
     * @return array List of ['hostname', 'role', 'lastseen', 'alive'].
     */
    public static function nodes(?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $nodes = [];
        $records = $DB->get_records_select(self::TABLE, 'lastseen > :t', ['t' => $now - 30 * DAYSECS], 'lastseen DESC', '*', 0, 50);
        foreach ($records as $record) {
            $nodes[] = ['hostname' => (string)$record->hostname, 'role' => (string)$record->role,
                'lastseen' => (int)$record->lastseen, 'alive' => (int)$record->lastseen > $now - self::ALIVE];
        }
        return $nodes;
    }
}
