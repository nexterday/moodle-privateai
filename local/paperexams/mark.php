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
 * Pages of a booklet next to the points.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\mark_form;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\reviews;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
require_capability('mod/assign:grade', $exam->context);
$number = required_param('booklet', PARAM_INT);
$userid = (int)$USER->id;
$booklets = array_filter(booklets::all($exam, $userid), static fn(stdClass $row): bool => (bool)$row->userid);
if (!$exam->record || !isset($booklets[$number])) {
    throw new moodle_exception('mark:notyours', exam::COMPONENT);
}
$learner = (int)$booklets[$number]->userid;
$PAGE->set_url(view::url($exam, 'mark', ['booklet' => $number]));
$PAGE->set_title(get_string('mark:title', exam::COMPONENT, $number) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$c = exam::COMPONENT;
$obstacle = marking::obstacle($exam, $userid, $learner);
$form = null;
$max = (int)$exam->assign->get_instance()->grade;
$numbers = array_keys($booklets);
$at = array_search($number, $numbers, true);
$next = $numbers[$at + 1] ?? 0;
if ($obstacle === '') {
    $grade = $exam->assign->get_user_grade($learner, true);
    $instance = marking::form_of($exam, $userid, $grade);
    $form = new mark_form($PAGE->url, ['instance' => $instance, 'max' => $max,
        'grade' => marking::current($exam, $learner)?->grade]);
    if ($data = $form->get_data()) {
        marking::save($exam, $userid, $learner, $data, $instance);
        $url = empty($data->savenext) ? $PAGE->url
            : ($next ? view::url($exam, 'mark', ['booklet' => $next]) : view::url($exam, 'index'));
        redirect($url, get_string('mark:saved', $c, $number));
    }
}
$asked = $DB->record_exists(reviews::TABLE, ['cmid' => $exam->cm->id, 'userid' => $learner, 'state' => reviews::OPEN]);
$users = $exam->shows_names($userid) ? $exam->learners($userid) : [];
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/mark', view::booklet($exam, $number, true) + [
    'name' => isset($users[$learner]) ? fullname($users[$learner]) : '',
    'backurl' => view::url($exam, 'index')->out(false),
    'previousurl' => $at ? view::url($exam, 'mark', ['booklet' => $numbers[$at - 1]])->out(false) : null,
    'nexturl' => $next ? view::url($exam, 'mark', ['booklet' => $next])->out(false) : null,
    'obstacle' => $obstacle,
    'atonce' => $obstacle === '' && !$exam->assign->get_instance()->markingworkflow && !$exam->assign->is_blind_marking(),
    'asked' => $asked,
    'suggestions' => $obstacle === '' ? suggestions::export($exam, $number) : null,
    'form' => $form?->render(),
]);
echo $OUTPUT->footer();
