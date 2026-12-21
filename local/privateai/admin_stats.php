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
 * Health dashboard: plain-language checks with fixes, index breakdown, usage and maintenance actions.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\config;
use local_privateai\db_manager;
use local_privateai\local\diagnostics;

admin_externalpage_setup('local_privateai_dashboard');
$context = context_system::instance();
require_capability('local/privateai:manage', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/admin_stats.php');
$PAGE->set_url($url);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '' && confirm_sesskey()) {
    $message = '';
    switch ($action) {
        case 'indexnow':
            $task = new \local_privateai\task\index_all();
            $task->set_component($c);
            \core\task\manager::queue_adhoc_task($task, true);
            $message = get_string('dashboard:queued', $c);
            break;
        case 'rebuild':
            if (config::backend() === 'external') {
                $store = new \local_privateai\store\pgvector_store(db_manager::get_external_db());
                $store->drop();
                set_config('ext_provisioned', '', $c);
            }
            (new \local_privateai\store\moodle_store())->purge();
            db_manager::reset();
            set_config('needsrebuild', 0, $c);
            set_config('indexcursor', 0, $c);
            $task = new \local_privateai\task\index_all();
            $task->set_component($c);
            \core\task\manager::queue_adhoc_task($task, true);
            $message = get_string('dashboard:rebuilt', $c);
            break;
        case 'purgecache':
            cache::make($c, 'queryembeddings')->purge();
            cache::make($c, 'models')->purge();
            $message = get_string('dashboard:purged', $c);
            break;
    }
    if ($message !== '') {
        \local_privateai\event\index_sync_requested::create(['context' => $context, 'userid' => \local_privateai\helper::actor(),
            'other' => ['action' => $action]])->trigger();
        redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

\local_privateai\event\diagnostics_viewed::create(['context' => $context, 'userid' => (int)$USER->id])->trigger();

$checks = array_map(fn($check) => $check + ['ok' => $check['status'] === diagnostics::OK], diagnostics::checks());
try {
    $counts = db_manager::get_store()->count_by_sourcetype();
} catch (\Throwable $e) {
    $counts = [];
}
$total = array_sum($counts);
$breakdown = [];
foreach ($counts as $type => $count) {
    $breakdown[] = ['type' => $type, 'count' => $count, 'percent' => $total ? round($count * 100 / $total) : 0];
}
$since = time() - 7 * DAYSECS;
$stats = [
    ['label' => get_string('dashboard:chunks', $c), 'value' => $total],
    ['label' => get_string('dashboard:questions7', $c),
        'value' => $DB->count_records_select('local_privateai_messages', "role = 'user' AND timecreated > :t", ['t' => $since])],
    ['label' => get_string('dashboard:users7', $c),
        'value' => $DB->count_records_sql(
            'SELECT COUNT(DISTINCT userid) FROM {local_privateai_usage} WHERE timecreated > :t',
            ['t' => $since]
        )],
    ['label' => get_string('dashboard:avgms', $c),
        'value' => (int)round((float)$DB->get_field_sql('SELECT AVG(durationms) FROM {local_privateai_usage}
            WHERE timecreated > :t AND success = 1 AND purpose = :p', ['t' => $since, 'p' => 'chat']))],
];
$last = json_decode((string)config::get('lastindexstats', '{}'), true) ?: [];

$data = [
    'needssetup' => !config::get('setupcomplete'),
    'setupurl' => (new moodle_url('/local/privateai/setup.php'))->out(false),
    'needsrebuild' => (bool)config::get('needsrebuild', 0),
    'checks' => $checks,
    'stats' => $stats,
    'breakdown' => $breakdown,
    'hasbreakdown' => (bool)$breakdown,
    'lastrun' => $last ? get_string('dashboard:laststats', $c, (object)($last + ['courses' => 0, 'chunks' => 0, 'embedded' => 0,
        'unchanged' => 0, 'deleted' => 0, 'errors' => 0])) : '',
    'backend' => get_string('backend_' . config::backend(), $c),
    'host' => s(\local_privateai\node_guard::hostname()),
    'sesskey' => sesskey(),
    'actionurl' => $url->out(false),
    'links' => [
        ['url' => (new moodle_url('/local/privateai/breakers.php'))->out(false), 'label' => get_string('breakers:title', $c)],
        ['url' => (new moodle_url('/local/privateai/xray.php'))->out(false), 'label' => get_string('xray:title', $c)],
        ['url' => (new moodle_url('/admin/category.php', ['category' => 'local_privateai']))->out(false),
            'label' => get_string('dashboard:allsettings', $c)],
        ['url' => (new moodle_url('/local/privateai/connections.php'))->out(false), 'label' => get_string('conn:title', $c)],
        ['url' => (new moodle_url('/local/privateai/clients.php'))->out(false), 'label' => get_string('clients:title', $c)],
        ['url' => (new moodle_url('/local/privateai/jobs.php'))->out(false), 'label' => get_string('jobs:title', $c)],
    ],
];
$PAGE->requires->js_call_amd('local_privateai/setup', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dashboard:title', $c));
echo $OUTPUT->render_from_template('local_privateai/dashboard', $data);
echo $OUTPUT->footer();
