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
 * Event observers for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [];
$map = [
    '\core\event\course_module_created' => 'course_module_changed',
    '\core\event\course_module_updated' => 'course_module_changed',
    '\core\event\course_module_deleted' => 'course_module_deleted',
    '\core\event\course_updated' => 'course_changed',
    '\core\event\course_section_updated' => 'course_changed',
    '\core\event\course_deleted' => 'course_deleted',
    '\core\event\course_content_deleted' => 'course_content_deleted',
    '\core\event\course_restored' => 'course_restored',
    '\core\event\user_deleted' => 'user_deleted',
    '\core\event\group_member_removed' => 'course_changed',
    '\mod_forum\event\discussion_created' => 'forum_changed',
    '\mod_forum\event\discussion_updated' => 'forum_changed',
    '\mod_forum\event\discussion_deleted' => 'forum_changed',
    '\mod_forum\event\post_created' => 'forum_changed',
    '\mod_forum\event\post_updated' => 'forum_changed',
    '\mod_forum\event\post_deleted' => 'forum_changed',
    '\mod_book\event\chapter_created' => 'module_content_changed',
    '\mod_book\event\chapter_updated' => 'module_content_changed',
    '\mod_book\event\chapter_deleted' => 'module_content_changed',
    '\core\event\user_graded' => 'desk_changed',
    '\core\event\group_member_added' => 'desk_changed',
    '\core\event\course_module_completion_updated' => 'desk_changed',
    '\mod_assign\event\assessable_submitted' => 'desk_changed',
    '\mod_assign\event\submission_status_updated' => 'desk_changed',
    '\mod_assign\event\extension_granted' => 'desk_changed',
    '\mod_quiz\event\attempt_started' => 'desk_changed',
    '\mod_quiz\event\attempt_submitted' => 'desk_changed',
];
foreach ($map as $eventname => $method) {
    $observers[] = [
        'eventname' => $eventname,
        'callback' => '\local_privateai\observer::' . $method,
        // Observers only queue work, so they never slow down the request that fired the event.
        'internal' => false,
    ];
}
unset($map, $eventname, $method);
