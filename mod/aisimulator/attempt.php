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
 * An attempt for its learner: the conversation or logbook, and later the result.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use core\output\notification;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\simulation;
use mod_aisimulator\output\attempt_page;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$attempt = attempts::get($id);
if (!$attempt) {
    throw new moodle_exception('error:noattempt', 'mod_aisimulator');
}
[$course, $cm] = get_course_and_cm_from_instance($attempt->aisimulator, 'aisimulator');
require_course_login($course, true, $cm);
$simulation = simulation::from_cm($cm);
require_capability('mod/aisimulator:view', $simulation->context);
if ($attempt->userid !== (int)$USER->id) {
    // The same link leads teachers to their own page, for example from the log.
    gate::require_grade($simulation, $attempt);
    redirect(new moodle_url('/mod/aisimulator/review.php', ['id' => $attempt->id]));
}
$url = new moodle_url('/mod/aisimulator/attempt.php', ['id' => $attempt->id]);

if ($action === 'submit') {
    require_sesskey();
    require_capability('mod/aisimulator:attempt', $simulation->context);
    attempts::submit($simulation, $attempt->id);
    redirect($url, get_string('attempt:submitted', 'mod_aisimulator'), null, notification::NOTIFY_SUCCESS);
}

$PAGE->set_url($url);
$PAGE->set_title(format_string($course->shortname) . ': ' . $cm->get_formatted_name());
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->set_attrs(['hidecompletion' => true, 'description' => '']);
$PAGE->navbar->add(get_string('attempt:number', 'mod_aisimulator', $attempt->attempt));

$page = new attempt_page($simulation, $attempt, gate::obstacle($simulation, (int)$USER->id));
if ($page->can_talk()) {
    $PAGE->requires->js_call_amd('mod_aisimulator/attempt', 'init');
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_aisimulator/attempt', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
