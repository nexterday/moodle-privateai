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
 * What a class found difficult in a quiz, and ideas for the next lesson.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\lesson;
use block_privateai\local\page;

$cmid = optional_param('cmid', 0, PARAM_INT);
$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'lesson.php', 'lesson', [gate::TEACH], $cmid ? ['cmid' => $cmid] : []);
$userid = (int)$USER->id;

$quizzes = lesson::quizzes($course, $userid);
$cmid = isset($quizzes[$cmid]) ? $cmid : lesson::latest($quizzes);
$cm = $quizzes[$cmid] ?? null;
$found = $cm ? lesson::read($cm, $userid) : ['learners' => 0, 'questions' => []];
$options = [];
foreach ($quizzes as $id => $quiz) {
    $options[] = ['id' => $id, 'name' => $quiz->get_formatted_name(['escape' => false]), 'selected' => $id === $cmid];
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_privateai/lesson', [
    'actionurl' => (new moodle_url('/blocks/privateai/lesson.php'))->out(false),
    'courseid' => (int)$course->id,
    'hasquizzes' => (bool)$options,
    'quizzes' => $options,
    'cmid' => $cmid,
    'learners' => $found['learners'],
    'toofew' => $cm && $found['learners'] < lesson::LEAST,
    'least' => lesson::LEAST,
    'nothing' => $cm && $found['learners'] >= lesson::LEAST && !$found['questions'],
    'hasquestions' => (bool)$found['questions'],
    'questions' => page::difficult($found['questions']),
    'reporturl' => $cm ? (new moodle_url('/mod/quiz/report.php', ['id' => $cmid, 'mode' => 'statistics']))->out(false) : '',
    'args' => json_encode(['courseid' => (int)$course->id, 'cmid' => $cmid]),
] + gate::export($context, $userid, helper::BRIEF));
$PAGE->requires->js_call_amd('block_privateai/assist', 'init');
echo $OUTPUT->footer();
