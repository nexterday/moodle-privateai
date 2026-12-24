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
 * The recipes of a course and the drafts they prepared.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_workflows\local\page;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;

$courseid = required_param('courseid', PARAM_INT);
$pause = optional_param('pause', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability(recipe::CAPABILITY, $context);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('invalidcourseid');
}
$c = recipe::COMPONENT;
$PAGE->set_url(page::url($courseid));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('recipes', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($pause !== '') {
    require_sesskey();
    $rule = rules::get($courseid, $pause);
    if ($rule && $rule->active) {
        rules::pause($rule, (int)$USER->id);
    }
    redirect(page::url($courseid), get_string('switchedoff', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_privateai_workflows/recipes', page::export($context, (int)$USER->id));
echo $OUTPUT->footer();
