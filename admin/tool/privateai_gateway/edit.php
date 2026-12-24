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
 * Add or change an access key.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use tool_privateai_gateway\form\key_form;
use tool_privateai_gateway\local\keys;

admin_externalpage_setup('tool_privateai_gateway');
require_capability(keys::CAPABILITY, context_system::instance());
$c = keys::COMPONENT;
$id = optional_param('id', 0, PARAM_INT);
$list = new moodle_url('/admin/tool/privateai_gateway/index.php');
$url = new moodle_url('/admin/tool/privateai_gateway/edit.php', $id ? ['id' => $id] : []);
$PAGE->set_url($url);

$form = new key_form($url->out(false));
if ($id) {
    $key = keys::get($id);
    $key->addresses = str_replace(',', "\n", (string)$key->addresses);
    $form->set_data($key);
}
if ($form->is_cancelled()) {
    redirect($list);
}
if ($data = $form->get_data()) {
    [, $newkey] = keys::save($data, $id);
    if ($newkey !== '') {
        $SESSION->tool_privateai_gateway_key = $newkey;
        redirect($list);
    }
    redirect($list, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'key:edit' : 'key:add', $c));
$form->display();
echo $OUTPUT->footer();
