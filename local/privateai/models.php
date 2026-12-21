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
 * Model Manager: download, remove and choose AI models, with the progress of downloads and of a new search index.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\model_manager;
use local_privateai\local\model_page;

admin_externalpage_setup('local_privateai_models');
$context = context_system::instance();
require_capability('local/privateai:manage', $context);

$servers = model_manager::servers();
$connectionid = optional_param('connectionid', 0, PARAM_INT);
if (!isset($servers[$connectionid])) {
    $connectionid = 0;
}
$url = new moodle_url('/local/privateai/models.php');
$PAGE->set_url(new moodle_url($url, ['connectionid' => $connectionid]));

$tabs = [];
foreach ($servers as $id => $name) {
    $tabs[] = ['name' => $name, 'current' => $id === $connectionid,
        'url' => (new moodle_url($url, ['connectionid' => $id]))->out(false)];
}

$PAGE->requires->js_call_amd('local_privateai/models', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('models:title', 'local_privateai'));
echo $OUTPUT->render_from_template('local_privateai/models', [
    'contextid' => $context->id,
    'connectionid' => $connectionid,
    'servers' => $tabs,
    'hasservers' => count($tabs) > 1,
    'list' => model_page::export($connectionid),
    'links' => array_map(fn(array $link): array => ['url' => $link[0]->out(false), 'label' => get_string(...$link[1])], [
        [new moodle_url('/local/privateai/admin_stats.php'), ['dashboard:title', 'local_privateai']],
        [new moodle_url('/local/privateai/setup.php'), ['setup:title', 'local_privateai']],
        [new moodle_url('/local/privateai/connections.php'), ['conn:title', 'local_privateai']],
        [new moodle_url('/admin/category.php', ['category' => 'local_privateai']), ['dashboard:allsettings', 'local_privateai']],
    ]),
]);
echo $OUTPUT->footer();
