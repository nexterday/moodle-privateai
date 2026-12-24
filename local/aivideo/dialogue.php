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
 * A dialogue of a learner with the partner of a speaking exercise.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\dialogues;
use local_aivideo\local\partner;
use local_aivideo\local\practices;
use local_aivideo\output\dialogue_page;
use local_aivideo\output\notices;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$dialogue = dialogues::get($id);
$practice = $dialogue ? practices::get($dialogue->practiceid) : null;
if (!$practice) {
    throw new moodle_exception('error:nodialogue', 'local_aivideo');
}
$course = get_course($practice->courseid);
$context = context_course::instance($course->id);
require_login($course);
require_capability('local/aivideo:voicelab', $context);
if ($dialogue->userid !== (int)$USER->id) {
    // Also for teachers and managers: nobody else reads what a learner said.
    throw new moodle_exception('error:nodialogue', 'local_aivideo');
}

$title = format_string($practice->title, true, ['context' => $context]);
$PAGE->set_url(new moodle_url('/local/aivideo/dialogue.php', ['id' => $id]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add(
    get_string('practice:title', 'local_aivideo'),
    new moodle_url('/local/aivideo/practice.php', ['courseid' => $course->id])
);
$PAGE->navbar->add($title);

$obstacle = '';
if ($dialogue->status === dialogues::OPEN) {
    $ishidden = !$practice->visible && !practices::can_manage($context, (int)$USER->id);
    $obstacle = $ishidden ? get_string('error:practicehidden', 'local_aivideo') : practices::obstacle($context);
    if ($obstacle === '') {
        $PAGE->requires->js_call_amd('local_aivideo/dialogue', 'init');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo notices::explain($obstacle, partner::TASK);
$widget = new dialogue_page($practice, $dialogue, $obstacle === '');
echo $OUTPUT->render_from_template('local_aivideo/dialogue', $widget->export_for_template($OUTPUT));
echo $OUTPUT->footer();
