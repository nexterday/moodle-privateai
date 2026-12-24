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
 * A learner says how they used AI for an assignment.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use assignfeedback_privateai\form\log_form;
use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\gate;

$id = required_param('id', PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$c = 'assignfeedback_privateai';
[$course, $cm] = get_course_and_cm_from_cmid($id, 'assign');
require_login($course, true, $cm);
$assign = gate::assign($id);
$context = $assign->get_context();
require_capability('mod/assign:submit', $context);
if (!ai_log::is_on($assign)) {
    throw new moodle_exception('error:lognotasked', $c);
}
$url = new moodle_url('/mod/assign/feedback/privateai/log.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('log', $c));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['description' => '']);
$PAGE->navbar->add(get_string('log', $c));

$open = ai_log::is_open($assign, (int)$USER->id);
if ($delete) {
    require_sesskey();
    ai_log::delete($assign, (int)$USER->id, $delete);
    redirect($url, get_string('log:deleted', $c));
}
$form = $open ? new log_form($url) : null;
if ($form && $data = $form->get_data()) {
    ai_log::add($assign, (int)$USER->id, $data->tool, $data->purpose, $data->note);
    redirect($url, get_string('log:added', $c));
}

$entries = ai_log::entries((int)$assign->get_instance()->id, [(int)$USER->id]);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('assignfeedback_privateai/log', [
    'entries' => ai_log::export($entries),
    'hasentries' => (bool)$entries,
    'open' => $open,
    'actionurl' => $url->out_omit_querystring(),
    'cmid' => $id,
    'sesskey' => sesskey(),
    'backurl' => (new moodle_url('/mod/assign/view.php', ['id' => $id]))->out(false),
]);
$form?->display();
echo $OUTPUT->footer();
