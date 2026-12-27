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
 * X-ray: recent AI requests, the timeline of one request, the replay sandbox and the diagnostic file.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\event\diagnostic_bundle_downloaded;
use local_privateai\form\replay_form;
use local_privateai\helper;
use local_privateai\local\diagnostic_bundle;
use local_privateai\local\trace_view;
use local_privateai\local\tracer;
use local_privateai\reportbuilder\local\systemreports\traces;

$traceid = optional_param('traceid', '', PARAM_ALPHANUM);
$view = optional_param('view', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_privateai_xray');
$context = context_system::instance();
require_capability('local/privateai:missioncontrol', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/xray.php');

if ($action === 'bundle') {
    require_sesskey();
    $path = diagnostic_bundle::create();
    diagnostic_bundle_downloaded::create(['context' => $context, 'userid' => helper::actor()])->trigger();
    send_temp_file($path, 'privateai-diagnostics-' . date('Ymd-Hi') . '.zip');
}

if ($traceid !== '') {
    $PAGE->set_url($url, ['traceid' => $traceid]);
    $trace = tracer::get($traceid);
    if (!$trace) {
        throw new moodle_exception('error:tracenotfound', $c, $url);
    }
    $user = $trace->userid ? core_user::get_user($trace->userid) : null;
    $place = context::instance_by_id($trace->contextid, IGNORE_MISSING);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('xray:request', $c));
    echo $OUTPUT->render_from_template('local_privateai/xray_trace', [
        'backurl' => $url->out(false),
        'time' => userdate($trace->timecreated, get_string('strftimedatetimeaccurate', 'langconfig')),
        'user' => $user ? fullname($user) : get_string('breaker:automatic', $c),
        'place' => $place ? $place->get_context_name(false, false, false) : '',
        'trace' => trace_view::export($trace),
    ]);
    echo $OUTPUT->footer();
    exit;
}

$canreplay = has_capability('moodle/user:loginas', $context);
$isreplay = $view === 'replay' && $canreplay;
$PAGE->set_url($url, $isreplay ? ['view' => 'replay'] : []);
$tabs = [new tabobject('requests', $url, get_string('xray:requests', $c))];
if ($canreplay) {
    $tabs[] = new tabobject('replay', new moodle_url($url, ['view' => 'replay']), get_string('replay:title', $c));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('xray:title', $c));
echo \local_privateai\local\admin_nav::top('xray');
echo $OUTPUT->tabtree($tabs, $isreplay ? 'replay' : 'requests');
if ($isreplay) {
    $form = new replay_form($PAGE->url, null, 'post', '', ['data-region' => 'lpai-replay']);
    $PAGE->requires->js_call_amd('local_privateai/replay', 'init');
    echo $OUTPUT->render_from_template('local_privateai/xray_replay', ['form' => $form->render()]);
} else {
    $report = \core_reportbuilder\system_report_factory::create(traces::class, $context, $c);
    echo $OUTPUT->render_from_template('local_privateai/xray', [
        'actionurl' => $url->out(false),
        'sesskey' => sesskey(),
        'report' => $report->output(),
    ]);
}
echo \local_privateai\local\admin_nav::bottom('xray');
echo $OUTPUT->footer();
