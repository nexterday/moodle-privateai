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
 * The drafts of an assignment: how many are ready, wait or failed, and drafts for the whole class.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../../config.php');

use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;
use assignfeedback_privateai\local\gate;
use assignfeedback_privateai\local\requests;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$c = 'assignfeedback_privateai';
[$course, $cm] = get_course_and_cm_from_cmid($id, 'assign');
require_login($course, true, $cm);
$assign = gate::assign($id);
gate::require_draft($assign);
$context = $assign->get_context();
$assignmentid = (int)$assign->get_instance()->id;
$own = gate::own_submissions($assign);
$url = new moodle_url('/mod/assign/feedback/privateai/overview.php', ['id' => $id]);
$PAGE->set_url($url);
$PAGE->set_title(get_string('overview', $c));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->set_attrs(['description' => '']);
$PAGE->navbar->add(get_string('overview', $c));
$obstacle = gate::obstacle($context, (int)$USER->id, drafter::TASK);

if ($action !== '') {
    require_sesskey();
    if ($action === 'cancel') {
        requests::cancel($assignmentid, $own);
        redirect($url, get_string('overview:cancelled', $c));
    }
    if ($action === 'all' && $obstacle['message'] === '') {
        core_php_time_limit::raise(300);
        $count = requests::add($assign, gate::learners($assign), (int)$USER->id, true);
        redirect($url, $count ? get_string('overview:added', $c, $count) : get_string('overview:nothing', $c));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('assignfeedback_privateai/overview', [
    'actionurl' => $url->out_omit_querystring(),
    'id' => $id,
    'sesskey' => sesskey(),
    'notice' => $obstacle['message'],
    'noticeurl' => $obstacle['url']?->out(false) ?? '',
    'ready' => drafts::count_submissions($assignmentid, $own),
    'gradingurl' => (new moodle_url('/mod/assign/view.php', ['id' => $id, 'action' => 'grading']))->out(false),
] + requests::summary($assignmentid, $own));
echo $OUTPUT->footer();
