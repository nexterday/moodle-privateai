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
 * The tuning studio: examples by course, and the trainings.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use core\output\notification;
use local_privateai\local\admin_nav;
use local_privateai\server_exception;
use tool_privateai_tune\local\page;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

admin_externalpage_setup('tool_privateai_tune');
require_capability(runs::CAPABILITY, context_system::instance());
$c = pairs::COMPONENT;
$url = runs::url();
$action = optional_param('action', '', PARAM_ALPHA);

if ($action !== '') {
    require_sesskey();
    $run = runs::get(required_param('id', PARAM_INT));
    if ($action === 'delete' && !optional_param('confirm', 0, PARAM_BOOL)) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirm:delete', $c, s($run->name)),
            new single_button(new moodle_url($url, ['action' => 'delete', 'id' => $run->id, 'confirm' => 1]), get_string('delete')),
            $url
        );
        echo $OUTPUT->footer();
        die();
    }
    try {
        if ($action === 'delete') {
            runs::delete((int)$run->id);
            redirect($url, get_string('deleted', $c, s($run->name)), null, notification::NOTIFY_SUCCESS);
        }
        if ($action === 'find') {
            $isthere = runs::find_model((int)$run->id);
            redirect(
                $url,
                get_string($isthere ? 'found' : 'notfound', $c, s($run->name)),
                null,
                $isthere ? notification::NOTIFY_SUCCESS : notification::NOTIFY_WARNING
            );
        }
    } catch (moodle_exception $e) {
        redirect($url, s(server_exception::detail_of($e)), null, notification::NOTIFY_ERROR);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', $c));
echo admin_nav::top('tune');
echo $OUTPUT->render_from_template('tool_privateai_tune/runs', page::runs());
echo admin_nav::bottom('tune');
echo $OUTPUT->footer();
