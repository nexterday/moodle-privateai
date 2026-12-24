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
use local_privateai\library\busy_exception;
use local_privateai\library\client;
use local_privateai\library\papers;
use local_privateai\local\connections;
use local_privateai\local\extractor;
use local_privateai\local\policy;
use local_privateai\local\schedule_guard;
use local_privateai\node_guard;
use local_privateai\server_exception;

/**
 * Reads the full text of approved papers, where the licence and the administrator allow it.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fetch_papers extends \core\task\adhoc_task {
    /** @var int Seconds between two downloads. */
    private const PAUSE = 2;

    /**
     * Queue the task when papers wait for it.
     */
    public static function queue(): void {
        if (!papers::without_text() || \core\task\manager::get_adhoc_tasks(self::class, false, true)) {
            return;
        }
        $task = new self();
        $task->set_component('local_privateai');
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:fetchpapers', 'local_privateai');
    }

    #[\Override]
    public function execute(): void {
        if (
            !config::is_enabled() || !node_guard::enforce_or_requeue($this) || policy::defer_when_paused($this)
            || !schedule_guard::enforce_or_defer($this, 'index')
        ) {
            return;
        }
        // The same lock as the imports, so a repository never gets two requests at once.
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('harvest', 0);
        if (!$lock) {
            node_guard::requeue($this, time() + 5 * MINSECS, []);
            return;
        }
        try {
            $delay = $this->read(time() + max(1, (int)config::get('maxruntime', 20)) * MINSECS);
        } finally {
            $lock->release();
        }
        if ($delay !== null) {
            node_guard::requeue($this, time() + $delay, []);
        }
    }

    /**
     * Read papers until the time is up.
     *
     * @param int $deadline When to stop.
     * @return int|null Seconds to wait before the next slice, null when nothing is left.
     */
    private function read(int $deadline): ?int {
        $limit = max(1, (int)config::get('maxfilesize', 20)) * 1024 * 1024;
        foreach (papers::without_text() as $paper) {
            if (time() >= $deadline || policy::is_paused_now()) {
                return 0;
            }
            $text = '';
            try {
                $client = new client(connections::get((int)$paper->connectionid));
                $text = extractor::extract_pdf($client->file((string)$paper->fileurl, $limit));
            } catch (busy_exception $e) {
                mtrace('local_privateai: ' . server_exception::detail_of($e));
                return $e->delay;
            } catch (\Throwable $e) {
                mtrace('local_privateai: paper ' . $paper->id . ' could not be read: ' . server_exception::detail_of($e));
            }
            papers::set_text((int)$paper->id, $text);
            if (!\local_privateai\local\transport::get_mock()) {
                sleep(self::PAUSE);
            }
        }
        return null;
    }
}
