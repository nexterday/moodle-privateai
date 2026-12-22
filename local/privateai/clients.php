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
 * Connected plugins: every component that calls the Private AI API, with on/off, routing, quotas and usage.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\clients;
use local_privateai\local\connections;

admin_externalpage_setup('local_privateai_clients');
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/clients.php');
$PAGE->set_url($url);

if (optional_param('save', '', PARAM_ALPHA) && confirm_sesskey()) {
    $component = required_param('component', PARAM_COMPONENT);
    clients::set_policy($component, [
        'enabled' => optional_param('enabled', 0, PARAM_BOOL),
        'route' => optional_param('route', 0, PARAM_INT),
        'dailyquota' => optional_param('dailyquota', 0, PARAM_INT),
    ]);
    \local_privateai\event\client_policy_updated::create(['context' => context_system::instance(),
        'userid' => \local_privateai\helper::actor(), 'other' => ['component' => $component]])->trigger();
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$routes = [0 => get_string('clients:siteroute', $c)];
foreach (connections::get_all('backend', true) as $conn) {
    $routes[$conn->id] = format_string($conn->name);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('clients:title', $c));
echo \local_privateai\local\admin_nav::top('clients');
echo html_writer::div(get_string('clients:intro', $c, (new moodle_url('/local/privateai/SDK.md'))->out(false)), 'alert alert-info');
$table = new html_table();
$table->head = [get_string('clients:component', $c), get_string('clients:calls', $c), get_string('clients:avgms', $c),
    get_string('clients:tokens', $c), get_string('clients:policy', $c)];
$table->attributes['class'] = 'generaltable';
foreach (clients::get_overview() as $row) {
    $name = $row['component'];
    $label = get_string_manager()->string_exists('pluginname', $name) ? get_string('pluginname', $name) . ' ' : '';
    $form = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'local-privateai']);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $form .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'component', 'value' => $name]);
    $form .= html_writer::checkbox('enabled', 1, (bool)$row['policy']['enabled'], get_string('enabled', $c), ['class' => 'me-2']);
    $form .= html_writer::label(get_string('clients:route', $c), 'route-' . $name, false, ['class' => 'visually-hidden']);
    $form .= html_writer::select($routes, 'route', $row['policy']['route'], false, ['id' => 'route-' . $name,
        'class' => 'form-select d-inline-block w-auto me-2']);
    $form .= html_writer::label(get_string('clients:quota', $c), 'quota-' . $name, true, ['class' => 'me-2']);
    $form .= html_writer::empty_tag('input', ['type' => 'number', 'min' => 0, 'name' => 'dailyquota', 'id' => 'quota-' . $name,
        'value' => $row['policy']['dailyquota'], 'class' => 'form-control d-inline-block w-auto me-2',
        'style' => 'max-width: 6rem']);
    $form .= html_writer::empty_tag('input', ['type' => 'submit', 'name' => 'save', 'value' => get_string('savechanges'),
        'class' => 'btn btn-secondary btn-sm']);
    $form .= html_writer::end_tag('form');
    $table->data[] = [
        html_writer::tag('strong', s($label)) . html_writer::div(
            s($name) . ($row['description'] ? ' · ' . s($row['description']) : ''),
            'small'
        ),
        $row['calls'], $row['avgms'], $row['tokens'], $form,
    ];
}
echo html_writer::table($table);
echo \local_privateai\local\admin_nav::bottom('clients');
echo $OUTPUT->footer();
