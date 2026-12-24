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
 * A simulation: what it is about, and the attempts of the current user.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

use mod_aisimulator\event\course_module_viewed;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\simulation;
use mod_aisimulator\output\view_page;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'aisimulator');
require_course_login($course, true, $cm);
$simulation = simulation::from_cm($cm);
require_capability('mod/aisimulator:view', $simulation->context);
$PAGE->set_url($simulation->url());

if ($action === 'start') {
    require_sesskey();
    require_capability('mod/aisimulator:attempt', $simulation->context);
    $attemptid = attempts::start($simulation, (int)$USER->id);
    redirect(new moodle_url('/mod/aisimulator/attempt.php', ['id' => $attemptid]));
}

$event = course_module_viewed::create(['objectid' => $simulation->record->id, 'context' => $simulation->context]);
$event->add_record_snapshot('course', $course);
$event->trigger();
(new completion_info($course))->set_module_viewed($cm);

$PAGE->set_title(format_string($course->shortname) . ': ' . $cm->get_formatted_name());
$PAGE->set_heading(format_string($course->fullname));

$obstacle = gate::obstacle($simulation, (int)$USER->id);
$page = new view_page($simulation, (int)$USER->id, $obstacle, gate::solution_url($simulation));
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_aisimulator/view', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
