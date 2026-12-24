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
 * A teacher looks again at a part of an exam, and then answers the learner.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\answer_form;
use local_paperexams\form\look_form;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\reviews;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
require_capability('mod/assign:grade', $exam->context);
$userid = (int)$USER->id;
$review = reviews::all($exam, $userid)[required_param('review', PARAM_INT)] ?? null;
if (!$exam->record || !$review) {
    throw new moodle_exception('mark:notyours', exam::COMPONENT);
}
$PAGE->set_url(view::url($exam, 'review', ['review' => $review->id]));
$PAGE->set_title(get_string('review', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$c = exam::COMPONENT;
$state = (int)$review->state;
$form = match ($state) {
    reviews::OPEN => new look_form($PAGE->url),
    reviews::LOOKED => new answer_form($PAGE->url),
    default => null,
};
if ($data = $form?->get_data()) {
    if ($state === reviews::OPEN) {
        reviews::look($exam, $review, $userid, (float)$data->points, (float)$data->maxpoints);
        redirect($PAGE->url, get_string('review:saved', $c));
    }
    reviews::finish($exam, $review, $userid, $data->answer);
    redirect(view::url($exam, 'index'), get_string('review:finished', $c));
}
$number = booklets::number_of($exam, (int)$review->userid);
$grade = $state === reviews::OPEN ? null : marking::current($exam, (int)$review->userid);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/review', view::booklet($exam, $number, $state !== reviews::OPEN) + [
    'part' => $review->part, 'reason' => $review->reason, 'open' => $state === reviews::OPEN,
    'looked' => $state === reviews::LOOKED,
    'same' => $state === reviews::OPEN && reviews::is_same_person($exam, $review, $userid),
    'second' => $state === reviews::OPEN ? '' : get_string('review:result', $c, [
        'points' => view::points((float)$review->points), 'max' => view::points((float)$review->maxpoints)]),
    'first' => $grade ? $exam->assign->display_grade($grade->grade, false) : '',
    'markurl' => view::url($exam, 'mark', ['booklet' => $number])->out(false), 'answer' => $review->answer,
    'backurl' => view::url($exam, 'index')->out(false), 'form' => $form?->render(),
]);
echo $OUTPUT->footer();
