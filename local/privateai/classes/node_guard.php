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
        $class = get_class($task);
        $copy = new $class();
        $copy->set_custom_data($data);
        $copy->set_component('local_privateai');
        $copy->set_next_run_time(time() + self::REQUEUE_DELAY);
        if ($task->get_userid()) {
            $copy->set_userid($task->get_userid());
        }
        \core\task\manager::queue_adhoc_task($copy);
        mtrace('local_privateai: ' . self::hostname() . ' is not an allowed worker node; task requeued.');
        return false;
    }
}
