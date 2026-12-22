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
 * Test questions of a course, for its teachers.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\form\golden_question_form;
use local_privateai\local\golden_set;

$courseid = required_param('courseid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$deleteid = optional_param('deleteid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('error:badcontext', 'local_privateai');
}
require_capability('local/privateai:configure', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/golden_questions.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('golden:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($deleteid) {
    require_sesskey();
    golden_set::delete($deleteid, $courseid);
    redirect($url, get_string('golden:deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

$activities = [];
foreach (get_fast_modinfo($course)->get_cms() as $cm) {
    if ($cm->uservisible && !$cm->deletioninprogress) {
        $activities[(int)$cm->id] = $cm->get_formatted_name();
    }
}
$form = new golden_question_form($url, ['courseid' => $courseid, 'activities' => $activities, 'editing' => $id > 0]);
if ($id) {
    $form->set_data(golden_set::get($id, $courseid));
}
if ($form->is_cancelled()) {
    redirect($url);
}
if ($data = $form->get_data()) {
    golden_set::save($courseid, $data->question, (int)$data->cmid, (int)$data->id);
    redirect($url, get_string('golden:saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

$questions = [];
foreach (golden_set::get_all($courseid) as $question) {
    $questions[] = [
        'id' => (int)$question->id,
        'question' => $question->question,
        'activity' => $activities[(int)$question->cmid] ?? '',
        'editurl' => (new moodle_url($url, ['id' => $question->id]))->out(false),
    ];
}
$canrun = has_capability('local/privateai:manage', context_system::instance());
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_privateai/golden_questions', [
    'questions' => $questions,
    'hasquestions' => (bool)$questions,
    'editing' => $id > 0,
    'full' => !$id && count($questions) >= golden_set::MAX,
    'max' => golden_set::MAX,
    'form' => $form->render(),
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'runurl' => $canrun ? (new moodle_url('/local/privateai/evaluation.php', ['courseid' => $courseid]))->out(false) : '',
]);
echo $OUTPUT->footer();
