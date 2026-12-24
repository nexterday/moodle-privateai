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
 * Fill the outlines of a course: the text of its pages, and rubrics of its assignments.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_privateai\api;
use local_privateai\form\page_material_form;
use local_privateai\form\page_text_form;
use local_privateai\local\page_writer;

$cmid = optional_param('id', 0, PARAM_INT);
$c = 'local_privateai';
if ($cmid) {
    [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'page');
} else {
    [$course, $cm] = [get_course(required_param('courseid', PARAM_INT)), null];
}
require_login($course, false, $cm);
$context = $cm ? $cm->context : context_course::instance($course->id);
if (!page_writer::is_available($context)) {
    throw new moodle_exception('error:notavailablehere', $c);
}
$url = page_writer::url((int)$course->id, $cmid);
$listurl = page_writer::url((int)$course->id);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('fill:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$engine = api::get_engine_state(page_writer::TASK);

if (!$cm) {
    $found = page_writer::outlines($course);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('fill:title', $c));
    echo $OUTPUT->render_from_template('local_privateai/fill_list', $found + ['haspages' => (bool)$found['pages'],
        'hasassignments' => (bool)$found['assignments'], 'nothing' => !$found['pages'] && !$found['assignments'],
        'obstacle' => $engine['ready'] ? '' : $engine['message']]);
    echo $OUTPUT->footer();
    die();
}

require_once($CFG->dirroot . '/mod/page/locallib.php');
$PAGE->activityheader->set_attrs(['description' => '']);
$page = $DB->get_record('page', ['id' => $cm->instance], '*', MUST_EXIST);
$options = page_get_editor_options($context);
$edit = new page_text_form($url, ['options' => $options]);
$ask = new page_material_form($url, ['points' => page_writer::points($page->content)]);
$pageurl = new moodle_url('/mod/page/view.php', ['id' => $cm->id]);
if ($edit->is_cancelled() || $ask->is_cancelled()) {
    redirect($listurl);
}
$error = '';
if ($data = $edit->get_data()) {
    $html = $data->text['text'];
    if ($data->label) {
        $html .= html_writer::tag('p', html_writer::tag('em', get_string('fill:labeltext', $c)));
    }
    page_writer::save($cm, $html, (int)$data->text['itemid'], $data->before);
    redirect($pageurl, get_string('fill:saved', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}
$draft = null;
if ($engine['ready'] && ($data = $ask->get_data())) {
    core_php_time_limit::raise(900);
    $files = get_file_storage()->get_area_files(
        context_user::instance($USER->id)->id,
        'user',
        'draft',
        (int)$data->files,
        'filename',
        false
    );
    // Other pages of the site stay usable while the model writes.
    \core\session\manager::write_close();
    try {
        $draft = page_writer::draft($cm, $data->points, $data->material, array_values($files), (int)$USER->id);
        $old = (int)$page->contentformat === FORMAT_HTML ? $page->content : format_text($page->content, $page->contentformat);
        $itemid = file_get_unused_draft_itemid();
        $old = file_prepare_draft_area($itemid, $context->id, 'mod_page', 'content', 0, $options, $old);
        $edit->set_data(['before' => page_writer::fingerprint($page),
            'text' => ['text' => $old . $draft['html'], 'format' => FORMAT_HTML, 'itemid' => $itemid]]);
    } catch (moodle_exception $e) {
        $error = \local_privateai\server_exception::message_for_user($e);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('fill:heading', $c, $cm->get_formatted_name()));
if (!$engine['ready'] && !$edit->is_submitted()) {
    echo $OUTPUT->notification(s($engine['message']), \core\output\notification::NOTIFY_INFO, false);
    echo $OUTPUT->footer();
    die();
}
if ($error !== '') {
    echo $OUTPUT->notification($error, 'error', false);
}
if ($draft || $edit->is_submitted()) {
    $isseen = $cm->visible && $cm->get_section_info()->visible;
    echo $OUTPUT->render_from_template('local_privateai/fill_draft', ($draft ?? []) + ['isseen' => $isseen,
        'hasparts' => !empty($draft['parts']),
        'copied' => in_array(true, array_column($draft['parts'] ?? [], 'copied'), true), 'hasmissing' => !empty($draft['missing']),
        'hasunread' => !empty($draft['unread'])]);
    $edit->display();
} else {
    echo html_writer::tag('p', get_string('fill:intro', $c));
    $ask->display();
}
echo $OUTPUT->footer();
