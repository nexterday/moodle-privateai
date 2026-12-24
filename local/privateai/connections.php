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
 * Additional AI backends, external knowledge sources, text recognition services, media workers and the engine.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\form\connection_form;
use local_privateai\local\connections;
use local_privateai\local\engine;
use local_privateai\local\index_build;
use local_privateai\local\media;

admin_externalpage_setup('local_privateai_connections');
$c = 'local_privateai';
$id = optional_param('id', 0, PARAM_INT);
$kind = optional_param('kind', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$baseurl = new moodle_url('/local/privateai/connections.php');
$PAGE->set_url($baseurl);

if ($action === 'delete' && $id) {
    $connection = connections::get($id);
    if ($connection && optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        connections::delete($id);
        \local_privateai\backend\factory::reset();
        redirect($baseurl, get_string('conn:deleted', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('conn:confirmdelete', $c, format_string($connection->name ?? '')),
        new moodle_url($baseurl, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'sync' && $id && confirm_sesskey()) {
    $connection = connections::get($id);
    if ($connection && $connection->driver === connections::LIBRARY) {
        \local_privateai\task\harvest_library::queue($id);
        redirect($baseurl, get_string('library:queued', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($connection && $connection->kind === 'source') {
        core_php_time_limit::raise(3600);
        try {
            $stats = (new \local_privateai\source\connection_source($connection))->sync();
            connections::set_status($id, get_string('conn:syncstatus', $c, $stats), true);
            redirect($baseurl, get_string('conn:syncstatus', $c, $stats), null, \core\output\notification::NOTIFY_SUCCESS);
        } catch (\Throwable $e) {
            connections::set_status($id, get_string('conn:syncfailed', $c, \local_privateai\server_exception::detail_of($e)));
            redirect(
                $baseurl,
                get_string('conn:syncfailed', $c, \local_privateai\local\diagnostics::explain($e)),
                null,
                \core\output\notification::NOTIFY_ERROR
            );
        }
    }
}

if ($action === 'test' && $id && confirm_sesskey()) {
    $connection = connections::get($id);
    if ($connection && in_array($connection->kind, ['media', engine::KIND], true)) {
        $result = $connection->kind === 'media' ? media::test($connection) : engine::test($connection);
        redirect(
            $baseurl,
            $result['message'],
            null,
            $result['ok'] ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR
        );
    }
}

if ($action === 'try' && confirm_sesskey()) {
    $result = engine::try_out();
    redirect(
        $baseurl,
        $result['message'],
        null,
        $result['ok'] ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR
    );
}

if ($action === 'edit') {
    $existing = $id ? connections::get($id) : null;
    if ($existing && $existing->driver === connections::LIBRARY) {
        redirect(new moodle_url('/local/privateai/library_connection.php', ['id' => $id]));
    }
    $kind = $existing->kind ?? (in_array($kind, array_keys(connections::DRIVERS), true) ? $kind : 'backend');
    $form = new connection_form(
        new moodle_url($baseurl, ['action' => 'edit', 'id' => $id, 'kind' => $kind]),
        ['kind' => $kind, 'id' => $id]
    );
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        $connection = connection_form::to_connection($data);
        if ($existing && $kind === 'backend' && (int)get_config($c, 'route_embed') === $id) {
            // The index in use belongs to the old search model until a new index is ready.
            $connection->config['embedmodel'] = $existing->config['embedmodel'] ?? '';
        }
        $forgets = $existing && connections::moves($existing, $connection->config) && array_filter(
            [...connections::SECRETS, 'headers'],
            fn($key) => ($existing->config[$key] ?? '') !== ''
                && in_array($connection->config[$key] ?? '', $key === 'headers' ? [$existing->config[$key]] : [''], true)
        );
        $newid = connections::save($connection);
        if ($forgets) {
            \core\notification::warning(get_string('conn:keyremoved', $c));
        }
        if ($kind === 'backend') {
            foreach (['chat', 'vision'] as $purpose) {
                $current = (int)get_config($c, 'route_' . $purpose);
                if (!empty($data->{'route_' . $purpose})) {
                    set_config('route_' . $purpose, $newid, $c);
                } else if ($current === $newid) {
                    set_config('route_' . $purpose, 0, $c);
                }
            }
            \local_privateai\backend\factory::reset();
            index_build::route($newid, !empty($data->route_embed) && !empty($data->enabled), (string)$data->embedmodel);
        }
        \local_privateai\backend\factory::reset();
        if (in_array($kind, ['media', engine::KIND], true)) {
            // Saved in any case; the administrator learns at once whether the other side answers.
            $saved = connections::get($newid);
            $result = $kind === 'media' ? media::test($saved) : engine::test($saved);
            redirect(
                $baseurl,
                get_string('conn:media_saved', $c, $result['message']),
                null,
                $result['ok'] ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING
            );
        }
        redirect(
            new moodle_url($baseurl, ['action' => 'edit', 'id' => $newid]),
            get_string('changessaved'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    if ($existing) {
        $form->set_data(connection_form::to_form($existing));
    } else if ($endpoint = optional_param('endpoint', '', PARAM_URL)) {
        // The setup wizard found this server. Nothing is saved until the administrator submits the form.
        $form->set_data(['endpoint' => $endpoint, 'driver' => optional_param('driver', '', PARAM_ALPHA)]);
    }
    $PAGE->requires->js_call_amd('local_privateai/connections', 'init');
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($existing ? 'conn:edit' : 'conn:add_' . $kind, $c));
    if ($existing && $existing->laststatus) {
        echo $OUTPUT->notification(s($existing->laststatus), \core\output\notification::NOTIFY_INFO);
    }
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('conn:title', $c));
echo \local_privateai\local\admin_nav::top('connections');
echo html_writer::div(get_string('conn:intro', $c), 'alert alert-info');
foreach (array_keys(connections::DRIVERS) as $k) {
    echo $OUTPUT->heading(get_string('conn:heading_' . $k, $c), 3, null, 'lpai-' . $k);
    if (in_array($k, ['ocr', 'media', engine::KIND], true)) {
        echo html_writer::tag('p', get_string('conn:' . $k . '_about', $c));
    }
    $table = new html_table();
    $table->head = [get_string('conn:name', $c), get_string('conn:driver', $c), get_string('conn:where', $c),
        get_string('status'), get_string('actions')];
    $table->attributes['class'] = 'generaltable table-sm';
    if ($k === 'backend') {
        $table->data[] = [get_string('conn:builtin', $c), get_string('driver_ollama', $c), s(\local_privateai\config::endpoint()),
            get_string('conn:routes', $c, implode(', ', array_filter(array_map(
                fn($p) => (int)get_config($c, 'route_' . $p) ? null : $p,
                \local_privateai\backend\factory::PURPOSES
            ))) ?: '-'), html_writer::link(new moodle_url(
                '/local/privateai/setup.php',
                ['step' => 'server']
            ), get_string('edit'))];
    }
    foreach (connections::get_all($k) as $conn) {
        $where = match (true) {
            $k === 'backend' => $conn->config['endpoint'] ?? '',
            $conn->driver === 'sql' => ($conn->config['host'] ?? '') . '/' . ($conn->config['dbname'] ?? ''),
            $conn->driver === 'vision' => get_string('conn:ocr_where_vision', $c),
            default => $conn->config['url'] ?? '',
        };
        $status = $conn->enabled ? get_string('enabled', 'admin') : get_string('disabled', 'admin');
        if ($conn->allowremote) {
            $status .= ' · ' . html_writer::span(get_string('conn:remote', $c), 'local-privateai-remote');
        }
        if ($k === 'source' && $conn->lastsync) {
            $status .= html_writer::div(userdate($conn->lastsync), 'small');
        }
        if (in_array($k, ['ocr', 'media', engine::KIND], true) && $conn->laststatus) {
            $status .= html_writer::div(s(shorten_text((string)$conn->laststatus, $k === 'ocr' ? 120 : 300)), 'small');
        }
        if ($conn->driver === connections::LIBRARY && $conn->laststatus) {
            $status .= html_writer::div(s(shorten_text((string)$conn->laststatus, 300)), 'small');
        }
        $actions = [html_writer::link(new moodle_url($baseurl, ['action' => 'edit', 'id' => $conn->id]), get_string('edit'))];
        if ($k === 'source') {
            $actions[] = html_writer::link(
                new moodle_url($baseurl, ['action' => 'sync', 'id' => $conn->id, 'sesskey' => sesskey()]),
                get_string('conn:syncnow', $c)
            );
        }
        if (in_array($k, ['media', engine::KIND], true)) {
            $actions[] = html_writer::link(
                new moodle_url($baseurl, ['action' => 'test', 'id' => $conn->id, 'sesskey' => sesskey()]),
                get_string('conn:test', $c)
            );
        }
        if ($k === engine::KIND && engine::connection()?->id === $conn->id) {
            $actions[] = html_writer::link(
                new moodle_url($baseurl, ['action' => 'try', 'sesskey' => sesskey()]),
                get_string('engine:try', $c)
            );
        }
        $actions[] = html_writer::link(new moodle_url($baseurl, ['action' => 'delete', 'id' => $conn->id]), get_string('delete'));
        $table->data[] = [format_string($conn->name), get_string('driver_' . $conn->driver, $c), s(shorten_text($where, 60)),
            $status, implode(' · ', $actions)];
    }
    if ($table->data) {
        echo html_writer::table($table);
        if ($k === 'ocr') {
            echo html_writer::tag('p', get_string('conn:ocr_counts', $c, (object)\local_privateai\local\ocr::counts()), [
                'class' => 'small']);
        }
    } else {
        echo html_writer::tag('p', get_string('conn:none_' . $k, $c));
    }
    echo $OUTPUT->single_button(
        new moodle_url($baseurl, ['action' => 'edit', 'kind' => $k]),
        get_string('conn:add_' . $k, $c),
        'get'
    );
    if ($k === 'source') {
        echo html_writer::tag('p', get_string('library:about', $c), ['class' => 'mt-3']);
        $libraryurl = new moodle_url('/local/privateai/library_connection.php');
        echo $OUTPUT->single_button($libraryurl, get_string('library:add', $c), 'get');
    }
}
echo \local_privateai\local\admin_nav::bottom('connections');
echo $OUTPUT->footer();
