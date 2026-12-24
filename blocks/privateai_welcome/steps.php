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
 * Hide the first steps, or show them again.
 *
 * @package    block_privateai_welcome
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use block_privateai_welcome\local\welcome;

require_once(__DIR__ . '/../../config.php');

$hide = required_param('hide', PARAM_BOOL);
$from = optional_param('from', '/my/', PARAM_LOCALURL);
require_login(null, false);
require_sesskey();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$PAGE->set_context(context_user::instance($USER->id));
$PAGE->set_url(new moodle_url('/blocks/privateai_welcome/steps.php'));
set_user_preference(welcome::HIDDEN, $hide ? 1 : 0);
redirect(new moodle_url($from ?: '/my/'));
