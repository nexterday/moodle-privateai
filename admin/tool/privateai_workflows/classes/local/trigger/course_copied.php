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

namespace tool_privateai_workflows\local\trigger;

use tool_privateai_workflows\local\occurrence;

/**
 * A new course was made from this one, and the copy is complete.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_copied implements trigger {
    #[\Override]
    public function find(int $courseid, array $settings, int $teacherid, int $from, int $to): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $courses = $DB->get_records_sql(
            "SELECT c.id, c.fullname, c.timecreated
               FROM {course} c
              WHERE c.originalcourseid = :courseid AND c.timecreated > :fromtime AND c.timecreated <= :totime
                    AND NOT EXISTS (
                        SELECT 1 FROM {backup_controllers} b
                         WHERE b.itemid = c.id AND b.operation = :restore AND b.status < :finished AND b.timemodified > :alive)
           ORDER BY c.timecreated, c.id",
            ['courseid' => $courseid, 'fromtime' => $from, 'totime' => $to, 'restore' => \backup::OPERATION_RESTORE,
                'finished' => \backup::STATUS_FINISHED_ERR, 'alive' => time() - DAYSECS]
        );
        return array_values(array_map(static fn(\stdClass $course): occurrence => new occurrence(
            'c' . $course->id,
            (int)$course->timecreated,
            format_string($course->fullname, true, ['context' => \context_course::instance($course->id), 'escape' => false]),
            (int)$course->id
        ), $courses));
    }

    #[\Override]
    public function still_holds(\stdClass $item, array $settings): bool {
        global $DB;
        return $DB->record_exists('course', ['id' => $item->objectid]);
    }

    #[\Override]
    public function may_see(\stdClass $item, int $teacherid): bool {
        // Only that a copy exists and its name. The copy itself has its own rights.
        return true;
    }
}
