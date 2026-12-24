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
 * Start page of an exam on paper: numbers, scans, sorting and marking.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\pages;
use local_paperexams\local\reader;
use local_paperexams\local\sheet;
use local_paperexams\local\view;

$exam = exam::open(required_param('id', PARAM_INT));
require_login($exam->course, false, $exam->cm);
$userid = (int)$USER->id;
$manage = $exam->may_manage($userid);
if (!$manage && !$exam->may_mark($userid)) {
    throw new required_capability_exception($exam->context, exam::MANAGE, 'nopermissions', '');
}
$c = exam::COMPONENT;
$PAGE->set_url(view::url($exam, 'index'));
$PAGE->set_title(get_string('pluginname', exam::COMPONENT) . ': ' . $exam->cm->get_name());
$PAGE->set_heading(format_string($exam->course->fullname, true, ['context' => context_course::instance($exam->course->id)]));
$PAGE->activityheader->disable();

$problem = $exam->problem();
if ($problem !== '' || !$exam->record) {
    if ($problem === '' && $manage) {
        redirect(view::url($exam, 'prepare'));
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('pluginname', $c));
    echo $OUTPUT->notification($problem ?: get_string('notprepared', $c), 'info');
    echo $OUTPUT->footer();
    die();
}

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    if (!$manage) {
        throw new required_capability_exception($exam->context, exam::MANAGE, 'nopermissions', '');
    }
    $text = '';
    switch ($action) {
        case 'prepare':
            $text = get_string('booklets:new', $c, booklets::prepare($exam, optional_param('spare', 0, PARAM_INT)));
            break;
        case 'sheets':
            \core\session\manager::write_close();
            sheet::send($exam, array_keys(booklets::all($exam, $userid)));
            die();
        case 'list':
            if (!$exam->shows_names($userid)) {
                throw new moodle_exception('booklets:anonymous', $c);
            }
            booklets::send_list($exam, $userid);
            die();
        case 'read':
            $allowed = !reader::sends_outside() || optional_param('allowed', 0, PARAM_BOOL);
            if ($allowed && reader::obstacle($exam)['message'] === '') {
                reader::start($exam, $userid);
                $text = get_string('reading:queued', $c);
            } else {
                $text = get_string('upload:confirm', $c);
            }
            break;
        case 'place':
            $numbers = optional_param_array('page', [], PARAM_INT);
            $count = 0;
            foreach (optional_param_array('booklet', [], PARAM_INT) as $id => $booklet) {
                $count += $booklet && pages::place($exam, (int)$id, $booklet, (int)($numbers[$id] ?? 0)) ? 1 : 0;
            }
            $removed = array_keys(optional_param_array('remove', [], PARAM_BOOL));
            pages::delete($exam, $removed);
            $text = get_string('loose:placed', $c, ['placed' => $count, 'removed' => count($removed)]);
            break;
        case 'order':
            $count = pages::place_in_order($exam, required_param('stack', PARAM_INT), required_param('first', PARAM_INT));
            $text = get_string('loose:placed', $c, ['placed' => $count, 'removed' => 0]);
            break;
        case 'assign':
            if (!$exam->shows_names($userid)) {
                throw new moodle_exception('booklets:anonymous', $c);
            }
            booklets::assign($exam, required_param('number', PARAM_INT), required_param('learner', PARAM_INT));
            break;
        case 'delete':
            pages::delete_stack($exam, required_param('stack', PARAM_INT));
            $text = get_string('stack:deleted', $c);
            break;
    }
    redirect($PAGE->url, $text);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_paperexams/index', view::index($exam, $userid));
echo $OUTPUT->footer();
