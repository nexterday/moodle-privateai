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
 * Callbacks of the workflow recipes.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the recipes to the menu of a course.
 *
 * @param navigation_node $parentnode Menu of the course.
 * @param stdClass $course Course.
 * @param context_course $context Context.
 */
function tool_privateai_workflows_extend_navigation_course(
    navigation_node $parentnode,
    stdClass $course,
    context_course $context
): void {
    if ((int)$course->id === (int)SITEID || !has_capability('tool/privateai_workflows:manage', $context)) {
        return;
    }
    $parentnode->add(
        get_string('recipes', 'tool_privateai_workflows'),
        new moodle_url('/admin/tool/privateai_workflows/index.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'tool_privateai_workflows',
        new pix_icon('i/scheduled', '')
    );
}
