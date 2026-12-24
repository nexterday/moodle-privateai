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
 * Examples of a course for training a model.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use core\output\notification;
use tool_privateai_tune\form\pair_form;
use tool_privateai_tune\local\page;
use tool_privateai_tune\local\pairs;

$course = get_course(required_param('courseid', PARAM_INT));
$edit = optional_param('edit', -1, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$c = pairs::COMPONENT;
require_login($course);
$context = context_course::instance($course->id);
require_capability(pairs::CAPABILITY, $context);
if (!pairs::is_offered($context)) {
    throw new moodle_exception('error:featureoff', 'local_privateai');
}
$url = pairs::url((int)$course->id);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('pairs', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($action !== '') {
    require_sesskey();
    $id = required_param('id', PARAM_INT);
    if ($action === 'take') {
        pairs::take($context, $id);
        redirect($url, get_string('released', $c), null, notification::NOTIFY_SUCCESS);
    }
    if ($action === 'delete') {
        pairs::delete($context, $id);
        redirect($url, get_string('takenback', $c), null, notification::NOTIFY_SUCCESS);
    }
}

$form = null;
if ($edit >= 0) {
    $form = new pair_form($url->out(false), ['context' => $context]);
    $pair = $edit ? pairs::get($context, $edit) : null;
    $form->set_data(['edit' => $edit, 'question' => $pair->question ?? '', 'answer' => $pair->answer ?? '']);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        pairs::save($context, $data->question, $data->answer, $edit);
        redirect($url, get_string('released', $c), null, notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pairs', $c));
echo $OUTPUT->notification(get_string('warning:pairs', $c), notification::NOTIFY_WARNING, false);
if ($form) {
    $form->display();
} else {
    echo $OUTPUT->render_from_template('tool_privateai_tune/pairs', page::pairs($context));
}
echo $OUTPUT->footer();
