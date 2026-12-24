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
 * Settings of an exam on paper.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\form\settings_form;
use local_paperexams\local\exam;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
if (!$exam->may_manage((int)$USER->id)) {
    throw new required_capability_exception($exam->context, exam::MANAGE, 'nopermissions', '');
}
$PAGE->set_url(view::url($exam, 'prepare'));
$PAGE->set_title(get_string('settings', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$problem = $exam->problem();
$form = new settings_form($PAGE->url);
if ($exam->record) {
    $form->set_data(['length' => $exam->record->length, 'reviewuntil' => $exam->record->reviewuntil,
        'suggest' => $exam->record->suggest, 'questions' => $exam->record->questions]);
}
if ($form->is_cancelled()) {
    redirect($exam->record ? view::url($exam, 'index') : $exam->cm->url);
}
if ($problem === '' && ($data = $form->get_data())) {
    // Without the permission of the site, the choice of an exam stays as it is and has no effect.
    $exam->save(
        (int)$data->length,
        (int)$data->reviewuntil,
        suggestions::is_allowed() ? (int)$data->suggest : null,
        $data->questions ?? (string)($exam->record->questions ?? '')
    );
    redirect(view::url($exam, 'index'), get_string('changessaved'));
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('settings', exam::COMPONENT));
if ($problem !== '') {
    echo $OUTPUT->notification($problem, 'info');
} else {
    echo $OUTPUT->box(get_string('settings:about', exam::COMPONENT));
    $form->display();
}
echo $OUTPUT->footer();
