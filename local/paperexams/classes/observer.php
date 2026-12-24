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

namespace local_paperexams;

use local_paperexams\local\exam;

/**
 * Deletes scans together with what they belong to.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Forget everything about an assignment that was deleted.
     *
     * @param \core\event\course_module_deleted $event Event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        exam::delete((int)$event->objectid);
    }

    /**
     * Forget the exams of a course that was deleted or emptied.
     */
    public static function course_deleted(): void {
        exam::delete_orphans();
    }

    /**
     * Forget the work of learners when a course starts again and the submissions of its assignments are deleted.
     *
     * @param \core\event\course_reset_ended $event Event.
     */
    public static function course_reset_ended(\core\event\course_reset_ended $event): void {
        global $DB;
        if (empty(((array)$event->other['reset_options'])['reset_assign_submissions'])) {
            return;
        }
        $ids = $DB->get_fieldset_sql(
            'SELECT e.cmid FROM {' . exam::TABLE . '} e JOIN {course_modules} cm ON cm.id = e.cmid WHERE cm.course = ?',
            [$event->courseid]
        );
        foreach ($ids as $cmid) {
            exam::delete((int)$cmid, false);
        }
    }
}
