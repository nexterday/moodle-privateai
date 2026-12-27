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
 * AI settings of a course, activity, resource or block, for teachers.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_privateai\form\context_settings_form;
use local_privateai\local\context_settings;

$contextid = required_param('contextid', PARAM_INT);
$c = 'local_privateai';
$context = context::instance_by_id($contextid);
$level = context_settings::level($context);
if (!in_array($level, ['course', 'module', 'block'], true)) {
    throw new moodle_exception('error:badcontext', $c);
}
$coursecontext = $context->get_course_context(true);
$course = get_course($coursecontext->instanceid);
$cm = null;
if ($level === 'module') {
    $cm = get_coursemodule_from_id('', $context->instanceid, $course->id, false, MUST_EXIST);
}
require_login($course, false, $cm);
if ((int)$course->id === (int)SITEID) {
    throw new moodle_exception('error:badcontext', $c);
}
require_capability('local/privateai:configure', $context);

$url = new moodle_url('/local/privateai/course_settings.php', ['contextid' => $context->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout($level === 'course' ? 'incourse' : 'incourse');
$title = get_string('nav:settings', $c);
$PAGE->set_title($title . ': ' . $context->get_context_name(false, true));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $coursecontext]));
if ($level === 'course') {
    navigation_node::override_active_url(new moodle_url('/course/view.php', ['id' => $course->id]));
}

$parentcontext = $level === 'course' ? context_system::instance() : $coursecontext;
$parent = context_settings::resolve($parentcontext);
$form = new context_settings_form($url, ['context' => $context, 'parent' => $parent]);
$form->set_data(context_settings_form::to_form(context_settings::get_overrides((int)$context->id)));

if ($form->is_cancelled()) {
    redirect($level === 'module' ? new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id])
        : new moodle_url('/course/view.php', ['id' => $course->id]));
}
if ($data = $form->get_data()) {
    $before = context_settings::get_overrides((int)$context->id);
    context_settings::save_overrides($context, context_settings_form::to_overrides($data, $context));
    $after = context_settings::get_overrides((int)$context->id);
    // The index depends on "enabled" and "includeinindex": refresh what changed in the background.
    foreach (['enabled', 'includeinindex'] as $key) {
        if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
            \local_privateai\task\reindex_item::queue((int)$course->id, $cm ? (int)$cm->id : 0);
            break;
        }
    }
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action = optional_param('action', '', PARAM_ALPHA)) {
    // Quick switch of an activity from the course overview.
    require_sesskey();
    $target = context::instance_by_id(required_param('target', PARAM_INT));
    if (
        $level !== 'course' || $target->get_course_context()->id != $coursecontext->id
            || !in_array(context_settings::level($target), ['module', 'block'], true)
    ) {
        throw new moodle_exception('error:badcontext', $c);
    }
    require_capability('local/privateai:configure', $target);
    $value = ['on' => 1, 'off' => 0, 'inherit' => null][$action] ?? false;
    if ($value !== false) {
        context_settings::save_overrides($target, ['enabled' => $value]);
    }
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$effective = context_settings::resolve($context);
echo $OUTPUT->header();
echo $OUTPUT->heading($title . ': ' . s($context->get_context_name(false, true, false)));

$status = $effective['available'] ? get_string('form:statuson', $c) : get_string('form:statusoff', $c);
echo $OUTPUT->notification($status, $effective['available'] ? 'success' : 'info', false);
if (!\local_privateai\config::is_enabled()) {
    echo $OUTPUT->notification(get_string('form:siteoff', $c), 'warning', false);
} else if ($level !== 'course' && empty($parent['enabled'])) {
    echo $OUTPUT->notification(get_string('form:courseoff', $c, (new moodle_url(
        '/local/privateai/course_settings.php',
        ['contextid' => $coursecontext->id]
    ))->out()), 'warning', false);
}
echo html_writer::div(get_string('form:intro_' . $level, $c), 'mb-3');
$form->display();

if ($level === 'course') {
    // Overview of every activity and block with its own settings, so teachers see the whole course at once.
    echo $OUTPUT->heading(get_string('form:overview', $c), 3, 'mt-4');
    $table = new html_table();
    $table->head = [get_string('form:item', $c), get_string('status'), get_string('form:customised', $c),
        get_string('actions')];
    $table->attributes['class'] = 'generaltable local-privateai-overview';
    $modinfo = get_fast_modinfo($course);
    $rows = [];
    foreach ($modinfo->get_cms() as $item) {
        if ($item->deletioninprogress) {
            continue;
        }
        $rows[] = [context_module::instance($item->id), $OUTPUT->pix_icon('monologo', '', $item->modname, ['class' => 'icon'])
            . format_string($item->name, true, ['context' => $coursecontext])];
    }
    foreach ($DB->get_records('block_instances', ['parentcontextid' => $coursecontext->id], 'id') as $block) {
        $blockcontext = context_block::instance($block->id, IGNORE_MISSING);
        if ($blockcontext) {
            $blockname = s($blockcontext->get_context_name(false, false, false));
            $rows[] = [$blockcontext, $OUTPUT->pix_icon('i/addblock', '') . $blockname];
        }
    }
    foreach ($rows as [$itemcontext, $name]) {
        $overrides = context_settings::get_overrides((int)$itemcontext->id);
        $values = context_settings::resolve($itemcontext);
        $on = !empty($values['enabled']);
        $badge = html_writer::span(get_string($on ? 'on' : 'off', $c), 'badge ' . ($on ? 'text-bg-success' : 'text-bg-secondary'));
        $actions = [];
        foreach (['on', 'off', 'inherit'] as $act) {
            $actions[] = html_writer::link(new moodle_url($url, ['action' => $act, 'target' => $itemcontext->id,
                'sesskey' => sesskey()]), get_string('form:set' . $act, $c), ['class' => 'btn btn-sm btn-outline-secondary me-1']);
        }
        $actions[] = html_writer::link(
            new moodle_url('/local/privateai/course_settings.php', ['contextid' => $itemcontext->id]),
            get_string('edit'),
            ['class' => 'btn btn-sm btn-secondary']
        );
        $table->data[] = [$name, $badge, $overrides ? get_string('form:customisedcount', $c, count($overrides)) : '-',
            implode('', $actions)];
    }
    if ($table->data) {
        echo html_writer::table($table);
    } else {
        echo $OUTPUT->notification(get_string('form:noitems', $c), 'info', false);
    }
}
echo $OUTPUT->footer();
