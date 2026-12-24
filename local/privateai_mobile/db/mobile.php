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
 * Places of the assistant in the Moodle App.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'local_privateai_mobile' => [
        'handlers' => [
            'assistant' => [
                'delegate' => 'CoreMainMenuDelegate',
                'displaydata' => ['title' => 'title', 'icon' => 'fas-comments', 'class' => ''],
                'priority' => 100,
                'method' => 'assistant',
                'init' => 'start_assistant',
            ],
            'course' => [
                'delegate' => 'CoreCourseOptionsDelegate',
                'displaydata' => ['title' => 'title', 'class' => ''],
                'priority' => 100,
                'method' => 'course',
                'init' => 'start_course',
                'restricttoenrolledcourses' => true,
            ],
        ],
        'lang' => [
            ['title', 'local_privateai_mobile'],
        ],
    ],
];
