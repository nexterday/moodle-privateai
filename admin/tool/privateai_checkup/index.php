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
 * The check-up of a course.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\page;

$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability(checkup::CAPABILITY, $context);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('invalidcourseid');
}
$c = checkup::COMPONENT;
$url = new moodle_url('/admin/tool/privateai_checkup/index.php', ['courseid' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('checkup', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($action !== '') {
    require_sesskey();
    if ($action === 'start') {
        if (checkup::is_running(checkup::get_run($courseid))) {
            redirect($url, get_string('error:running', $c), null, \core\output\notification::NOTIFY_INFO);
        }
        checkup::start($course, (int)$USER->id, optional_param('hints', false, PARAM_BOOL));
        redirect($url);
    }
    if ($action === 'dismiss' || $action === 'restore') {
        checkup::dismiss($context, required_param('id', PARAM_INT), (int)$USER->id, $action === 'dismiss');
        $message = get_string($action === 'dismiss' ? 'dismissed' : 'restored', $c);
        redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_privateai_checkup/checkup', page::export($context, $course, (int)$USER->id));
echo $OUTPUT->footer();
