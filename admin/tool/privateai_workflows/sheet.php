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
 * A study sheet, for the learner it was written for.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\recipe;

$id = required_param('id', PARAM_INT);

[$item, $rule] = items::get($id);
$course = get_course((int)$rule->courseid);
require_login($course);
$context = context_course::instance($course->id);
$c = recipe::COMPONENT;
$url = new moodle_url('/admin/tool/privateai_workflows/sheet.php', ['id' => $id]);
$PAGE->set_url($url);
$mine = (int)$item->userid === (int)$USER->id;
if ($rule->recipe !== 'sheet' || $item->status !== items::DONE) {
    throw new moodle_exception('error:nosheet', $c, course_get_url($course));
}
if (!$mine) {
    // Teachers who may use recipes and see this learner.
    require_capability(recipe::CAPABILITY, $context);
    if (!recipe::get('sheet')->trigger->may_see($item, (int)$USER->id)) {
        throw new moodle_exception('error:nosheet', $c, course_get_url($course));
    }
}
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('sheet', $c));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('sheet:title', $c, s($item->label)));
echo html_writer::div(get_string('sheet:intro', $c), 'text-body-secondary mb-3');
echo format_text($item->content['html'] ?? '', FORMAT_HTML, ['context' => $context]);
echo $OUTPUT->footer();
