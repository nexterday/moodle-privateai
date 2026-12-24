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
 * The transcript of a recording.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\chapters;
use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\output\transcript_page;

require(__DIR__ . '/../../config.php');

$job = jobs::get(required_param('id', PARAM_INT));
$time = optional_param('t', null, PARAM_INT);
$time = $time === null ? null : max(0, $time);
$context = $job ? context::instance_by_id($job->contextid, IGNORE_MISSING) : false;
if (!$context) {
    throw new moodle_exception('error:notranscript', 'local_aivideo');
}
[, $course, $cm] = get_context_info_array($context->id);
require_login($course, true, $cm);
if ($job->jobkind !== 'transcribe' || !files::can_see_result($job, $context, (int)$USER->id)) {
    throw new moodle_exception('error:notranscript', 'local_aivideo', new moodle_url('/course/view.php', ['id' => $course->id]));
}

$title = format_string($job->title, true, ['context' => $context]);
$PAGE->set_url('/local/aivideo/transcript.php', ['id' => $job->id] + ($time === null ? [] : ['t' => $time]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('transcript:titleof', 'local_aivideo', $title));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
if ($cm) {
    $PAGE->activityheader->disable();
}

$page = new transcript_page(
    $job,
    $time,
    jobs::can_control($job, (int)$USER->id),
    chapters::can_edit($job, (int)$USER->id)
);
$data = $page->export_for_template($OUTPUT);
if ($data['linked'] || $data['foundat']) {
    $PAGE->requires->js_call_amd('local_aivideo/transcript', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('transcript:titleof', 'local_aivideo', $title));
echo $OUTPUT->render_from_template('local_aivideo/transcript', $data);
echo $OUTPUT->footer();
