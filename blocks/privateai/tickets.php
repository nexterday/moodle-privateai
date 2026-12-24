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
 * Exit tickets of a course.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\page;
use block_privateai\local\tickets;

$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'tickets.php', 'tickets', [gate::TEACH]);
$userid = (int)$USER->id;

$format = get_string('strftimedatetimeshort', 'langconfig');
$groups = tickets::choices($course, $userid);
$list = array_values(array_map(static fn(stdClass $ticket): array => [
    'url' => (new moodle_url('/blocks/privateai/ticket.php', ['courseid' => $course->id, 'id' => $ticket->id]))->out(false),
    'title' => format_string($ticket->title, true, ['context' => $context, 'escape' => false]),
    'group' => $ticket->groupid ? $groups[$ticket->groupid] ?? '' : '',
    'time' => userdate($ticket->timecreated, $format),
    'isopen' => $ticket->isopen,
], tickets::of_teacher($course, $userid)));

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_privateai/tickets', [
    'newurl' => (new moodle_url('/blocks/privateai/ticket_edit.php', ['courseid' => $course->id]))->out(false),
    'canopen' => (bool)$groups,
    'tickets' => $list,
    'hastickets' => (bool)$list,
]);
echo $OUTPUT->footer();
