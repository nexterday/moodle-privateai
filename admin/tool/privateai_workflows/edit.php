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
 * Fill in the blanks of a recipe, look at the preview and switch it on.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_workflows\form\recipe_form;
use tool_privateai_workflows\local\page;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;

require_once($CFG->libdir . '/formslib.php');

$courseid = required_param('courseid', PARAM_INT);
$key = required_param('recipe', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability(recipe::CAPABILITY, $context);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('invalidcourseid');
}
$c = recipe::COMPONENT;
$recipe = recipe::get($key);
if (!recipe::is_allowed($key)) {
    throw new moodle_exception('notallowed', $c, page::url($courseid));
}
$url = new moodle_url('/admin/tool/privateai_workflows/edit.php', ['courseid' => $courseid, 'recipe' => $key]);
$title = get_string('recipe:' . $key, $c);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add(get_string('recipes', $c), page::url($courseid));
$PAGE->navbar->add($title);

$settings = rules::get($courseid, $key)->settings ?? $recipe->fill([]);
$form = new recipe_form($url, ['recipe' => $recipe, 'courseid' => $courseid]);
$form->set_data($settings);
if ($form->is_cancelled()) {
    redirect(page::url($courseid));
}
if ($data = $form->get_data()) {
    $settings = $recipe->fill((array)$data);
    if (empty($data->previewbutton)) {
        rules::switch_on($courseid, $recipe, $settings, (int)$USER->id);
        redirect(page::url($courseid), get_string('switchedon', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_privateai_workflows/recipe', [
    'title' => $title,
    'about' => get_string('about:' . $key, $c),
    'warning' => $key === 'copy' ? '' : get_string('warning:' . $key, $c),
    'form' => $form->is_submitted() && !$form->is_validated() ? $form->render() : '',
    'preview' => $form->is_submitted() && !$form->is_validated() ? null
        : page::preview($recipe, $courseid, $settings, (int)$USER->id) + ['form' => $form->render()],
]);
echo $OUTPUT->footer();
