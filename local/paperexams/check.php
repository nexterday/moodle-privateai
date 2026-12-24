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
 * A teacher compares the text a model read with the scan, and has points suggested for it.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\check_form;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\reader;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
require_capability('mod/assign:grade', $exam->context);
$number = required_param('booklet', PARAM_INT);
$userid = (int)$USER->id;
$c = exam::COMPONENT;
$booklets = array_filter(booklets::all($exam, $userid), static fn(stdClass $row): bool => (bool)$row->userid);
if (!$exam->record || !isset($booklets[$number])) {
    throw new moodle_exception('mark:notyours', $c);
}
$PAGE->set_url(view::url($exam, 'check', ['booklet' => $number]));
$PAGE->set_title(get_string('check:title', $c, $number) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$markurl = view::url($exam, 'mark', ['booklet' => $number]);
$obstacle = suggestions::is_on($exam) ? suggestions::obstacle($exam) : get_string('suggest:off', $c);
$obstacle = $obstacle ?: marking::obstacle($exam, $userid, (int)$booklets[$number]->userid);
if ($obstacle === '' && suggestions::is_mixed($exam, $number)) {
    $obstacle = get_string('pages:double', $c);
}
$form = null;
if ($obstacle === '') {
    $form = new check_form($PAGE->url, ['outside' => reader::sends_outside(),
        'text' => suggestions::get($exam, $number)?->answer ?? suggestions::text($exam, $number)]);
    if ($data = $form->get_data()) {
        suggestions::start($exam, $number, $userid, $data->answer);
        $next = empty($data->startnext) ? 0 : view::next_to_check($exam, array_keys($booklets), $number);
        redirect($next ? view::url($exam, 'check', ['booklet' => $next]) : $markurl, get_string('check:queued', $c, $number));
    }
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/check', view::booklet($exam, $number, true) + [
    'markurl' => $markurl->out(false),
    'obstacle' => $obstacle,
    'warning' => $obstacle === '' ? suggestions::warning($exam) : '',
    'outside' => $obstacle === '' && reader::sends_outside(),
    'form' => $form?->render(),
]);
echo $OUTPUT->footer();
