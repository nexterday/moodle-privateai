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
 * Check the questions of a quiz.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use qbank_privateai\local\checker;
use qbank_privateai\local\gate;
use qbank_privateai\local\jobs;
use qbank_privateai\local\quiz_questions;
use qbank_privateai\output\check;

$cmid = required_param('cmid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$c = 'qbank_privateai';

[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
\core_question\local\bank\helper::require_plugin_enabled('qbank_privateai');
$context = context_module::instance($cm->id);
require_capability('mod/quiz:manage', $context);
require_capability('qbank/privateai:generate', $context);

$url = new moodle_url('/question/bank/privateai/check.php', ['cmid' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('check', $c));
$PAGE->set_heading($course->fullname);
$PAGE->activityheader->disable();

$obstacle = gate::obstacle($context, (int)$USER->id, checker::TASK);
$quiz = quiz_questions::load($context);
$job = jobs::check_of($context);
if ($action === 'start' && confirm_sesskey()) {
    // While one check runs, another person does not start a second one.
    if ($obstacle['message'] === '' && $quiz->questions && (!$job || $job->status !== jobs::QUEUED)) {
        jobs::start(jobs::CHECK, $context, (int)$USER->id);
    }
    redirect($url);
}

$export = check::export($context, $quiz, $job, $obstacle);
if ($export['iswaiting']) {
    $PAGE->set_periodic_refresh_delay(15);
}
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('check', $c));
echo $OUTPUT->render_from_template('qbank_privateai/check', $export);
echo $OUTPUT->footer();
