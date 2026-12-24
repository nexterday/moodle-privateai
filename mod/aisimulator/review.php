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
 * One attempt for graders: what was said, what the AI suggests, and the result for the learner.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\output\notification;
use mod_aisimulator\form\review_form;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\results;
use mod_aisimulator\local\simulation;
use mod_aisimulator\output\review_page;
use mod_aisimulator\task\assess_attempt;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$attempt = attempts::get($id);
if (!$attempt) {
    throw new moodle_exception('error:noattempt', 'mod_aisimulator');
}
[$course, $cm] = get_course_and_cm_from_instance($attempt->aisimulator, 'aisimulator');
require_login($course, false, $cm);
$simulation = simulation::from_cm($cm);
gate::require_grade($simulation, $attempt);
$url = new moodle_url('/mod/aisimulator/review.php', ['id' => $attempt->id]);
$reporturl = new moodle_url('/mod/aisimulator/report.php', ['id' => $cm->id]);

if ($action === 'delete') {
    require_sesskey();
    attempts::delete($simulation, $attempt);
    redirect($reporturl, get_string('review:deleted', 'mod_aisimulator'), null, notification::NOTIFY_SUCCESS);
}
if ($action === 'assess' && $attempt->state === attempts::ASSESSED) {
    require_sesskey();
    attempts::update($attempt, ['state' => attempts::SUBMITTED, 'assessment' => results::blank($simulation->record->criteria)]);
    assess_attempt::queue($attempt->id);
    redirect($url, get_string('review:assessing', 'mod_aisimulator'), null, notification::NOTIFY_SUCCESS);
}

$PAGE->set_url($url);
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('review', 'mod_aisimulator'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();
$PAGE->navbar->add(get_string('attempts', 'mod_aisimulator'), $reporturl);
$PAGE->navbar->add(get_string('review', 'mod_aisimulator'));

$form = null;
if ($attempt->state !== attempts::OPEN) {
    $form = new review_form($url, ['attempt' => $attempt, 'isgraded' => $simulation->is_graded()]);
    if ($form->is_cancelled()) {
        redirect($reporturl);
    }
    $result = $form->get_result();
    if ($result) {
        results::release($simulation, $attempt, $result, (int)$USER->id);
        redirect($reporturl, get_string('review:released', 'mod_aisimulator'), null, notification::NOTIFY_SUCCESS);
    }
}

$page = new review_page($simulation, $attempt, $form);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_aisimulator/review', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
