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
 * Learners see their own exam and ask for a second look.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\ask_form;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\reviews;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
require_capability(exam::ASK, $exam->context);
$userid = (int)$USER->id;
$PAGE->set_url(view::url($exam, 'reviews'));
$PAGE->set_title(get_string('reviews:mine', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$c = exam::COMPONENT;
$visible = $exam->record && reviews::is_visible($exam, $userid);
$obstacle = $exam->record ? reviews::obstacle($exam, $userid) : get_string('reviews:notyet', $c);
$form = $obstacle === '' ? new ask_form($PAGE->url) : null;
if ($data = $form?->get_data()) {
    reviews::ask($exam, $userid, $data->part, $data->reason);
    redirect($PAGE->url, get_string('reviews:sent', $c));
}
echo $OUTPUT->header();
$requests = $visible ? view::requests($exam, $userid) : [];
$part = suggestions::part($exam, booklets::number_of($exam, $userid));
echo $OUTPUT->render_from_template('local_paperexams/reviews', [
    'visible' => $visible, 'obstacle' => $obstacle, 'form' => $form?->render(), 'requests' => $requests,
    'hasrequests' => (bool)$requests, 'grade' => $visible ? marking::released($exam, $userid) : '',
    'suggested' => $visible && $part === suggestions::SHOWN, 'compared' => $visible && $part === suggestions::COMPARED,
    'until' => $obstacle === '' ? userdate((int)$exam->record->reviewuntil) : '',
] + ($visible ? view::booklet($exam, booklets::number_of($exam, $userid), false, true) : []));
echo $OUTPUT->footer();
