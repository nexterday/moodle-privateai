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

namespace block_privateai;

use block_privateai\local\tickets;
use block_privateai\local\warmup;

/**
 * Forgets what belongs to courses and quizzes that are gone.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        warmup::forget((int)$event->objectid);
        tickets::forget((int)$event->objectid);
    }

    /**
     * A course starts again with new learners. What earlier ones practised and answered is removed, the tickets stay.
     *
     * @param \core\event\course_reset_ended $event Event.
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        warmup::forget((int)$event->courseid);
        tickets::forget_answers((int)$event->courseid);
    }

    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event Event.
     */
    public static function activity_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        if ($event->other['modulename'] === 'quiz') {
            $DB->delete_records(warmup::TABLE, ['quizid' => $event->other['instanceid']]);
        }
    }
}
