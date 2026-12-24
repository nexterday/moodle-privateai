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
 * Cache definitions for local_privateai.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Query embeddings keyed by a hash of model and text, so repeated questions skip the embed call.
    'queryembeddings' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => false,
        'ttl' => 86400,
        'staticacceleration' => true,
        'staticaccelerationsize' => 50,
        'invalidationevents' => ['local_privateai_modelchanged'],
    ],
    // Courses a user may search, computed once per request.
    'accesscourses' => [
        'mode' => cache_store::MODE_REQUEST,
        'simplekeys' => true,
        'simpledata' => true,
    ],
    // Whether a user is staff somewhere, for the notice about breakers. Only filled while a breaker is on.
    'staff' => [
        'mode' => cache_store::MODE_SESSION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 3600,
    ],
    // Deadlines and news of a user, see local\desk. Deleted when something of theirs changes.
    'desk' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 180,
    ],
    // Answers being written, for browsers that ask for the text so far. Deleted once the complete answer was read.
    'partialanswers' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 600,
    ],
    // Places of people who wait for the first word of an answer, see local\waiting_line. Holds times only.
    'waitingline' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 600,
    ],
    // First and family names of the people in a course, for the scrubber. Short-lived, so new enrolments count soon.
    'scrubbernames' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 600,
        'staticacceleration' => true,
        'staticaccelerationsize' => 20,
    ],
    // Model list returned by the Ollama server, shown on the diagnostics page and used for health checks.
    'models' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 300,
    ],
];
