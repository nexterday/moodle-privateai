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
 * Write or change a speaking exercise.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\form\practice_form;
use local_aivideo\local\practices;

require(__DIR__ . '/../../config.php');

$course = get_course(required_param('courseid', PARAM_INT));
$id = optional_param('id', 0, PARAM_INT);
$context = context_course::instance($course->id);
require_login($course);
require_capability('local/aivideo:generate', $context);
$listurl = new moodle_url('/local/aivideo/practice.php', ['courseid' => $course->id]);
$practice = $id ? practices::get($id) : null;
if ((int)$course->id === (int)SITEID || ($id && (!$practice || $practice->courseid !== (int)$course->id))) {
    throw new moodle_exception('error:nopractice', 'local_aivideo', $listurl);
}

$title = get_string($id ? 'practice:edit' : 'practice:new', 'local_aivideo');
$PAGE->set_url(new moodle_url('/local/aivideo/practice_edit.php', ['courseid' => $course->id] + ($id ? ['id' => $id] : [])));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add(get_string('practice:title', 'local_aivideo'), $listurl);
$PAGE->navbar->add($title);

$form = new practice_form($PAGE->url);
if ($form->is_cancelled()) {
    redirect($listurl);
}
$data = $form->get_data();
if ($data) {
    practices::save((int)$course->id, $data, (int)$USER->id, $id);
    redirect($listurl, get_string('practice:saved', 'local_aivideo'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$form->set_data($practice ?? ['courseid' => $course->id, 'language' => substr($course->lang ?: current_language(), 0, 2)]);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
