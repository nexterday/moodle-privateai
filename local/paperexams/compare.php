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
 * Compares suggested points with those teachers gave without seeing them.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\local\comparison;
use local_paperexams\local\exam;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
require_capability('mod/assign:grade', $exam->context);
if (!$exam->record || !$exam->may_mark((int)$USER->id) || !suggestions::is_on($exam)) {
    throw new moodle_exception('suggest:off', exam::COMPONENT);
}
$PAGE->set_url(view::url($exam, 'compare'));
$PAGE->set_title(get_string('compare', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/compare', comparison::export($exam, (int)$USER->id));
echo $OUTPUT->footer();
