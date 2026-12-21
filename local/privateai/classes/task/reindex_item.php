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
use local_privateai\indexer;
use local_privateai\local\index_build;
use local_privateai\local\policy;
use local_privateai\node_guard;

/**
 * Re-indexes one course module, or the course level content, after an edit.
 *
 * Queued with duplicate checking, so many edits of the same item before cron runs cost one task.
 * Custom data: courseid, cmid (0 for course level content).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reindex_item extends \core\task\adhoc_task {
    /**
     * Queue a re-index.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id, 0 for course level content.
     * @param bool $full Index the whole course, every activity included.
     */
    public static function queue(int $courseid, int $cmid = 0, bool $full = false): void {
        if (!config::is_enabled() || $courseid === (int)SITEID) {
            return;
        }
        $allow = config::course_allowlist();
        if ($allow && !in_array($courseid, $allow, true)) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid, 'cmid' => $cmid, 'full' => $full && !$cmid]);
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:reindexitem', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        if (!config::is_enabled() || !node_guard::enforce_or_requeue($this)) {
            return;
        }
        if (policy::defer_when_paused($this)) {
            return;
        }
        $data = (array)$this->get_custom_data();
        $courseid = (int)($data['courseid'] ?? 0);
        $cmid = (int)($data['cmid'] ?? 0);
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course) {
            return;
        }
        $full = !empty($data['full']);
        $index = fn(indexer $indexer): array => match (true) {
            $full => $indexer->index_course($course),
            $cmid > 0 => $indexer->index_cm($cmid),
            default => $indexer->index_course_level($course),
        };
        $stats = $index(new indexer());
        mtrace("local_privateai: course $courseid, module $cmid: {$stats['chunks']} chunks written, "
            . "{$stats['embedded']} embedded, {$stats['deleted']} removed.");
        index_build::mirror($index);
        \local_privateai\event\item_reindexed::create([
            'context' => ($cmid ? \context_module::instance($cmid, IGNORE_MISSING) : null)
                ?: \context_course::instance($courseid),
            'userid' => 0,
            'other' => ['automatic' => true, 'courseid' => $courseid, 'cmid' => $cmid, 'chunks' => $stats['chunks']],
        ])->trigger();
    }
}
