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
 * Questions learners sent to their teachers, and the answers.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\local\context_settings;
use local_privateai\local\teacher_questions;
use local_privateai\local\teacher_questions_page;

$courseid = required_param('courseid', PARAM_INT);
$ids = array_map('intval', array_filter(explode(',', optional_param('questions', '', PARAM_SEQUENCE))));
$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('error:badcontext', 'local_privateai');
}
$teacher = has_capability(teacher_questions::CAPABILITY, $context);
if (!$teacher) {
    require_capability('local/privateai:use', $context);
}
if (!context_settings::is_available($context, teacher_questions::FEATURE)) {
    throw new moodle_exception('error:featureoff', 'local_privateai');
}
$c = 'local_privateai';
$url = teacher_questions::url($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('asked:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if (!$teacher) {
    echo $OUTPUT->header();
    $data = teacher_questions_page::learner($context, (int)$USER->id);
    echo $OUTPUT->render_from_template('local_privateai/questions_learner', $data);
    echo $OUTPUT->footer();
    die();
}

if ($action === 'close') {
    require_sesskey();
    teacher_questions::close($context, (int)$USER->id, $ids);
    redirect($url, get_string('asked:closed', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($action === 'withdraw') {
    require_sesskey();
    teacher_questions::withdraw($context, (int)$USER->id, $id);
    redirect($url, get_string('asked:withdrawn', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

$form = null;
if ($ids || $id) {
    $form = teacher_questions_page::form($context, (int)$USER->id, $ids, $id);
    if (!$form) {
        // Somebody else answered in the meantime.
        redirect($url, get_string('error:alreadyanswered', $c), null, \core\output\notification::NOTIFY_INFO);
    }
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        $chosen = array_filter($ids, static fn(int $question): bool => !empty($data->{'use' . $question}));
        teacher_questions::answer($context, (int)$USER->id, $data, $chosen, $id);
        redirect($url, get_string('asked:saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
echo $OUTPUT->header();
if ($form) {
    $title = $OUTPUT->heading(get_string($id ? 'asked:change' : 'asked:answerit', $c));
    echo html_writer::div($title . $form->render(), 'local-privateai');
} else {
    $data = teacher_questions_page::teacher($context, (int)$USER->id);
    echo $OUTPUT->render_from_template('local_privateai/questions_teacher', $data);
}
echo $OUTPUT->footer();
