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
 * Event observers for local_aivideo.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\local_aivideo\event\job_finished',
        'callback' => '\local_aivideo\observer::job_finished',
    ],
    [
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\local_aivideo\observer::course_module_deleted',
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\local_aivideo\observer::course_deleted',
    ],
    [
        'eventname' => '\mod_book\event\chapter_deleted',
        'callback' => '\local_aivideo\observer::chapter_deleted',
    ],
    [
        'eventname' => '\mod_bigbluebuttonbn\event\recording_deleted',
        'callback' => '\local_aivideo\observer::class_recording_deleted',
    ],
    [
        'eventname' => '\mod_bigbluebuttonbn\event\recording_published',
        'callback' => '\local_aivideo\observer::class_recording_changed',
    ],
    [
        'eventname' => '\mod_bigbluebuttonbn\event\recording_unpublished',
        'callback' => '\local_aivideo\observer::class_recording_changed',
    ],
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\local_aivideo\observer::user_deleted',
    ],
];
