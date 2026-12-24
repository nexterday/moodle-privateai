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
 * Language strings of the report that marks the same answers together.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apart'] = 'Answers to read one by one ({$a})';
$string['apart:files'] = 'has files';
$string['apart:formatted'] = 'has pictures, formulas or special formatting';
$string['apart:long'] = 'is longer than 300 characters';
$string['apart_more'] = 'Only the first 100 are listed. Use the manual grading of the quiz for the others.';
$string['apart_open'] = 'Mark answer {$a}';
$string['auto'] = 'Marked by Moodle';
$string['back'] = 'All questions';
$string['changemarked'] = 'Also change the {$a} already marked by hand';
$string['comment'] = 'Comment for the learners (optional)';
$string['count'] = '{$a} answers';
$string['count_one'] = '1 answer';
$string['done'] = 'Marked by hand';
$string['empty'] = 'Attempts without an answer: {$a}. Moodle gives them 0 points.';
$string['error:changed'] = 'These answers changed in the meantime, for example because somebody else marked them. Nothing was saved. Please look again.';
$string['error:mark'] = 'Please enter points from {$a->min} to {$a->max}. Nothing was saved.';
$string['error:nothing'] = 'Please choose at least one way of writing the answer. Nothing was saved.';
$string['intro'] = 'Answers count as the same when they differ only in capitals, in the number of spaces, or in a mark at the end such as a full stop. Everything else keeps them apart, also a minus or a decimal point. No AI is used, and no points are suggested.';
$string['mark'] = 'Points for all chosen answers (up to {$a})';
$string['match'] = 'Capitals count in this question, so answers with other capitals are kept apart.';
$string['noanswers'] = 'No short answers yet. This page shows the questions of the types short answer and essay as soon as somebody has finished the quiz.';
$string['nogroups'] = 'Nothing left to mark here.';
$string['notes'] = 'Notes for people who mark';
$string['number'] = 'No.';
$string['open'] = 'Not marked';
$string['pluginname'] = 'Same answers together';
$string['privacy:metadata'] = 'The report stores no personal data. Points and comments belong to the quiz.';
$string['privateai'] = 'Same answers together';
$string['privateaireport'] = 'Same answers together';
$string['question'] = 'Question';
$string['questions'] = 'Questions with written answers';
$string['right'] = 'Right answers in the question';
$string['save'] = 'Save points for this answer';
$string['saved'] = '{$a->count} answers got {$a->mark} points.';
$string['show'] = 'Show the answers';
$string['showall'] = 'Show all answers';
$string['showopen'] = 'Show only answers that need marking';
$string['spellings'] = 'Written in these ways. Take out what is not the same.';
$string['spellings_warning'] = 'Capitals can change the meaning: CO is not Co. Read each line.';
$string['state:auto'] = '{$a->count} with {$a->mark} points from Moodle';
$string['state:manual'] = '{$a->count} with {$a->mark} points by hand';
$string['state:open'] = '{$a->count} not marked yet';
$string['times'] = '{$a}×';
$string['type'] = 'Type';
