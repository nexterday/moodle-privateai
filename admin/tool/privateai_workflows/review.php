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
 * Read a draft, change it, and post, send or throw it away.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_workflows\form\draft_form;
use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\page;
use tool_privateai_workflows\local\recipe;

require_once($CFG->libdir . '/formslib.php');

$id = required_param('id', PARAM_INT);

[$item, $rule] = items::get($id);
$course = get_course((int)$rule->courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability(recipe::CAPABILITY, $context);
$recipe = recipe::get($rule->recipe);
$c = recipe::COMPONENT;
$back = page::url((int)$course->id);
if (!$recipe->trigger->may_see($item, (int)$USER->id)) {
    throw new moodle_exception('nopermissions', 'error', $back, get_string('recipes', $c));
}
if (!in_array($item->status, [items::READY, items::FAILED], true)) {
    redirect($back, get_string('error:done', $c), null, \core\output\notification::NOTIFY_INFO);
}
$url = new moodle_url('/admin/tool/privateai_workflows/review.php', ['id' => $id]);
$title = get_string('review:' . $rule->recipe, $c);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add(get_string('recipes', $c), $back);
$PAGE->navbar->add($title);

$form = new draft_form($url, ['recipe' => $rule->recipe, 'draft' => (string)($item->content['html'] ?? '')]);
if ($form->is_cancelled()) {
    redirect($back);
}
$hold = $recipe->action->hold($item);
$data = $form->is_submitted() && $form->no_submit_button_pressed() ? null : $form->get_data();
if (!$data || ($hold !== '' && empty($data->dismissbutton))) {
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('tool_privateai_workflows/review', page::draft($item, $rule) + [
        'title' => $title, 'failed' => $item->status === items::FAILED, 'hold' => $hold, 'form' => $form->render()]);
    echo $OUTPUT->footer();
    exit;
}
if (!empty($data->dismissbutton)) {
    items::dismiss($item, $rule, (int)$USER->id);
    redirect($back, get_string('dismissed', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}
$html = $data->draft['text'];
if (!empty($data->note)) {
    $html .= html_writer::tag('p', html_writer::tag('em', get_string('note:text', $c)));
}
items::release($item, $rule, $html, (int)$USER->id);
redirect($back, get_string('released:' . $rule->recipe, $c), null, \core\output\notification::NOTIFY_SUCCESS);
