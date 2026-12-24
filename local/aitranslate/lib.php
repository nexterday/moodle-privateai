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

/**
 * Callbacks of the course translation.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the translations to the menu of a course.
 *
 * @param navigation_node $parentnode Menu of the course.
 * @param stdClass $course Course.
 * @param context_course $context Context.
 */
function local_aitranslate_extend_navigation_course(navigation_node $parentnode, stdClass $course, context_course $context): void {
    if ((int)$course->id === (int)SITEID || !has_capability('local/aitranslate:manage', $context)) {
        return;
    }
    $parentnode->add(
        get_string('translations', 'local_aitranslate'),
        new moodle_url('/local/aitranslate/index.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_aitranslate',
        new pix_icon('i/publish', '')
    );
}
