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
 * Answers in the feedback activities of a course, to find their themes.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\opinions;
use block_privateai\local\page;

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'opinions.php', 'opinions', [gate::TEACH]);
$userid = (int)$USER->id;

$list = array_map(static fn(array $question): array => [
    'args' => json_encode(['courseid' => (int)$course->id, 'itemid' => $question['id']]),
] + $question, opinions::find($course, $userid));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_privateai/opinions', [
    'questions' => $list,
    'hasquestions' => (bool)$list,
    'least' => opinions::LEAST,
] + gate::export($context, $userid, helper::THEMES));
$PAGE->requires->js_call_amd('block_privateai/assist', 'init');
echo $OUTPUT->footer();
