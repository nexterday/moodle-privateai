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
 * All attempts of learners in a simulation, for graders.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_aisimulator\local\simulation;
use mod_aisimulator\output\report_page;

$id = required_param('id', PARAM_INT);
$pageno = optional_param('page', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'aisimulator');
require_login($course, false, $cm);
$simulation = simulation::from_cm($cm);
require_capability('mod/aisimulator:grade', $simulation->context);

$url = new moodle_url('/mod/aisimulator/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($course->shortname) . ': ' . get_string('attempts', 'mod_aisimulator'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->activityheader->disable();

$page = new report_page($simulation, max(0, $pageno));
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('attempts', 'mod_aisimulator'));
groups_print_activity_menu($cm, $url);
echo $OUTPUT->render_from_template('mod_aisimulator/report', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
