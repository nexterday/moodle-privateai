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
 * German language strings for aiprovider_privateai.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['instanceinfo'] = 'Dieser Anbieter sendet KI-Anfragen von Moodle an Private AI. Server, Modelle, Grenzen und Protokollierung werden auf den Private-AI-Seiten verwaltet, deshalb ist hier weder Adresse noch Schlüssel nötig.';
$string['pluginname'] = 'Private AI (lokal)';
$string['privacy:metadata:core_ai'] = 'Anfragen und Antworten werden vom KI-Subsystem von Moodle aufgezeichnet.';
$string['privacy:metadata:local_privateai'] = 'Anfragen werden über Private AI an den KI-Server gesendet, das Nutzungsstatistiken erfasst.';
$string['routinginfo'] = 'Modell und Server wählt Private AI aus. Ändern Sie sie auf der Seite <a href="{$a}">Verbundene Plugins</a>.';
$string['statusoff'] = 'Private AI ist noch nicht eingeschaltet. <a href="{$a}">Einrichtungsassistenten öffnen</a>.';
$string['statusready'] = 'Private AI ist bereit.';
$string['systeminstruction'] = 'Anweisung';
$string['systeminstruction_help'] = 'Wird bei jeder Anfrage dieser Aktion gesendet, um dem Modell zu sagen, was es tun soll. Die Vorgabe stammt von Moodle.';
