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
 * Connect a research library: choose a repository, choose the papers, look at them, import them.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\form\library_address_form;
use local_privateai\form\library_form;
use local_privateai\library\presets;
use local_privateai\local\admin_nav;
use local_privateai\local\connections;
use local_privateai\task\harvest_library;

admin_externalpage_setup('local_privateai_connections');
$c = 'local_privateai';
$id = optional_param('id', 0, PARAM_INT);
$baseurl = new moodle_url('/local/privateai/library_connection.php');
$listurl = new moodle_url('/local/privateai/connections.php');
$url = new moodle_url($baseurl, $id ? ['id' => $id] : []);
$PAGE->set_url($url);
$success = \core\output\notification::NOTIFY_SUCCESS;

$connection = $id ? connections::get($id) : null;
if ($id && ($connection->driver ?? '') !== connections::LIBRARY) {
    throw new moodle_exception('error:connectiongone', $c);
}

if ($connection && optional_param('refresh', 0, PARAM_BOOL)) {
    require_sesskey();
    try {
        $fresh = presets::discover('', $connection->config['url'], (bool)$connection->allowremote, $connection->config['contact']);
        foreach (['sets', 'formats', 'granularity', 'deletions'] as $key) {
            $connection->config[$key] = $fresh->config[$key];
        }
        connections::save($connection);
    } catch (moodle_exception $e) {
        redirect($url, \local_privateai\server_exception::detail_of($e), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('library:refreshed', $c, count($connection->config['sets'])), null, $success);
}

$problem = '';
$preview = null;
if ($connection) {
    $form = new library_form($url, ['connection' => $connection]);
    $form->set_data(library_form::to_form($connection));
} else {
    $form = new library_address_form($url);
}
if ($form->is_cancelled()) {
    redirect($listurl);
}
if ($data = $form->get_data()) {
    if (!$connection) {
        try {
            $new = presets::discover($data->preset, $data->url ?? '', (bool)$data->allowremote, $data->contact);
            redirect(new moodle_url($baseurl, ['id' => connections::save($new)]), get_string('library:connected', $c, [
                'name' => format_string($new->name), 'sets' => count($new->config['sets'])]), null, $success);
        } catch (moodle_exception $e) {
            $problem = \local_privateai\server_exception::detail_of($e);
        }
    } else if (!empty($data->previewbutton)) {
        $preview = $form->get_preview();
    } else {
        $connection = $form->to_connection($data);
        connections::save($connection);
        if ($connection->enabled) {
            harvest_library::queue($id, true);
        }
        redirect($listurl, get_string($connection->enabled ? 'library:queued' : 'library:savedoff', $c), null, $success);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($connection ? 'library:edit' : 'library:add', $c));
echo admin_nav::top('connections');
echo html_writer::div(get_string($connection ? 'library:intro_papers' : 'library:intro', $c), 'alert alert-info');
if ($problem !== '') {
    echo $OUTPUT->notification($problem, \core\output\notification::NOTIFY_ERROR);
}
if ($connection && $connection->laststatus) {
    echo $OUTPUT->notification(s($connection->laststatus), \core\output\notification::NOTIFY_INFO);
}
if ($preview) {
    echo $OUTPUT->render_from_template('local_privateai/library_preview', $preview + ['known' => $preview['total'] !== null,
        'max' => \local_privateai\source\connection_source::MAX_RECORDS]);
}
$form->display();
if ($connection) {
    echo $OUTPUT->single_button(new moodle_url($url, ['refresh' => 1]), get_string('library:refresh', $c));
}
echo admin_nav::bottom('connections');
echo $OUTPUT->footer();
