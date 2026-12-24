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
 * Speaking practice of a course.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_aivideo\local\dialogues;
use local_aivideo\local\partner;
use local_aivideo\local\practices;
use local_aivideo\output\notices;
use local_aivideo\output\practices_page;
use core\output\notification;

require(__DIR__ . '/../../config.php');

$course = get_course(required_param('courseid', PARAM_INT));
$context = context_course::instance($course->id);
require_login($course);
$canmanage = practices::can_manage($context, (int)$USER->id);
if (!$canmanage && !practices::can_practise($context, (int)$USER->id)) {
    throw new required_capability_exception($context, 'local/aivideo:voicelab', 'nopermissions', '');
}

$url = new moodle_url('/local/aivideo/practice.php', ['courseid' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('practice:title', 'local_aivideo'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$obstacle = practices::obstacle($context);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'deletedialogue') {
    require_sesskey();
    $dialogue = dialogues::get(required_param('id', PARAM_INT));
    $practice = $dialogue ? practices::get($dialogue->practiceid) : null;
    if (!$practice || $practice->courseid !== (int)$course->id || $dialogue->userid !== (int)$USER->id) {
        throw new moodle_exception('error:nodialogue', 'local_aivideo', $url);
    }
    dialogues::delete($practice, $dialogue);
    redirect($url, get_string('dialogue:deleted', 'local_aivideo'), null, notification::NOTIFY_SUCCESS);
}
if ($action !== '') {
    $practice = practices::get(required_param('id', PARAM_INT));
    if (!$practice || $practice->courseid !== (int)$course->id || (!$practice->visible && !$canmanage)) {
        throw new moodle_exception('error:nopractice', 'local_aivideo', $url);
    }
    if ($action === 'start' && $obstacle === '') {
        require_sesskey();
        require_capability('local/aivideo:voicelab', $context);
        redirect(new moodle_url('/local/aivideo/dialogue.php', ['id' => dialogues::start($practice, (int)$USER->id)]));
    }
    if ($action === 'delete') {
        require_capability('local/aivideo:generate', $context);
        if (optional_param('confirm', 0, PARAM_BOOL)) {
            require_sesskey();
            practices::delete($practice);
            redirect($url, get_string('practice:deleted', 'local_aivideo'), null, notification::NOTIFY_SUCCESS);
        }
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('practice:delete_confirm', 'local_aivideo', format_string($practice->title, true, ['context' => $context])),
            new single_button(
                new moodle_url($url, ['action' => 'delete', 'id' => $practice->id, 'confirm' => 1]),
                get_string('delete')
            ),
            $url
        );
        echo $OUTPUT->footer();
        die;
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('practice:title', 'local_aivideo'));
echo notices::explain($obstacle, partner::TASK);
$widget = new practices_page($context, (int)$USER->id, $obstacle === '');
echo $OUTPUT->render_from_template('local_aivideo/practices', $widget->export_for_template($OUTPUT));
echo $OUTPUT->footer();
