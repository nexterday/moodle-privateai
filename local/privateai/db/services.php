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
 * External functions for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_privateai_ask' => [
        'classname' => '\local_privateai\external\ask',
        'description' => 'Ask the private assistant a question grounded in the courses the user can access.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_privateai_clear_conversation' => [
        'classname' => '\local_privateai\external\clear_conversation',
        'description' => 'Delete the current user\'s conversation history for a course.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_privateai_generate_quiz_xml' => [
        'classname' => '\local_privateai\external\generate_quiz_xml',
        'description' => 'Generate a Moodle XML question file from course content.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:generatequiz',
    ],
    'local_privateai_explain_attempt' => [
        'classname' => '\local_privateai\external\explain_attempt',
        'description' => 'Explain the course concepts behind the questions a student missed in a reviewed quiz attempt.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
    ],
    'local_privateai_get_job' => [
        'classname' => '\local_privateai\external\get_job',
        'description' => 'Get the status and result of a background job owned by the current user.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_privateai_study_tool' => [
        'classname' => '\local_privateai\external\study_tool',
        'description' => 'Create a summary, flashcards, practice questions or a concept map from course material.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_privateai_breaker_set' => [
        'classname' => '\local_privateai\external\breaker_set',
        'description' => 'Switch a site-wide AI breaker on or off.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:breakers',
    ],
    'local_privateai_gap_action' => [
        'classname' => '\local_privateai\external\gap_action',
        'description' => 'Run the one-click action of a gap shown on Mission Control.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:manage',
    ],
    'local_privateai_trace_get' => [
        'classname' => '\local_privateai\external\trace_get',
        'description' => 'Get the stages and timings of an AI request. Never returns the question or the answer.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:missioncontrol',
    ],
    'local_privateai_replay' => [
        'classname' => '\local_privateai\external\replay',
        'description' => 'Ask a question as a test user without storing anything for them.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:missioncontrol, moodle/user:loginas',
    ],
    'local_privateai_stream_poll' => [
        'classname' => '\local_privateai\external\stream_poll',
        'description' => 'Read the current user\'s own answer while it is being written.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
        'capabilities' => 'local/privateai:use',
    ],
    'local_privateai_stop_answer' => [
        'classname' => '\local_privateai\external\stop_answer',
        'description' => 'Stop the current user\'s own answer while it is being written.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
        'capabilities' => 'local/privateai:use',
    ],
    'local_privateai_get_passage' => [
        'classname' => '\local_privateai\external\get_passage',
        'description' => 'Read a passage an answer relies on, if the user may still see it.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_privateai_waiting' => [
        'classname' => '\local_privateai\external\waiting',
        'description' => 'Say whether many people wait for an answer at this moment.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
    ],
    'local_privateai_probe' => [
        'classname' => '\local_privateai\external\probe',
        'description' => 'Look at the server hardware and for AI servers nearby (administrators).',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
        'capabilities' => 'moodle/site:config',
    ],
    'local_privateai_setup_fix' => [
        'classname' => '\local_privateai\external\setup_fix',
        'description' => 'Preview, apply or undo the one-click fixes of the setup wizard (administrators).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'moodle/site:config',
    ],
    'local_privateai_settings_save' => [
        'classname' => '\local_privateai\external\settings_save',
        'description' => 'Check or save changes made in the Settings Studio (administrators).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'moodle/site:config',
    ],
    'local_privateai_save_course_plan' => [
        'classname' => '\local_privateai\external\save_course_plan',
        'description' => 'Save changes to a course plan (teachers).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:buildcourse',
    ],
    'local_privateai_settings_review' => [
        'classname' => '\local_privateai\external\settings_review',
        'description' => 'Mark a section of the Settings Studio as looked through (administrators).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'moodle/site:config',
    ],
    'local_privateai_model_action' => [
        'classname' => '\local_privateai\external\model_action',
        'description' => 'Download, remove or choose an AI model, or stop a download or index build (administrators).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:manage',
    ],
    'local_privateai_model_status' => [
        'classname' => '\local_privateai\external\model_status',
        'description' => 'Progress of model downloads and of the new search index (administrators).',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'readonlysession' => true,
        'capabilities' => 'local/privateai:manage',
    ],
    'local_privateai_ask_teacher' => [
        'classname' => '\local_privateai\external\ask_teacher',
        'description' => 'Send a question the assistant could not answer to the teachers of a course.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
    ],
    'local_privateai_report_answer' => [
        'classname' => '\local_privateai\external\report_answer',
        'description' => 'Tell the teachers of a course that an answer was wrong, without a name.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
    ],
    'local_privateai_improve_try' => [
        'classname' => '\local_privateai\external\improve_try',
        'description' => 'Try a question of a course with a change that is not saved (teachers).',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:configure',
    ],
    'local_privateai_improve_change' => [
        'classname' => '\local_privateai\external\improve_change',
        'description' => 'Make a change that improves an answer of the assistant, or undo one (teachers).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:configure',
    ],
    'local_privateai_admin_check' => [
        'classname' => '\local_privateai\external\admin_check',
        'description' => 'Run setup and connection checks (administrators).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/privateai:manage',
    ],
];
