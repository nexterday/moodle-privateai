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

namespace local_aitranslate;

use local_aitranslate\local\translations;

/**
 * Keeps translations in step with courses.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Forget the translations of an activity that was deleted.
     *
     * @param \core\event\course_module_deleted $event Event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        translations::forget(['cmid' => (int)$event->objectid]);
    }

    /**
     * Forget the translations of a course that was deleted.
     *
     * @param \core\event\course_deleted $event Event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        translations::forget(['courseid' => (int)$event->objectid]);
    }

    /**
     * Forget the translations of a chapter that was deleted.
     *
     * @param \core\event\base $event Event.
     */
    public static function chapter_deleted(\core\event\base $event): void {
        translations::forget(['cmid' => (int)$event->contextinstanceid, 'partid' => (int)$event->objectid]);
    }
}
