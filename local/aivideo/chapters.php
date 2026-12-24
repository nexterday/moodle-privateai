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
 * Chapters of a transcript and the questions at their ends, for teachers.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\form\chapters_form;
use local_aivideo\local\chapters;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\output\job_status;
use local_aivideo\output\notices;
use local_aivideo\pipeline\chapters as pipeline;
use local_privateai\api;

require(__DIR__ . '/../../config.php');

$transcript = jobs::get(required_param('id', PARAM_INT));
$context = $transcript ? context::instance_by_id($transcript->contextid, IGNORE_MISSING) : false;
if (!$context) {
    throw new moodle_exception('error:notranscript', 'local_aivideo');
}
[, $course, $cm] = get_context_info_array($context->id);
require_login($course, true, $cm);
require_capability('local/aivideo:transcribe', $context);
if ($transcript->jobkind !== 'transcribe' || !files::can_see_result($transcript, $context, (int)$USER->id)) {
    throw new moodle_exception('error:notranscript', 'local_aivideo', new moodle_url('/course/view.php', ['id' => $course->id]));
}
$url = new moodle_url('/local/aivideo/chapters.php', ['id' => $transcript->id]);
$back = new moodle_url('/local/aivideo/transcript.php', ['id' => $transcript->id]);
if (!chapters::is_possible($transcript)) {
    throw new moodle_exception('error:notimes', 'local_aivideo', $back);
}

$title = get_string('chapters:titleof', 'local_aivideo', format_string($transcript->title, true, ['context' => $context]));
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
if ($cm) {
    $PAGE->activityheader->disable();
}

$isready = api::is_available() && api::get_engine_state(pipeline::TASK)['ready'];
if (optional_param('action', '', PARAM_ALPHA) === 'start' && data_submitted()) {
    require_sesskey();
    if (!$isready) {
        // The page says why.
        redirect($url);
    }
    chapters::start($transcript, (int)$USER->id);
    redirect($url, get_string('chapters:started', 'local_aivideo'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$job = chapters::latest_job($transcript->id);
$active = $job && jobs::is_active($job);
$chapters = chapters::get($transcript->id);
$form = null;
// While new suggestions are on their way, changes to the old ones would be lost.
if ($chapters && !$active) {
    $form = new chapters_form($url, ['chapters' => $chapters]);
    $form->set_data(['id' => $transcript->id]);
    if ($form->is_cancelled()) {
        redirect($back);
    }
    $data = $form->get_data();
    if ($data) {
        chapters::edit($transcript, $form->chapters($data));
        redirect($back, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$PAGE->requires->js_call_amd('local_aivideo/recordings', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo notices::html($context, pipeline::TASK);
echo $OUTPUT->render_from_template('local_aivideo/chapters', [
    'job' => $job && $job->status !== jobs::READY ? job_status::export($job) : null,
    'haschapters' => (bool)$chapters,
    'canstart' => $isready && !$active,
    'actionurl' => $url->out(false),
    'backurl' => $back->out(false),
    'sesskey' => sesskey(),
]);
$form?->display();
echo $OUTPUT->footer();
