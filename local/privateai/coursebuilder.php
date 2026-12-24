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
 * Course builder: a plan drafted from a syllabus, sorted on a board and added to the course as hidden sections.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_privateai\api;
use local_privateai\form\course_plan_form;
use local_privateai\local\course_builder;
use local_privateai\local\course_plan;
use local_privateai\local\course_plan_page;
use local_privateai\local\course_planner;
use local_privateai\local\page_writer;

$course = get_course(required_param('courseid', PARAM_INT));
$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$c = 'local_privateai';
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/privateai:buildcourse', $context);
if (!course_plan::is_available($context)) {
    throw new moodle_exception('error:featureoff', $c);
}

$url = course_plan_page::url((int)$course->id);
$plan = $id ? course_plan::require_own($id) : null;
if ($plan && $plan->courseid !== (int)$course->id) {
    throw new moodle_exception('builder:noplan', $c);
}
$planurl = $plan ? course_plan_page::url((int)$course->id, ['id' => $plan->id]) : $url;
$PAGE->set_url($planurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('builder:title', $c) . ': ' . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($plan && $action !== '') {
    require_sesskey();
    if ($action === 'delete') {
        course_plan::delete($plan);
        redirect($url, get_string('builder:deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'retry' && course_plan::failure($plan) !== null) {
        course_plan::enqueue($plan->id, $context);
    }
    if ($action === 'build') {
        $counts = course_builder::build($plan->id);
        redirect(
            new moodle_url('/course/view.php', ['id' => $course->id]),
            get_string('builder:built', $c, $counts) . ' ' . html_writer::link(
                page_writer::url((int)$course->id),
                get_string('fill:next', $c),
                ['class' => 'alert-link']
            ),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    redirect($planurl);
}

$form = null;
$error = null;
// Plans that are ready can be changed and added without an engine.
$engine = api::get_engine_state(course_planner::TASK);
if (!$plan && $engine['ready']) {
    $form = new course_plan_form($url, ['name' => format_string($course->fullname, true, ['context' => $context])]);
    if ($data = $form->get_data()) {
        try {
            $id = course_plan::start($context, $data->name, $data->syllabus, $data->wishes, (int)$data->files);
            redirect(course_plan_page::url((int)$course->id, ['id' => $id]));
        } catch (moodle_exception $e) {
            $error = \local_privateai\server_exception::message_for_user($e);
        }
    }
}

if ($plan) {
    $export = course_plan_page::export($plan, $course);
    if ($export['progress'] !== '') {
        $PAGE->set_periodic_refresh_delay(15);
    }
    if ($export['board']) {
        $PAGE->requires->js_call_amd('local_privateai/course_plan', 'init');
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('builder:title', $c));
    echo $OUTPUT->render_from_template('local_privateai/course_plan', $export);
} else {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('builder:title', $c));
    if ($error !== null) {
        echo $OUTPUT->notification($error, 'error', false);
    }
    echo html_writer::tag('p', get_string('builder:intro', $c));
    echo $OUTPUT->render_from_template('local_privateai/course_plans', course_plan_page::export_list((int)$course->id));
    if ($form) {
        $form->display();
    } else {
        $message = s($engine['message']);
        if ($engine['url']) {
            $message .= ' ' . html_writer::link($engine['url'], get_string('engine:open', $c), ['class' => 'alert-link']);
        }
        echo $OUTPUT->notification($message, \core\output\notification::NOTIFY_INFO, false);
    }
}
echo $OUTPUT->footer();
