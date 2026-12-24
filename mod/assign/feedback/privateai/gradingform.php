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
 * Have the rubric or marking guide of an assignment drafted, then go on in Moodle's own editor.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/filelib.php');

use assignfeedback_privateai\form\gradingform_form;
use assignfeedback_privateai\local\form_drafter;
use assignfeedback_privateai\local\gate;

$id = required_param('id', PARAM_INT);
$method = required_param('method', PARAM_ALPHA);
$c = 'assignfeedback_privateai';
[$course, $cm] = get_course_and_cm_from_cmid($id, 'assign');
require_login($course, true, $cm);
$assign = gate::assign($id);
$context = $assign->get_context();
require_capability('moodle/grade:managegradingforms', $context);
require_capability('assignfeedback/privateai:draft', $context);
$obstacle = gate::obstacle($context, (int)$USER->id, form_drafter::TASK)['message'];
if ($obstacle !== '') {
    throw new moodle_exception('error:resting', $c, '', $obstacle);
}
$controller = form_drafter::free_controller($context, $method);
if (!$controller) {
    throw new moodle_exception('error:formexists', $c);
}
$url = new moodle_url('/mod/assign/feedback/privateai/gradingform.php', ['id' => $id, 'method' => $method]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('form:title_' . $method, $c));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['description' => '']);
$PAGE->navbar->add(get_string('form:title_' . $method, $c));

$form = new gradingform_form($url, ['method' => $method]);
$error = '';
if ($form->is_cancelled()) {
    redirect($controller->get_editor_url());
} else if ($data = $form->get_data()) {
    core_php_time_limit::raise(600);
    try {
        $criteria = form_drafter::write(
            $assign,
            $method,
            $data->notes,
            (int)$data->criteria,
            (int)($data->levels ?? 0),
            (int)$USER->id
        );
        $editor = form_drafter::store($assign, $method, $criteria, (int)$USER->id);
        redirect($editor, get_string('form:done', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('form:title_' . $method, $c));
if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error', false);
}
echo html_writer::tag('p', get_string('form:intro', $c));
$form->display();
echo $OUTPUT->footer();
