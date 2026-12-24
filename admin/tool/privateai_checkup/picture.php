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
 * Describe a picture of the course for people who do not see it.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');

use tool_privateai_checkup\local\checkup;
use tool_privateai_checkup\local\picture;

$courseid = required_param('courseid', PARAM_INT);
$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability(checkup::CAPABILITY, $context);
if ($courseid === (int)SITEID) {
    throw new moodle_exception('invalidcourseid');
}
$c = checkup::COMPONENT;
$userid = (int)$USER->id;
$back = new moodle_url('/admin/tool/privateai_checkup/index.php', ['courseid' => $courseid]);
$url = new moodle_url('/admin/tool/privateai_checkup/picture.php', ['courseid' => $courseid, 'id' => $id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('alt', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

$picture = picture::load($course, $id, $userid);
if (!$picture) {
    redirect($back, get_string('alt:gone', $c), null, \core\output\notification::NOTIFY_INFO);
}
$text = $picture->saved() ?? '';
$issuggested = false;
$error = '';
if ($action !== '') {
    require_sesskey();
    if ($action === 'save') {
        $text = trim(core_text::substr(required_param('text', PARAM_TEXT), 0, picture::LONGEST));
        $isdecoration = optional_param('decoration', false, PARAM_BOOL);
        if ($text === '' && !$isdecoration) {
            $error = get_string('alt:empty', $c);
        } else {
            $picture->describe($isdecoration ? '' : $text);
            redirect($url, get_string('alt:done', $c), null, \core\output\notification::NOTIFY_SUCCESS);
        }
    }
    if ($action === 'undo') {
        $picture->undo();
        redirect($url, get_string('alt:undone', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'suggest') {
        // Other pages of this user need not wait for the model.
        \core\session\manager::write_close();
        core_php_time_limit::raise(300);
        try {
            $text = $picture->suggest($context, $userid);
            $issuggested = true;
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    }
}

$obstacle = checkup::obstacle($context, $userid, picture::TASK);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('tool_privateai_checkup/picture', [
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'backurl' => $back->out(false),
    'file' => $picture->finding->detail['file'],
    'preview' => $picture->preview(),
    'around' => shorten_text($picture->around(), 400),
    'text' => $text,
    'longest' => picture::LONGEST,
    'error' => $error,
    'issuggested' => $issuggested,
    'issaved' => $picture->saved() !== null,
    'isdecoration' => $picture->saved() === '',
    'canread' => $picture->is_readable(),
    'obstacle' => $obstacle['message'],
    'obstacleurl' => $obstacle['url']?->out(false) ?? '',
]);
echo $OUTPUT->footer();
