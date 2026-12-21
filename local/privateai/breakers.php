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

use local_privateai\local\admin_nav;
use local_privateai\local\breaker_deck;

admin_externalpage_setup('local_privateai_breakers');
$context = context_system::instance();
require_capability('local/privateai:breakers', $context);
$c = 'local_privateai';
$url = new moodle_url('/local/privateai/breakers.php');
$PAGE->set_url($url);

breaker_deck::handle($url);
$cards = breaker_deck::cards($url, true);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('breakers:title', $c));
echo admin_nav::top('breakers');
echo $OUTPUT->render_from_template('local_privateai/breakers', [
    'cards' => $cards,
    'enabled' => \local_privateai\config::is_enabled(),
]);
echo admin_nav::bottom('breakers');
echo $OUTPUT->footer();
