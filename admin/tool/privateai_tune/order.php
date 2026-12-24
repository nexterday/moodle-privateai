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
 * Order a training.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\local\engine;
use tool_privateai_tune\form\order_form;
use tool_privateai_tune\local\pairs;
use tool_privateai_tune\local\runs;

admin_externalpage_setup('tool_privateai_tune');
require_capability(runs::CAPABILITY, context_system::instance());
$c = pairs::COMPONENT;
$url = new moodle_url('/admin/tool/privateai_tune/order.php');
$PAGE->set_url($url);
if (!engine::tuning()['bases'] || !pairs::counts()) {
    redirect(runs::url());
}

$form = new order_form($url->out(false));
if ($form->is_cancelled()) {
    redirect(runs::url());
}
if ($data = $form->get_data()) {
    runs::order($data->name, $data->base, array_keys(array_filter((array)$data->courses)), (string)$data->instruction);
    redirect(runs::url(), get_string('ordered', $c), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('order', $c));
echo $OUTPUT->notification(get_string('warning:order', $c), \core\output\notification::NOTIFY_WARNING, false);
$form->display();
echo $OUTPUT->footer();
