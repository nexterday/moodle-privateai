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
 * Hints for a learner on their draft.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use assignfeedback_privateai\local\ai_log;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\hints;

$id = required_param('id', PARAM_INT);
$ask = optional_param('ask', 0, PARAM_BOOL);
$markrow = optional_param('row', 0, PARAM_INT);
$c = 'assignfeedback_privateai';
[$course, $cm] = get_course_and_cm_from_cmid($id, 'assign');
require_login($course, true, $cm);
$assign = gate::assign($id);
require_capability('mod/assign:submit', $assign->get_context());
$userid = (int)$USER->id;
$url = hints::url($assign);
$PAGE->set_url($url);
$PAGE->set_title(get_string('hints', $c));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['description' => '']);
$PAGE->navbar->add(get_string('hints', $c));

$rows = hints::of_learner($assign, $userid);
$ison = hints::is_on($assign) && hints::criteria($assign);
if (!$ison && !$rows) {
    throw new moodle_exception('error:hintsoff', $c, new moodle_url('/mod/assign/view.php', ['id' => $id]));
}
if ($ask) {
    require_sesskey();
    hints::ask($assign, $userid);
    redirect($url);
}
if ($markrow) {
    require_sesskey();
    $key = required_param('key', PARAM_ALPHANUMEXT);
    hints::mark($assign, $userid, $markrow, $key, optional_param('mark', '', PARAM_ALPHA));
    $place = optional_param('fromlist', 0, PARAM_BOOL) ? "apai-list-$markrow" : "apai-hint-$markrow-$key";
    redirect(new moodle_url($url, [], $place));
}

$state = $ison ? hints::state($assign, $userid)
    : ['left' => 0, 'waiting' => false, 'closes' => 0, 'reason' => get_string('error:hintsoff', $c)];
$submission = gate::submission($assign, $userid);
$newest = reset($rows);
$results = hints::export_own($rows, $submission);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('assignfeedback_privateai/hints', [
    'actionurl' => $url->out_omit_querystring(),
    'cmid' => $id,
    'sesskey' => sesskey(),
    'canask' => $state['reason'] === '',
    'reason' => $state['reason'],
    'waiting' => $state['waiting'],
    'url' => $url->out(false),
    'left' => $state['left'],
    'closes' => $state['closes'] ? userdate($state['closes'], get_string('strftimedatetimeshort', 'langconfig')) : '',
    'shared' => hints::is_shared($assign),
    'error' => $newest && $newest->status === hints::FAILED ? (string)$newest->error : '',
    'results' => $results,
    'hasresults' => (bool)$results,
    'logurl' => $results && ai_log::is_open($assign, $userid)
        ? (new moodle_url('/mod/assign/feedback/privateai/log.php', ['id' => $id]))->out(false) : '',
    'backurl' => (new moodle_url('/mod/assign/view.php', ['id' => $id]))->out(false),
]);
echo $OUTPUT->footer();
