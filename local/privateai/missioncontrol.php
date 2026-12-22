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
 * Mission Control: live topology, breaker deck, gap radar and health, and the way into every other Private AI page.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\config;
use local_privateai\local\admin_nav;
use local_privateai\local\breaker_deck;
use local_privateai\local\diagnostics;
use local_privateai\local\gap_radar;
use local_privateai\local\index_build;
use local_privateai\local\mission_control;

admin_externalpage_setup('local_privateai_missioncontrol');
$context = context_system::instance();
require_capability('local/privateai:missioncontrol', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/missioncontrol.php');
$PAGE->set_url($url);
$canmanage = has_capability('local/privateai:manage', $context);
$canbreak = has_capability('local/privateai:breakers', $context);

if ($canbreak) {
    breaker_deck::handle($url);
}
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && $canmanage) {
    require_sesskey();
    $message = match ($action) {
        'indexnow' => get_string('mc:indexqueued', $c),
        'rebuild' => get_string('dashboard:rebuilt', $c),
        'purgecache' => get_string('dashboard:purged', $c),
        default => '',
    };
    if ($action === 'indexnow') {
        $task = new \local_privateai\task\index_all();
        $task->set_component($c);
        \core\task\manager::queue_adhoc_task($task, true);
    } else if ($action === 'rebuild') {
        index_build::start();
    } else if ($action === 'purgecache') {
        cache::make($c, 'queryembeddings')->purge();
        cache::make($c, 'models')->purge();
    }
    if ($message !== '') {
        \local_privateai\event\index_sync_requested::create(['context' => $context, 'userid' => \local_privateai\helper::actor(),
            'other' => ['action' => $action]])->trigger();
        redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
$cards = breaker_deck::cards($url, $canbreak);

\local_privateai\event\diagnostics_viewed::create(['context' => $context, 'userid' => (int)$USER->id])->trigger();

$checks = $canmanage ? array_map(fn($check) => $check + ['ok' => $check['status'] === diagnostics::OK], diagnostics::checks()) : [];
$gaps = $canmanage ? gap_radar::items() : [];
$last = json_decode((string)config::get('lastindexstats', '{}'), true) ?: [];

$data = [
    'contextid' => $context->id,
    'next' => mission_control::next_action($checks, $gaps),
    'topology' => mission_control::topology(),
    'cards' => $cards,
    'canmanage' => $canmanage,
    'enabled' => config::is_enabled(),
    'gaps' => $gaps,
    'hasgaps' => (bool)$gaps,
    'checks' => $checks,
    'usage' => mission_control::usage(),
    'lastrun' => $last ? get_string('dashboard:laststats', $c, (object)($last + ['courses' => 0, 'chunks' => 0, 'embedded' => 0,
        'unchanged' => 0, 'deleted' => 0, 'errors' => 0])) : '',
    'backend' => get_string('backend_' . config::backend(), $c),
    'host' => \local_privateai\node_guard::hostname(),
    'sesskey' => sesskey(),
    'actionurl' => $url->out(false),
    'bundleurl' => (new moodle_url('/local/privateai/xray.php'))->out(false),
];
$PAGE->requires->js_call_amd('local_privateai/mission_control', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('mc:title', $c));
echo admin_nav::top('missioncontrol');
echo $OUTPUT->render_from_template('local_privateai/mission_control', $data);
echo admin_nav::bottom('missioncontrol');
echo $OUTPUT->footer();
