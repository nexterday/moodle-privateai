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
 * Guided setup for administrators who are not technical: hardware, AI server, models, knowledge, people, finish.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\form\setup_form;
use local_privateai\local\diagnostics;

admin_externalpage_setup('local_privateai_setup');

$steps = setup_form::STEPS;
$step = optional_param('step', $steps[0], PARAM_ALPHA);
if (!in_array($step, $steps, true)) {
    $step = $steps[0];
}
$index = array_search($step, $steps, true);
$url = new moodle_url('/local/privateai/setup.php', ['step' => $step]);
$PAGE->set_url($url);
$c = 'local_privateai';

$form = new setup_form($url, ['step' => $step]);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/local/privateai/admin_stats.php'));
}
if ($data = $form->get_data()) {
    if (!empty($data->back)) {
        redirect(new moodle_url('/local/privateai/setup.php', ['step' => $steps[max(0, $index - 1)]]));
    }
    switch ($step) {
        case 'profile':
            $profile = optional_param('profile', 'standard', PARAM_ALPHA);
            diagnostics::apply_profile(array_key_exists($profile, diagnostics::PROFILES) ? $profile : 'standard');
            break;
        case 'server':
            set_config('endpoint', rtrim($data->endpoint, '/'), $c);
            if (!empty($data->allowendpoint)) {
                diagnostics::allow_endpoint($data->endpoint);
            }
            break;
        case 'models':
            foreach (['chatmodel', 'embedmodel', 'visionmodel'] as $name) {
                set_config($name, $data->$name, $c);
            }
            if ((int)$data->embeddingdims !== \local_privateai\config::embedding_dims()) {
                set_config('needsrebuild', 1, $c);
                set_config('ext_provisioned', '', $c);
            }
            set_config('embeddingdims', (int)$data->embeddingdims, $c);
            break;
        case 'knowledge':
            foreach (array_merge(\local_privateai\config::PUBLIC_SOURCES, \local_privateai\config::PRIVATE_SOURCES) as $source) {
                set_config('source_' . $source, (int)$data->{'source_' . $source}, $c);
            }
            set_config('backend', $data->backend, $c);
            foreach (['ext_host', 'ext_port', 'ext_dbname', 'ext_user'] as $name) {
                set_config($name, $data->$name, $c);
            }
            if ($data->ext_pass !== '') {
                set_config('ext_pass', $data->ext_pass, $c);
            }
            set_config('ext_provisioned', '', $c);
            break;
        case 'people':
            set_config('coursepolicy', $data->coursepolicy, $c);
            set_config('sitefeatures', implode(',', array_keys(array_filter((array)$data->features))), $c);
            set_config('ratelimit', max(0, (int)$data->ratelimit), $c);
            set_config('storehistory', (int)$data->storehistory, $c);
            break;
        case 'finish':
            set_config('enabled', (int)$data->enabled, $c);
            set_config('setupcomplete', time(), $c);
            if (!empty($data->indexnow) && $data->enabled) {
                $task = new \local_privateai\task\index_all();
                $task->set_component($c);
                \core\task\manager::queue_adhoc_task($task, true);
            }
            break;
    }
    \local_privateai\backend\factory::reset();
    \local_privateai\db_manager::reset();
    \local_privateai\event\setup_completed::create(['context' => context_system::instance(),
        'userid' => \local_privateai\helper::actor(), 'other' => ['step' => $step]])->trigger();
    if ($step === 'finish') {
        redirect(
            new moodle_url('/local/privateai/admin_stats.php'),
            get_string('setup:done', $c),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    redirect(
        new moodle_url('/local/privateai/setup.php', ['step' => $steps[$index + 1]]),
        get_string('setup:saved', $c),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

$PAGE->requires->js_call_amd('local_privateai/setup', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('setup:title', $c));
$items = '';
foreach ($steps as $i => $name) {
    $class = $i < $index ? 'lpai-done' : ($i === $index ? 'lpai-current' : '');
    $label = get_string('setup:step_' . $name, $c);
    $link = $i <= $index || get_config($c, 'setupcomplete')
        ? html_writer::link(new moodle_url('/local/privateai/setup.php', ['step' => $name]), $label) : $label;
    $items .= html_writer::tag('li', $link, ['class' => $class] + ($i === $index ? ['aria-current' => 'step'] : []));
}
echo html_writer::tag('ol', $items, ['class' => 'local-privateai local-privateai-steps',
    'aria-label' => get_string('setup:progress', $c)]);
echo $OUTPUT->heading(get_string('setup:step_' . $step, $c), 3);
$form->display();
echo $OUTPUT->footer();
