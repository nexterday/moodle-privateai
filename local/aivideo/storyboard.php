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
 * Page of a video: follow the planning, check and change the scenes, have the video made, and watch it.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\jobs;
use local_aivideo\local\production;
use local_aivideo\local\storyboard;
use local_aivideo\local\video_projects;
use local_aivideo\output\notices;
use local_aivideo\output\storyboard_page;

require(__DIR__ . '/../../config.php');

$job = jobs::get(required_param('id', PARAM_INT));
if (!$job || $job->jobkind !== 'create') {
    throw new moodle_exception('error:nostoryboard', 'local_aivideo');
}
$course = get_course($job->courseid);
$context = context_course::instance($course->id);
require_login($course);
$jobsurl = new moodle_url('/local/aivideo/index.php', ['courseid' => $course->id]);
if (!jobs::can_control($job, (int)$USER->id)) {
    throw new moodle_exception('error:notyourjob', 'local_aivideo', new moodle_url('/course/view.php', ['id' => $course->id]));
}
$url = new moodle_url('/local/aivideo/storyboard.php', ['id' => $job->id]);

$action = optional_param('action', '', PARAM_ALPHA);
if (in_array($action, ['make', 'reopen', 'restart', 'delete'], true) && data_submitted()) {
    require_sesskey();
    if ($action === 'make' && !video_projects::is_possible($context, (int)$USER->id)) {
        throw new moodle_exception('error:novideo', 'local_aivideo', $url);
    }
    if ($action === 'restart') {
        // Planning again throws the storyboard away, so the engine has to be there first.
        video_projects::require_engine();
    }
    $obstacle = $action === 'make' ? production::obstacle(storyboard::get($job)['scenes']) : '';
    if ($obstacle !== '') {
        throw new moodle_exception($obstacle, 'local_aivideo', $url);
    }
    $done = match ($action) {
        'make' => jobs::make_video($job->id),
        'reopen' => jobs::reopen($job->id),
        'restart' => jobs::restart($job->id),
        'delete' => jobs::delete($job->id),
    };
    redirect(
        $done && $action === 'delete' ? $jobsurl : $url,
        get_string($done ? 'storyboard:' . $action . '_done' : 'jobs:changed', 'local_aivideo'),
        null,
        $done ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO
    );
}

$name = format_string($job->title, true, ['context' => $context]);
$title = get_string($job->status === jobs::READY ? 'video:titleof' : 'storyboard:titleof', 'local_aivideo', $name);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->requires->js_call_amd('local_aivideo/' . ($job->status === jobs::REVIEW ? 'storyboard' : 'recordings'), 'init');

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo notices::html($context);
echo $OUTPUT->render_from_template('local_aivideo/storyboard', (new storyboard_page($job))->export_for_template($OUTPUT));
echo $OUTPUT->footer();
