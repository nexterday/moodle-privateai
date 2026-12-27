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
 * Model tests: the demo course, and test runs that compare AI models before one replaces the other.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use local_privateai\config;
use local_privateai\local\admin_nav;
use local_privateai\local\demo_course;
use local_privateai\local\evaluation;
use local_privateai\local\golden_set;

$courseid = optional_param('courseid', 0, PARAM_INT);
$runid = optional_param('runid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_privateai_evaluation');
$context = context_system::instance();
require_capability('local/privateai:manage', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/evaluation.php');

if ($runid) {
    $run = evaluation::get($runid);
    $PAGE->set_url($url, ['runid' => $runid]);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('eval:title', $c));
    echo admin_nav::top('evaluation');
    echo $OUTPUT->render_from_template('local_privateai/evaluation_run', evaluation::export_run($run));
    echo admin_nav::bottom('evaluation');
    echo $OUTPUT->footer();
    exit;
}

if ($action !== '') {
    require_sesskey();
    $back = new moodle_url($url, $courseid ? ['courseid' => $courseid] : []);
    try {
        switch ($action) {
            case 'createdemo':
                $back = new moodle_url($url, ['courseid' => demo_course::create()]);
                break;
            case 'removedemo':
                demo_course::remove();
                $back = $url;
                break;
            case 'start':
                evaluation::start($courseid, required_param('model', PARAM_RAW_TRIMMED));
                break;
            case 'cancel':
                evaluation::cancel(required_param('id', PARAM_INT));
                break;
            case 'delete':
                evaluation::delete(required_param('id', PARAM_INT));
                break;
            default:
                throw new moodle_exception('invalidaction');
        }
    } catch (moodle_exception $e) {
        redirect($back, \local_privateai\server_exception::detail_of($e), null, notification::NOTIFY_ERROR);
    }
    redirect($back, get_string('eval:did_' . $action, $c), null, notification::NOTIFY_SUCCESS);
}

$demo = demo_course::get();
$courses = golden_set::courses();
if (!isset($courses[$courseid])) {
    $courseid = $demo && isset($courses[$demo->id]) ? (int)$demo->id : (int)(array_key_first($courses) ?? 0);
}
$PAGE->set_url($url, $courseid ? ['courseid' => $courseid] : []);

$options = [];
foreach ($courses as $course) {
    $options[] = ['id' => (int)$course->id, 'selected' => (int)$course->id === $courseid,
        'name' => get_string('eval:coursewith', $c, ['course' => \local_privateai\helper::name($course->fullname),
            'questions' => (int)$course->questions])];
}
$models = [];
if ($courseid && config::is_enabled()) {
    $current = evaluation::current();
    foreach (evaluation::candidates() as $key => $label) {
        $models[] = ['key' => $key, 'name' => $key === $current ? get_string('eval:currentmodel', $c, $label) : $label,
            'selected' => $key === $current];
    }
}
if ($courseid) {
    $PAGE->requires->js_call_amd('local_privateai/evaluation', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('eval:title', $c));
echo admin_nav::top('evaluation');
echo $OUTPUT->render_from_template('local_privateai/evaluation', [
    'actionurl' => $url->out(false),
    'sesskey' => sesskey(),
    'enabled' => config::is_enabled(),
    'hasdemo' => (bool)$demo,
    'demourl' => $demo ? (new moodle_url('/course/view.php', ['id' => $demo->id]))->out(false) : '',
    'askurl' => $demo ? (new moodle_url('/local/privateai/index.php', ['courseid' => $demo->id]))->out(false) : '',
    'cancreate' => demo_course::can_create(),
    'canremove' => demo_course::can_remove(),
    'hascourse' => $courseid > 0,
    'courseid' => $courseid,
    'contextid' => $context->id,
    'courses' => $options,
    'models' => $models,
    'questionsurl' => (new moodle_url('/local/privateai/golden_questions.php', ['courseid' => $courseid]))->out(false),
    'modelsurl' => (new moodle_url('/local/privateai/models.php'))->out(false),
    'runs' => $courseid ? evaluation::export_runs($courseid) : null,
]);
echo admin_nav::bottom('evaluation');
echo $OUTPUT->footer();
