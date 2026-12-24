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
 * Starts and deletes audio versions of a Page or a Book, then goes back to the text.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\notification;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;

require(__DIR__ . '/../../config.php');

$cmid = required_param('cmid', PARAM_INT);
$chapterid = optional_param('chapterid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$language = optional_param('language', '', PARAM_ALPHANUMEXT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
$PAGE->set_url('/local/aivideo/listen.php', ['cmid' => $cm->id, 'chapterid' => $chapterid]);

if (!narrations::text($context, $chapterid)) {
    throw new moodle_exception('error:textgone', 'local_aivideo', new moodle_url('/course/view.php', ['id' => $course->id]));
}
$url = narrations::page_url($context, $chapterid);
if (!data_submitted() || !in_array($action, ['start', 'startall', 'delete'], true)) {
    redirect($url);
}

require_sesskey();
require_capability('local/aivideo:generate', $context);
if ($action === 'delete') {
    $job = jobs::get(required_param('jobid', PARAM_INT));
    if (!$job || $job->jobkind !== 'narrate' || $job->contextid !== (int)$context->id || !jobs::can_control($job, (int)$USER->id)) {
        throw new moodle_exception('error:nojob', 'local_aivideo', $url);
    }
    $message = get_string(jobs::delete($job->id) ? 'listen:deleted' : 'jobs:changed', 'local_aivideo');
} else if ($action === 'startall') {
    $message = get_string('listen:startedall', 'local_aivideo', narrations::start_all($context, $language, (int)$USER->id));
} else {
    narrations::start($context, $chapterid, $language, (int)$USER->id);
    $message = get_string('listen:started', 'local_aivideo');
}
redirect($url, $message, null, notification::NOTIFY_SUCCESS);
