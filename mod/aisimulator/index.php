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
 * All simulations of a course.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_aisimulator\event\course_module_instance_list_viewed;

$id = required_param('id', PARAM_INT);

$course = get_course($id);
require_course_login($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_url('/mod/aisimulator/index.php', ['id' => $id]);

$event = course_module_instance_list_viewed::create(['context' => context_course::instance($course->id)]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$title = get_string('modulenameplural', 'mod_aisimulator');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title);

$table = new html_table();
$table->head = [get_string('sectionname', 'format_' . $course->format), get_string('name'),
    get_string('form:timeclose', 'mod_aisimulator')];
foreach (get_fast_modinfo($course)->get_instances_of('aisimulator') as $cm) {
    if ($cm->uservisible) {
        $timeclose = $cm->customdata['timeclose'] ?? 0;
        $table->data[] = [
            get_section_name($course, $cm->sectionnum),
            html_writer::link($cm->url, $cm->get_formatted_name(), $cm->visible ? [] : ['class' => 'dimmed']),
            $timeclose ? userdate($timeclose) : '-',
        ];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('none', 'mod_aisimulator'), 'info', false);
echo $OUTPUT->footer();
