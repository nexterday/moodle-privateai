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
 * Long discussions of a course, to have them summarised.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\discussions;
use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\page;

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'discussions.php', 'discussions', [gate::TEACH]);
$userid = (int)$USER->id;

$format = get_string('strftimedatetimeshort', 'langconfig');
$list = array_map(static fn(array $discussion): array => [
    'args' => json_encode(['courseid' => (int)$course->id, 'discussionid' => $discussion['id']]),
    'time' => userdate($discussion['time'], $format),
] + $discussion, discussions::find($course, $userid));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_privateai/discussions', [
    'discussions' => $list,
    'hasdiscussions' => (bool)$list,
    'least' => discussions::LEAST,
] + gate::export($context, $userid, helper::SUMMARISE));
$PAGE->requires->js_call_amd('block_privateai/assist', 'init');
echo $OUTPUT->footer();
