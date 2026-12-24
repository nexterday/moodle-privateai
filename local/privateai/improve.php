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
 * Find weak answers of the assistant in a course, try a change, and compare.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\local\context_settings;
use local_privateai\local\improve;

$courseid = required_param('courseid', PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('error:badcontext', 'local_privateai');
}
require_capability(improve::CAPABILITY, $context);
$c = 'local_privateai';
if (!\local_privateai\config::is_enabled() || !context_settings::is_available($context)) {
    throw new moodle_exception('error:notavailablehere', $c, new moodle_url('/course/view.php', ['id' => $courseid]));
}
$PAGE->set_url(new moodle_url('/local/privateai/improve.php', ['courseid' => $courseid]));
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('improve:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->requires->js_call_amd('local_privateai/improve', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_privateai/improve', improve::export($context, (int)$USER->id));
echo $OUTPUT->footer();
