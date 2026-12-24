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
 * Web services of the app add-on.
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_privateai_mobile_start' => [
        'classname' => '\local_privateai_mobile\external\start',
        'description' => 'Ask the assistant or prepare study material. Collect the result with local_privateai_mobile_poll.',
        'type' => 'write',
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_privateai_mobile_poll' => [
        'classname' => '\local_privateai_mobile\external\poll',
        'description' => 'Read the current user\'s own result while it is being written.',
        'type' => 'write',
        'loginrequired' => true,
        'capabilities' => 'local/privateai:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
];
