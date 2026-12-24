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

use local_aivideo\local\dialogues;
use local_aivideo\local\job_log;
use local_aivideo\local\jobs;

/**
 * Removes old notes, old failed and cancelled jobs, jobs of courses and activities that are gone, and old dialogues.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {
    /** @var int How long notes and unsuccessful jobs are kept. */
    public const KEEP = 90 * DAYSECS;

    #[\Override]
    public function get_name(): string {
        return get_string('task:cleanup', 'local_aivideo');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $before = jobs::now() - self::KEEP;
        $DB->delete_records_select(job_log::TABLE, 'timecreated < :before', ['before' => $before]);
        $old = jobs::delete_where(
            'status IN (:failed, :cancelled) AND timemodified < :before',
            ['failed' => jobs::FAILED, 'cancelled' => jobs::CANCELLED, 'before' => $before]
        );
        $gone = jobs::delete_where('NOT EXISTS (SELECT 1 FROM {context} ctx WHERE ctx.id = contextid)', []);
        mtrace("local_aivideo: removed $old old jobs and $gone jobs without a course or activity.");
        mtrace('local_aivideo: removed ' . dialogues::clean_up() . ' old dialogues.');
    }
}
