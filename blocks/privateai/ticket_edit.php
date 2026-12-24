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
 * Write the questions of an exit ticket and open it.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\page;
use block_privateai\local\tickets;

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'ticket_edit.php', 'ticket:new', [gate::TEACH]);
$userid = (int)$USER->id;
$listurl = new moodle_url('/blocks/privateai/tickets.php', ['courseid' => $course->id]);
$groups = tickets::choices($course, $userid);
if (!$groups) {
    throw new moodle_exception('ticket:nogroup', gate::COMPONENT, $listurl);
}

$activities = [];
foreach (get_fast_modinfo($course)->get_cms() as $cm) {
    // Quizzes hold their questions back, and forums hold what learners wrote.
    if ($cm->uservisible && !$cm->deletioninprogress && !in_array($cm->modname, ['forum', 'qbank', 'quiz', 'subsection'], true)) {
        $activities[(int)$cm->id] = $cm->get_formatted_name(['escape' => false]);
    }
}
$form = new \block_privateai\form\ticket_form($url, [
    'courseid' => (int)$course->id,
    'groups' => $groups,
    'activities' => $activities,
    'obstacle' => gate::export($context, $userid, helper::WRITE),
]);
if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_data()) {
    $id = tickets::open($course, $userid, $data->title, $form->get_questions($data), (int)$data->seconds, (int)$data->groupid);
    redirect(new moodle_url('/blocks/privateai/ticket.php', ['courseid' => $course->id, 'id' => $id]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('ticket:new', gate::COMPONENT));
$form->display();
$PAGE->requires->js_call_amd('block_privateai/assist', 'init');
echo $OUTPUT->footer();
