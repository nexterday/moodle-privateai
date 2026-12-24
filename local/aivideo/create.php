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
 * Wizard "Make a video".
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\form\video_form;
use local_aivideo\local\jobs;
use local_aivideo\local\planner;
use local_aivideo\local\video_projects;
use local_aivideo\output\notices;
use local_privateai\api;

require(__DIR__ . '/../../config.php');

$course = get_course(required_param('courseid', PARAM_INT));
$cmid = optional_param('cmid', 0, PARAM_INT);
$from = optional_param('from', 0, PARAM_INT);
$context = context_course::instance($course->id);
require_login($course);
require_capability('local/aivideo:generate', $context);

$url = new moodle_url('/local/aivideo/create.php', ['courseid' => $course->id]);
$jobsurl = new moodle_url('/local/aivideo/index.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('video:make', 'local_aivideo'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$ispossible = video_projects::is_possible($context, (int)$USER->id) && api::get_engine_state(planner::TASK)['ready'];
$form = null;
if ($ispossible) {
    $form = new video_form($url, ['context' => $context, 'userid' => (int)$USER->id]);
    if ($form->is_cancelled()) {
        redirect($jobsurl);
    }
    $data = $form->get_data();
    if ($data) {
        $jobid = video_projects::start($context, $data, (int)$USER->id);
        redirect(
            new moodle_url('/local/aivideo/storyboard.php', ['id' => $jobid]),
            get_string('video:started', 'local_aivideo'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if (!$form->is_submitted()) {
        // A video can be planned again with a changed request; the earlier one stays.
        $before = $from ? jobs::get($from) : null;
        $isown = $before && $before->jobkind === 'create' && $before->contextid === (int)$context->id
            && jobs::can_control($before, (int)$USER->id);
        $draftid = file_get_submitted_draft_itemid('files');
        $itemid = $isown ? $before->id : null;
        file_prepare_draft_area(
            $draftid,
            $context->id,
            'local_aivideo',
            jobs::MATERIALAREA,
            $itemid,
            video_projects::file_options()
        );
        $form->set_data(['courseid' => $course->id, 'files' => $draftid] + ($isown ? $before->optionsjson + [
            'prompt' => $before->teacherprompt,
            'title' => empty($before->optionsjson['named']) ? '' : $before->title,
            'cmids' => $before->sourcecmids,
            'urls' => implode("\n", $before->sourceurls),
            'videotype' => $before->videotype,
            'language' => $before->language,
        ] : [
            'cmids' => $cmid ? [$cmid] : [],
            'language' => substr($course->lang ?: current_language(), 0, 2),
        ]));
    }
    $PAGE->requires->js_call_amd('local_aivideo/wizard', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('video:make', 'local_aivideo'));
$notice = notices::html($context, planner::TASK);
echo $notice;
if ($form) {
    echo html_writer::tag('p', get_string('video:intro', 'local_aivideo'));
    echo $OUTPUT->render_from_template('local_aivideo/wizard', ['steps' => array_map(static fn(string $step, int $i): array => [
        'step' => $step,
        'number' => $i + 1,
        'label' => get_string('video:step_' . $step, 'local_aivideo'),
        'current' => $i === 0,
    ], video_form::STEPS, array_keys(video_form::STEPS))]);
    $form->display();
} else if ($notice === '') {
    echo $OUTPUT->notification(get_string('error:novideo', 'local_aivideo'), \core\output\notification::NOTIFY_INFO, false);
}
echo $OUTPUT->footer();
