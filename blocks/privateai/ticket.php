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
 * An exit ticket: the questions for learners, and the results for teachers.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use block_privateai\local\gate;
use block_privateai\local\helper;
use block_privateai\local\page;
use block_privateai\local\tickets;

$id = required_param('id', PARAM_INT);
$course = get_course(required_param('courseid', PARAM_INT));
require_login($course);
[$context, $url] = page::open($course, 'ticket.php', 'ticket', [gate::TEACH, gate::PRACTISE], ['id' => $id]);
$userid = (int)$USER->id;
$ticket = tickets::get($id, (int)$course->id);
$teaches = has_capability(gate::TEACH, $context) && tickets::may_teach($ticket, $course, $userid);
$changes = $teaches && tickets::may_change($ticket, $course, $userid);
$practises = !$teaches && has_capability(gate::PRACTISE, $context, null, false) && tickets::is_for($ticket, $userid);
if (!$teaches && !$practises) {
    throw new moodle_exception('nopermissiontoshow');
}
$listurl = new moodle_url('/blocks/privateai/tickets.php', ['courseid' => $course->id]);
$action = optional_param('action', '', PARAM_ALPHA);

if ($action !== '' && data_submitted()) {
    require_sesskey();
    if ($changes && $action === 'close') {
        tickets::close($ticket);
        redirect($url);
    }
    if ($changes && $action === 'delete') {
        tickets::delete($ticket);
        redirect($listurl, get_string('ticket:deleted', gate::COMPONENT), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($practises && $action === 'answer') {
        $counts = tickets::answer($ticket, $userid, optional_param_array('choice', [], PARAM_INT));
        redirect(
            $url,
            get_string($counts ? 'ticket:thanks' : 'ticket:late', gate::COMPONENT),
            null,
            $counts ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
        );
    }
}

$data = [
    'title' => format_string($ticket->title, true, ['context' => $context, 'escape' => false]),
    'actionurl' => $url->out(false),
    'courseurl' => course_get_url($course)->out(false),
    'sesskey' => sesskey(),
    'isopen' => $ticket->isopen,
    'closes' => userdate($ticket->timeclose, get_string('strftimedatetimeshort', 'langconfig')),
];
echo $OUTPUT->header();
if ($teaches) {
    $results = tickets::results($ticket, $course, $userid);
    $data['changes'] = $changes;
    $data['listurl'] = $listurl->out(false);
    $data['answers'] = $results['answers'];
    $data['toofew'] = !$results['counts'];
    $data['least'] = tickets::LEAST;
    foreach ($ticket->questions as $i => $question) {
        $options = [];
        foreach ($question['options'] as $j => $option) {
            $count = $results['counts'][$i][$j] ?? 0;
            $options[] = ['text' => $option, 'isright' => $j === $question['right'], 'count' => $count,
                'percent' => page::percent($count, $results['answers'])];
        }
        $data['questions'][] = ['number' => $i + 1, 'text' => $question['text'], 'options' => $options,
            'hascounts' => (bool)$results['counts']];
    }
    $data['hasdifficult'] = (bool)tickets::difficult($ticket, $results);
    $data['args'] = json_encode(['courseid' => (int)$course->id, 'ticketid' => $id]);
    echo $OUTPUT->render_from_template('block_privateai/results', $data + gate::export($context, $userid, helper::BRIEF));
    $PAGE->requires->js_call_amd('block_privateai/assist', 'init');
} else {
    $choices = tickets::answer_of($id, $userid);
    $data['cananswer'] = $ticket->isopen && $choices === null;
    $data['isanswered'] = $choices !== null;
    // While others still answer, nobody sees what is right.
    $data['ismarked'] = !$ticket->isopen;
    foreach ($ticket->questions as $i => $question) {
        $options = [];
        foreach ($question['options'] as $j => $option) {
            $options[] = ['value' => $j, 'text' => $option, 'ischosen' => $choices !== null && $choices[$i] === $j,
                'isright' => !$ticket->isopen && $j === $question['right']];
        }
        $data['questions'][] = ['index' => $i, 'number' => $i + 1, 'text' => $question['text'], 'options' => $options];
    }
    echo $OUTPUT->render_from_template('block_privateai/ticket', $data);
}
echo $OUTPUT->footer();
