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
 * English language strings for aiprovider_privateai.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['instanceinfo'] = 'This provider sends Moodle AI requests to Private AI. Servers, models, limits and logging are managed on the Private AI pages, so no address or key is needed here.';
$string['pluginname'] = 'Private AI (local)';
$string['privacy:metadata:core_ai'] = 'Requests and responses are recorded by the Moodle AI subsystem.';
$string['privacy:metadata:local_privateai'] = 'Requests are sent to the AI server through Private AI, which records usage statistics.';
$string['routinginfo'] = 'The model and server are chosen by Private AI. Change them on the <a href="{$a}">connected plugins</a> page.';
$string['statusoff'] = 'Private AI is not switched on yet. <a href="{$a}">Open the setup assistant</a>.';
$string['statusready'] = 'Private AI is ready.';
$string['systeminstruction'] = 'Instruction';
$string['systeminstruction_help'] = 'Sent with every request of this action to tell the model what to do. The default comes from Moodle.';
