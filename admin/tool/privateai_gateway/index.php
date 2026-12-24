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
 * The campus gateway: switch it on, and look after its access keys.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\admin_nav;
use tool_privateai_gateway\local\keys;
use tool_privateai_gateway\local\page;

admin_externalpage_setup('tool_privateai_gateway');
require_capability(keys::CAPABILITY, context_system::instance());
$c = keys::COMPONENT;
$url = new moodle_url('/admin/tool/privateai_gateway/index.php');
$action = optional_param('action', '', PARAM_ALPHA);

if ($action !== '') {
    require_sesskey();
    if ($action === 'open' || $action === 'close') {
        keys::set_open($action === 'open');
        redirect($url, get_string($action === 'open' ? 'opened' : 'closed', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $key = keys::get(required_param('id', PARAM_INT));
    $name = format_string($key->name);
    if (in_array($action, ['renew', 'delete'], true) && !optional_param('confirm', 0, PARAM_BOOL)) {
        // Programs with this key stop working, so ask first.
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string("confirm:$action", $c, $name),
            new single_button(
                new moodle_url($url, ['action' => $action, 'id' => $key->id, 'confirm' => 1]),
                get_string($action, $c)
            ),
            $url
        );
        echo $OUTPUT->footer();
        die();
    }
    if ($action === 'renew') {
        $SESSION->tool_privateai_gateway_key = keys::renew((int)$key->id);
        redirect($url);
    }
    if ($action === 'delete') {
        keys::delete((int)$key->id);
        redirect($url, get_string('deleted', $c, $name), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

// A new key is shown once and then forgotten here, too.
$newkey = $SESSION->tool_privateai_gateway_key ?? '';
unset($SESSION->tool_privateai_gateway_key);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', $c));
echo admin_nav::top('gateway');
echo $OUTPUT->render_from_template('tool_privateai_gateway/keys', page::export($newkey));
echo admin_nav::bottom('gateway');
echo $OUTPUT->footer();
