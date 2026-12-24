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
use local_privateai\db_manager;
use local_privateai\indexer;
use local_privateai\local\connections;
use local_privateai\local\context_settings;
use local_privateai\local\diagnostics;
use local_privateai\local\index_build;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;
use local_privateai\server_exception;
use local_privateai\source\connection_source;

/**
 * Works on a new index until it is complete, then lets it take over.
 *
 * Each run uses the time budget of the regular index run and queues the next one. When the AI server or the vector
 * database stops answering, the build waits and goes on at the same course later. It never takes over half empty.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class index_rebuild extends \core\task\adhoc_task {
    /** @var int Seconds until a waiting build tries again. */
    private const RETRY_DELAY = 5 * MINSECS;

    #[\Override]
    public function get_name(): string {
        return get_string('task:indexrebuild', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        // While the plugin is off the build rests. The scheduled index run queues it again.
        if (
            !config::is_enabled() || !node_guard::enforce_or_requeue($this) || policy::defer_when_paused($this)
            || !schedule_guard::enforce_or_defer($this, 'index')
        ) {
            return;
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('indexrebuild', 0);
        if (!$lock) {
            mtrace('local_privateai: another worker prepares the new index.');
            return;
        }
        try {
            $state = index_build::pending();
            if ($state && $state['generation'] === ($this->get_custom_data()->generation ?? 0)) {
                $this->work($state);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Go on with the build.
     *
     * @param array $state State of the build.
     */
    private function work(array $state): void {
        global $DB;
        $generation = $state['generation'];
        if ($state['storage'] !== index_build::storage()) {
            // The index moved to another place, so what was built so far is in the wrong one.
            index_build::start($state['model'], $state['connectionid']);
            return;
        }
        try {
            $client = index_build::client($state);
            $dims = count($client->embed(['Moodle'], $state['model'])[0]);
            index_build::require_storable($dims);
            if ($state['dims'] && $state['dims'] !== $dims) {
                index_build::start($state['model'], $state['connectionid']);
                return;
            }
            $indexer = new indexer(db_manager::get_build_store($generation, $dims), $client, $state['model']);
        } catch (\Throwable $e) {
            $this->wait($generation, $e);
            return;
        }
        $state = ['dims' => $dims, 'status' => index_build::RUNNING, 'error' => ''] + $state;
        if (!$state['total']) {
            [$select, $params] = self::courses(0);
            $state['total'] = $DB->count_records_select('course', $select, $params);
        }
        if (!index_build::update($generation, $state)) {
            return;
        }
        if ($this->index_courses($state, $indexer)) {
            $this->index_sources($indexer);
            $this->finish($generation, $indexer);
        }
    }

    /**
     * Index the courses that are left.
     *
     * @param array $state State of the build.
     * @param indexer $indexer Indexer of the build.
     * @return bool True when no course is left.
     */
    private function index_courses(array $state, indexer $indexer): bool {
        global $DB;
        $generation = $state['generation'];
        $deadline = time() + max(1, (int)config::get('maxruntime', 20)) * MINSECS;
        [$select, $params] = self::courses($state['cursor']);
        $progress = ['done' => $state['done'], 'skipped' => $state['skipped']];
        $rs = $DB->get_recordset_select('course', $select, $params, 'id ASC');
        try {
            foreach ($rs as $course) {
                if (time() > $deadline || policy::is_paused_now()) {
                    index_build::queue($generation, MINSECS);
                    return false;
                }
                $progress['skipped'] += $this->index_course($course, $indexer) ? 0 : 1;
                $progress['done']++;
                if (!index_build::update($generation, ['cursor' => (int)$course->id] + $progress)) {
                    mtrace('local_privateai: this build was cancelled.');
                    return false;
                }
            }
        } catch (\Throwable $e) {
            $this->wait($generation, $e);
            return false;
        } finally {
            $rs->close();
        }
        return true;
    }

    /**
     * Index one course.
     *
     * @param \stdClass $course Course.
     * @param indexer $indexer Indexer of the build.
     * @return bool False when something in the course could not be indexed.
     * @throws \Throwable When the AI server or the database is the problem, not the course.
     */
    private function index_course(\stdClass $course, indexer $indexer): bool {
        if (!context_settings::resolve(\context_course::instance((int)$course->id))['enabled']) {
            return true;
        }
        mtrace('local_privateai: new index, course ' . $course->id);
        try {
            $indexer->index_course($course);
            return true;
        } catch (\Throwable $e) {
            mtrace('  failed: ' . server_exception::detail_of($e));
            // This throws when the server or the database is down, and then every other course would fail too.
            $indexer->check();
            return false;
        }
    }

    /**
     * Index the knowledge connections.
     *
     * @param indexer $indexer Indexer of the build.
     */
    private function index_sources(indexer $indexer): void {
        foreach (connections::get_all('source', true) as $connection) {
            try {
                (new connection_source($connection))->sync(null, $indexer);
            } catch (\Throwable $e) {
                mtrace('local_privateai: ' . $connection->name . ' failed: ' . server_exception::detail_of($e));
                // Due at once, so the regular sync brings the material as soon as the source answers again.
                connections::set_due($connection->id);
            }
        }
    }

    /**
     * Swap, if the new index can replace the old one.
     *
     * @param int $generation Build.
     * @param indexer $indexer Indexer of the build.
     */
    private function finish(int $generation, indexer $indexer): void {
        try {
            $indexer->check();
            if ($indexer->get_store()->is_empty() && index_build::has_content()) {
                index_build::update($generation, ['status' => index_build::FAILED, 'error' => 'error:buildempty']);
                return;
            }
        } catch (\Throwable $e) {
            $this->wait($generation, $e);
            return;
        }
        if (index_build::swap($generation)) {
            mtrace('local_privateai: the new index answers questions now.');
        }
    }

    /**
     * Try again later.
     *
     * @param int $generation Build.
     * @param \Throwable $e What went wrong.
     */
    private function wait(int $generation, \Throwable $e): void {
        mtrace('local_privateai: the new index waits: ' . server_exception::detail_of($e));
        if (index_build::update($generation, ['status' => index_build::WAITING, 'error' => diagnostics::code($e)])) {
            index_build::queue($generation, self::RETRY_DELAY);
        }
    }

    /**
     * Courses that belong in the index.
     *
     * @param int $cursor Last course that is done.
     * @return array SQL condition and parameters.
     */
    private static function courses(int $cursor): array {
        global $DB;
        $select = 'id > :cursor AND id <> :site';
        $params = ['cursor' => $cursor, 'site' => (int)SITEID];
        $allow = config::course_allowlist();
        if ($allow) {
            [$insql, $inparams] = $DB->get_in_or_equal($allow, SQL_PARAMS_NAMED);
            return [$select . " AND id $insql", $params + $inparams];
        }
        return [$select, $params];
    }
}
