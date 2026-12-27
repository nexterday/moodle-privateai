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
 * Change the chat model step by step: choose, compare, try in some courses, switch, go back.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\form\trial_courses_form;
use local_privateai\local\admin_nav;
use local_privateai\local\evaluation;
use local_privateai\local\golden_set;
use local_privateai\local\model_change;

$courseid = optional_param('courseid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_privateai_modelchange');
$context = context_system::instance();
require_capability('local/privateai:manage', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/modelchange.php');

$courses = golden_set::courses();
if (!isset($courses[$courseid])) {
    $courseid = (int)(array_key_first($courses) ?? 0);
}
$pageurl = new moodle_url($url, $courseid ? ['courseid' => $courseid] : []);
$PAGE->set_url($pageurl);

if ($action !== '') {
    require_sesskey();
    $outside = optional_param('outside', false, PARAM_BOOL);
    try {
        match ($action) {
            'choose' => model_change::choose(required_param('model', PARAM_RAW_TRIMMED)),
            'test' => model_change::test($courseid),
            'switch' => model_change::switch_all($outside),
            'back' => model_change::go_back(),
            'finish' => model_change::finish(),
            'dismiss' => model_change::dismiss_notice(),
            default => throw new moodle_exception('invalidaction'),
        };
    } catch (moodle_exception $e) {
        redirect($pageurl, \local_privateai\server_exception::detail_of($e), null, notification::NOTIFY_ERROR);
    }
    redirect($pageurl, get_string('change:did_' . $action, $c), null, notification::NOTIFY_SUCCESS);
}

$change = model_change::get();
$enabled = config::is_enabled();
$islocal = !$change || factory::get($change->connectionid)->is_local();
$form = null;
if ($change && !$change->previous && $enabled) {
    $form = new trial_courses_form($pageurl->out(false), ['outside' => !$islocal, 'running' => (bool)$change->courses]);
    $form->set_data(['courses' => $change->courses]);
    if ($data = $form->get_data()) {
        try {
            model_change::share((array)$data->courses, !empty($data->outside));
        } catch (moodle_exception $e) {
            redirect($pageurl, \local_privateai\server_exception::detail_of($e), null, notification::NOTIFY_ERROR);
        }
        redirect($pageurl, get_string('change:did_share', $c), null, notification::NOTIFY_SUCCESS);
    }
}

[, $current] = explode('|', evaluation::current(), 2);
$data = [
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'contextid' => $context->id,
    'courseid' => $courseid,
    'enabled' => $enabled,
    'notice' => model_change::notice(),
    'before' => $change->previous->model ?? $current,
    'modelsurl' => (new moodle_url('/local/privateai/models.php'))->out(false),
    'testsurl' => (new moodle_url('/local/privateai/evaluation.php', $courseid ? ['courseid' => $courseid] : []))->out(false),
];
if ($change) {
    $data['change'] = [
        'after' => $change->model,
        'outside' => !$islocal,
        'fixed' => $change->version !== '',
        'switched' => (bool)$change->previous,
        'trying' => count($change->courses),
        'hascourse' => $courseid > 0,
        'comparison' => $courseid ? model_change::compare($courseid) : null,
        'courses' => array_values(array_map(fn(stdClass $course): array => ['id' => (int)$course->id,
            'selected' => (int)$course->id === $courseid, 'name' => get_string('eval:coursewith', $c, [
                'course' => \local_privateai\helper::name($course->fullname), 'questions' => (int)$course->questions])], $courses)),
        'runs' => $courseid ? evaluation::export_runs($courseid) : null,
        'form' => $form ? $form->render() : '',
    ];
    $PAGE->requires->js_call_amd('local_privateai/evaluation', 'init');
} else if ($enabled) {
    foreach (evaluation::candidates() as $key => $label) {
        if ($key !== evaluation::current()) {
            $data['models'][] = ['key' => $key, 'name' => $label];
        }
    }
    $data['hasmodels'] = !empty($data['models']);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('change:title', $c));
echo admin_nav::top('modelchange');
echo $OUTPUT->render_from_template('local_privateai/model_change', $data);
echo admin_nav::bottom('modelchange');
echo $OUTPUT->footer();
