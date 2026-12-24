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
 * External functions for local_aivideo.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_aivideo_create_job' => [
        'classname' => '\local_aivideo\external\create_job',
        'description' => 'Start the transcript of an audio or video file in a course.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/aivideo:transcribe',
    ],
    'local_aivideo_get_job_status' => [
        'classname' => '\local_aivideo\external\get_job_status',
        'description' => 'How far an audio or video job is.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_aivideo_save_storyboard' => [
        'classname' => '\local_aivideo\external\save_storyboard',
        'description' => 'Store the changes of a teacher to the storyboard of a video.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/aivideo:generate',
    ],
    'local_aivideo_get_captions' => [
        'classname' => '\local_aivideo\external\get_captions',
        'description' => 'Captions and transcripts for the audio and video players on a course page.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_aivideo_send_turn' => [
        'classname' => '\local_aivideo\external\send_turn',
        'description' => 'Say something in a speaking exercise and get the answer of the partner.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/aivideo:voicelab',
    ],
    'local_aivideo_speak_turn' => [
        'classname' => '\local_aivideo\external\speak_turn',
        'description' => 'Have an answer of the partner read aloud.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/aivideo:voicelab',
    ],
    'local_aivideo_finish_dialogue' => [
        'classname' => '\local_aivideo\external\finish_dialogue',
        'description' => 'End a dialogue and get feedback.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/aivideo:voicelab',
    ],
];
