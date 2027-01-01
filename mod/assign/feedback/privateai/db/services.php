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
 * Web services of the grading plugin.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'assignfeedback_privateai_draft_criterion' => [
        'classname' => 'assignfeedback_privateai\external\draft_criterion',
        'description' => 'Draft feedback on a submission for one criterion, visible to graders only',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/privateai:draft',
    ],
    'assignfeedback_privateai_word_notes' => [
        'classname' => 'assignfeedback_privateai\external\word_notes',
        'description' => 'Put the short notes of a grader into sentences for the learner. Nothing is stored',
        // A read for Moodle, but each call costs the time of the AI server.
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/assign:grade, assignfeedback/privateai:draft',
    ],
];
