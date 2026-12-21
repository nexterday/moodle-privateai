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
 * Safety controls: pause all AI, lock it for exams or allow grounded answers only.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_privateai\form\breaker_form;
use local_privateai\local\breaker_notice;
use local_privateai\local\policy;

admin_externalpage_setup('local_privateai_breakers');
$context = context_system::instance();
require_capability('local/privateai:breakers', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/breakers.php');
$PAGE->set_url($url);

$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    require_sesskey();
    $breaker = required_param('breaker', PARAM_ALPHA);
    if ($action === 'off') {
        policy::set($breaker, false);
        redirect($url, get_string('breaker:turnedoff', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'undo') {
        policy::undo($breaker);
        redirect($url, get_string('breaker:undone', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$cards = [];
foreach (policy::BREAKERS as $breaker) {
    $state = policy::get($breaker);
    // Three forms share the page, so their element ids have to differ.
    $form = new breaker_form($url, ['state' => $state], 'post', '', ['data-random-ids' => 1]);
    if ($data = $form->get_data()) {
        policy::set($breaker, true, (array)$data);
        redirect($url, get_string('breaker:turnedon', $c), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $user = $state['by'] ? core_user::get_user($state['by']) : null;
    $cards[] = [
        'breaker' => $breaker,
        'name' => get_string('breaker_' . $breaker, $c),
        'help' => $OUTPUT->help_icon('breaker_' . $breaker, $c),
        'what' => get_string('breaker_' . $breaker . '_what', $c),
        'why' => get_string('breaker_' . $breaker . '_why', $c),
        'impact' => get_string('breaker_' . $breaker . '_impact', $c),
        'on' => $state['on'],
        'summary' => $state['on'] ? breaker_notice::summary($state) : '',
        'reason' => $state['on'] ? $state['reason'] : '',
        'changed' => $state['since'] ? get_string('breaker:changed', $c, ['time' => userdate($state['since']),
            'user' => $user ? fullname($user) : get_string('breaker:automatic', $c)]) : '',
        'canundo' => policy::can_undo($breaker),
        'open' => $form->is_submitted(),
        'form' => $form->render(),
    ];
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('breakers:title', $c));
echo $OUTPUT->render_from_template('local_privateai/breakers', [
    'cards' => $cards,
    'enabled' => \local_privateai\config::is_enabled(),
    'sesskey' => sesskey(),
    'actionurl' => $url->out(false),
]);
echo $OUTPUT->footer();
