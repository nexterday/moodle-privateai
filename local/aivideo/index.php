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
 * Audio and video jobs of a course.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\files;
use local_aivideo\local\jobs;
use local_aivideo\local\video_projects;
use local_privateai\api;

require(__DIR__ . '/../../config.php');

$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$course = get_course($courseid);
$context = context_course::instance($course->id);
require_login($course);
if (!files::can_see_jobs($context)) {
    throw new required_capability_exception($context, 'local/aivideo:transcribe', 'nopermissions', '');
}

$url = new moodle_url('/local/aivideo/index.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('jobs:title', 'local_aivideo'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if (in_array($action, ['cancel', 'restart', 'delete'], true)) {
    require_sesskey();
    $job = jobs::get(required_param('jobid', PARAM_INT));
    if (!$job || $job->courseid !== (int)$course->id || !jobs::can_control($job, (int)$USER->id)) {
        throw new moodle_exception('error:notyourjob', 'local_aivideo', $url);
    }
    if ($action === 'restart' && $job->jobkind === 'create') {
        // Planning again throws the storyboard away, so the engine has to be there first.
        video_projects::require_engine();
    }
    $done = match ($action) {
        'cancel' => jobs::cancel($job->id),
        'restart' => jobs::restart($job->id),
        'delete' => jobs::delete($job->id),
    };
    redirect(
        $url,
        get_string($done ? 'jobs:' . $action . '_done' : 'jobs:changed', 'local_aivideo'),
        null,
        $done ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO
    );
}

$report = \core_reportbuilder\system_report_factory::create(
    \local_aivideo\reportbuilder\local\systemreports\jobs::class,
    $context,
    'local_aivideo'
);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('jobs:title', 'local_aivideo'));
$policy = api::get_policy_state($context);
if (!api::is_available()) {
    echo $OUTPUT->notification(get_string('notice:off', 'local_aivideo'), \core\output\notification::NOTIFY_INFO, false);
} else if ($policy['resting']) {
    echo $OUTPUT->notification($policy['message'], \core\output\notification::NOTIFY_INFO, false);
} else if (!array_intersect(['transcribe', 'speak', 'render'], api::get_capabilities()['features'])) {
    echo $OUTPUT->notification(get_string('notice:noworker', 'local_aivideo'), \core\output\notification::NOTIFY_INFO, false);
}
echo html_writer::tag('p', get_string('jobs:intro', 'local_aivideo'));
if (video_projects::is_possible($context, (int)$USER->id)) {
    echo html_writer::tag('p', html_writer::link(
        new moodle_url('/local/aivideo/create.php', ['courseid' => $course->id]),
        get_string('video:make', 'local_aivideo'),
        ['class' => 'btn btn-primary']
    ));
}
echo $report->output();
echo html_writer::tag('p', html_writer::link(
    new moodle_url('/local/aivideo/recordings.php', ['courseid' => $course->id]),
    get_string('jobs:torecordings', 'local_aivideo')
));
echo $OUTPUT->footer();
