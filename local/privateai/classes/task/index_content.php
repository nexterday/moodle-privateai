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
use local_privateai\local\context_settings;
use local_privateai\local\index_build;
use local_privateai\local\policy;
use local_privateai\node_guard;
use local_privateai\server_exception;

/**
 * Scheduled indexing of all courses, resumable across runs.
 *
 * Each run works through courses in id order until its time budget is used, then stores a cursor so the next run
 * continues there. Courses where a teacher switched AI off are skipped and their index entries removed.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_content extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:indexcontent', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        node_guard::heartbeat();
        if (!config::is_enabled()) {
            mtrace('local_privateai: disabled, nothing to do.');
            return;
        }
        if (policy::is_paused()) {
            mtrace('local_privateai: all AI is paused, skipping.');
            return;
        }
        if (!node_guard::is_allowed_worker()) {
            mtrace('local_privateai: ' . node_guard::hostname() . ' is not an allowed worker node, skipping.');
            return;
        }
        // A new index that waits for the AI server, or whose worker stopped, goes on from here.
        index_build::ensure_queued();
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('indexcontent', 0);
        if (!$lock) {
            mtrace('local_privateai: another index run is in progress.');
            return;
        }
        try {
            $this->run($DB);
        } finally {
            $lock->release();
        }
    }

    /**
     * Index courses within the time budget.
     *
     * @param \moodle_database $db Database.
     */
    private function run(\moodle_database $db): void {
        $started = time();
        $budget = max(1, (int)config::get('maxruntime', 20)) * MINSECS;
        $cursor = (int)config::get('indexcursor', 0);
        $allow = config::course_allowlist();
        $select = 'id > :cursor AND id <> :site';
        $params = ['cursor' => $cursor, 'site' => (int)SITEID];
        if ($allow) {
            [$insql, $inparams] = $db->get_in_or_equal($allow, SQL_PARAMS_NAMED);
            $select .= " AND id $insql";
            $params += $inparams;
        }
        $indexer = new indexer();
        $courses = 0;
        $finished = true;
        $rs = $db->get_recordset_select('course', $select, $params, 'id ASC');
        foreach ($rs as $course) {
            if (time() - $started > $budget || policy::is_paused_now()) {
                $finished = false;
                break;
            }
            $context = \context_course::instance((int)$course->id);
            if (!context_settings::resolve($context)['enabled']) {
                \local_privateai\db_manager::get_store()->delete_where(['courseid' => (int)$course->id]);
                set_config('indexcursor', (int)$course->id, 'local_privateai');
                continue;
            }
            mtrace('local_privateai: indexing course ' . $course->id . ' ' . format_string($course->shortname));
            try {
                $indexer->index_course($course, fn($line) => mtrace($line));
            } catch (\Throwable $e) {
                mtrace('  failed: ' . server_exception::detail_of($e));
            }
            set_config('indexcursor', (int)$course->id, 'local_privateai');
            $courses++;
        }
        $rs->close();
        if ($finished) {
            set_config('indexcursor', 0, 'local_privateai');
        }
        $stats = $indexer->get_stats();
        set_config('lastindexrun', time(), 'local_privateai');
        set_config('lastindexstats', json_encode($stats + ['courses' => $courses]), 'local_privateai');
        mtrace(sprintf(
            'local_privateai: %d courses, %d documents, %d chunks written, %d embedded, %d unchanged, '
            . '%d removed, %d errors in %ds%s.',
            $courses,
            $stats['documents'],
            $stats['chunks'],
            $stats['embedded'],
            $stats['unchanged'],
            $stats['deleted'],
            $stats['errors'],
            time() - $started,
            $finished ? '' : ' (continues next run)'
        ));
        \local_privateai\event\index_run_completed::create([
            'context' => \context_system::instance(),
            'userid' => 0,
            'other' => ['automatic' => true, 'courses' => $courses, 'chunks' => $stats['chunks'],
                'embedded' => $stats['embedded'], 'deleted' => $stats['deleted'], 'finished' => $finished],
        ])->trigger();
    }
}
