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
use local_privateai\local\setup_steps;

admin_externalpage_setup('local_privateai_setup');

$steps = setup_steps::STEPS;
$step = optional_param('step', $steps[0], PARAM_ALPHA);
if (!in_array($step, $steps, true)) {
    $step = $steps[0];
}
$PAGE->set_url(new moodle_url('/local/privateai/setup.php', ['step' => $step]));
$c = 'local_privateai';

$index = array_search($step, $steps, true);
$complete = (bool)get_config($c, 'setupcomplete');
$strip = [];
foreach ($steps as $i => $name) {
    $strip[] = [
        'step' => $name,
        'number' => $i + 1,
        'label' => get_string('setup:step_' . $name, $c),
        'url' => (new moodle_url('/local/privateai/setup.php', ['step' => $name]))->out(false),
        'done' => $i < $index,
        'current' => $i === $index,
        'open' => $i <= $index || $complete,
    ];
}
// The form adds its own scripts to the page, so it has to be rendered before the header is closed.
$form = setup_form::for_step($step)->render();

$PAGE->requires->js_call_amd('local_privateai/stepper', 'init');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('setup:title', $c));
echo \local_privateai\local\admin_nav::top('setup');
echo $OUTPUT->render_from_template('local_privateai/setup', [
    'steps' => $strip,
    'label' => get_string('setup:step_' . $step, $c),
    'form' => $form,
]);
echo \local_privateai\local\admin_nav::bottom('setup');
echo $OUTPUT->footer();
