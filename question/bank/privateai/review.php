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
 * Look at written questions and save them in the question bank.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use qbank_privateai\local\jobs;
use qbank_privateai\local\saver;
use qbank_privateai\output\review;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$c = 'qbank_privateai';

require_login();
\core_question\local\bank\helper::require_plugin_enabled('qbank_privateai');
$job = jobs::get($id);
if (!$job || $job->kind !== jobs::WRITE) {
    throw new moodle_exception('error:gone', $c);
}
$context = context::instance_by_id($job->contextid);
$ismodule = $context->contextlevel == CONTEXT_MODULE;
if ($ismodule) {
    [$course, $cm] = get_course_and_cm_from_cmid($context->instanceid);
    require_login($course, false, $cm);
} else {
    require_login($job->courseid);
}
require_capability('qbank/privateai:generate', $context);
if ($job->userid !== (int)$USER->id) {
    throw new moodle_exception('error:notyours', $c);
}

$bankparams = $ismodule ? ['cmid' => $context->instanceid] : ['courseid' => $job->courseid];
$url = new moodle_url('/question/bank/privateai/review.php', ['id' => $id]);
$writeurl = new moodle_url('/question/bank/privateai/write.php', $bankparams);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('review', $c));
$PAGE->set_heading($COURSE->fullname);
$PAGE->activityheader->disable();
$PAGE->navbar->add(get_string('write', $c), $writeurl);
$PAGE->navbar->add(get_string('review', $c));

$category = $job->params['category'];
if ($action === 'delete' && confirm_sesskey()) {
    jobs::delete($id);
    redirect($writeurl, get_string('review:deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'save' && confirm_sesskey()) {
    $category = required_param('category', PARAM_SEQUENCE);
    $picked = optional_param_array('pick', [], PARAM_INT);
    $levels = optional_param_array('level', [], PARAM_ALPHA);
    $chosen = [];
    foreach ($picked as $number => $value) {
        $chosen[(int)$number] = $levels[$number] ?? '';
    }
    $isready = optional_param('status', 'draft', PARAM_ALPHA) === 'ready';
    $count = saver::save($job, $chosen, (int)$category, $isready);
    if ($count) {
        $bank = new moodle_url('/question/edit.php', $bankparams + ['cat' => $category]);
        $text = get_string('review:saved', $c, $count) . ' '
            . html_writer::link($bank, get_string('review:tobank', $c), ['class' => 'alert-link']);
        redirect($url, $text, null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url, get_string('review:nothing', $c), null, \core\output\notification::NOTIFY_WARNING);
}

$export = review::export($job, $context, $category);
if ($export['iswaiting']) {
    $PAGE->set_periodic_refresh_delay(15);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('review', $c));
echo $OUTPUT->render_from_template('qbank_privateai/review', $export);
echo html_writer::tag('p', html_writer::link($writeurl, get_string('review:back', $c)), ['class' => 'mt-4']);
echo $OUTPUT->footer();
