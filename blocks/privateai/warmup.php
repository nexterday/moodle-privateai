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
 * Questions a learner got wrong before, some every day.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\page;
use block_privateai\local\warmup;

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[, $url] = page::open($course, 'warmup.php', 'warmup', [gate::PRACTISE]);
$userid = (int)$USER->id;

if (data_submitted()) {
    require_sesskey();
    $knew = required_param('knew', PARAM_BOOL);
    warmup::rate($course, $userid, required_param('quizid', PARAM_INT), required_param('questionid', PARAM_INT), (bool)$knew);
    redirect($url);
}

$found = warmup::read($course, $userid);
$item = $found['items'][0] ?? null;
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_privateai/warmup', [
    'actionurl' => $url->out(false),
    'courseurl' => course_get_url($course)->out(false),
    'sesskey' => sesskey(),
    'isbusy' => $found['isbusy'],
    'item' => $item,
    'isempty' => !$item && !$found['isbusy'],
    'isdone' => $found['done'] > 0,
    'left' => count($found['items']),
]);
echo $OUTPUT->footer();
