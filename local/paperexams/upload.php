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
 * Upload of scans.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\upload_form;
use local_paperexams\local\exam;
use local_paperexams\local\pages;
use local_paperexams\local\reader;
use local_paperexams\local\stack;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
if (!$exam->may_manage((int)$USER->id)) {
    throw new required_capability_exception($exam->context, exam::MANAGE, 'nopermissions', '');
}
if (!$exam->record || $exam->problem() !== '') {
    redirect(view::url($exam, 'index'));
}
$PAGE->set_url(view::url($exam, 'upload'));
$PAGE->set_title(get_string('upload', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$obstacle = reader::obstacle($exam);
$outside = reader::sends_outside();
$pdf = \local_privateai\api::can_render_pdf();
$form = new upload_form($PAGE->url, ['reading' => $obstacle['message'] === '', 'outside' => $outside,
    'types' => $pdf ? pages::TYPES : array_values(array_diff(pages::TYPES, ['.pdf']))]);
if ($form->is_cancelled()) {
    redirect(view::url($exam, 'index'));
}
if ($data = $form->get_data()) {
    $count = stack::add($exam, (int)$data->scans, (int)$USER->id, !empty($data->reading));
    redirect(view::url($exam, 'index'), get_string('upload:done', exam::COMPONENT, $count));
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/upload', ['obstacle' => $obstacle['message'],
    'url' => $obstacle['url'] ? (string)$obstacle['url'] : null, 'outside' => $outside && $obstacle['message'] === '',
    'nopdf' => !$pdf,
    'form' => $form->render()]);
echo $OUTPUT->footer();
