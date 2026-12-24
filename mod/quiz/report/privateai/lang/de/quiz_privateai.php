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
 * German language strings for quiz_privateai.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apart'] = 'Einzeln zu lesende Antworten ({$a})';
$string['apart:files'] = 'hat Dateien';
$string['apart:formatted'] = 'hat Bilder, Formeln oder besondere Formatierung';
$string['apart:long'] = 'ist länger als 300 Zeichen';
$string['apart_more'] = 'Nur die ersten 100 sind aufgelistet. Nutzen Sie für die anderen die manuelle Bewertung des Tests.';
$string['apart_open'] = 'Antwort {$a} bewerten';
$string['auto'] = 'Von Moodle bewertet';
$string['back'] = 'Alle Fragen';
$string['changemarked'] = 'Auch die {$a} bereits von Hand bewerteten ändern';
$string['comment'] = 'Kommentar für die Lernenden (optional)';
$string['count'] = '{$a} Antworten';
$string['count_one'] = '1 Antwort';
$string['done'] = 'Von Hand bewertet';
$string['empty'] = 'Versuche ohne Antwort: {$a}. Moodle gibt ihnen 0 Punkte.';
$string['error:changed'] = 'Diese Antworten haben sich inzwischen geändert, zum Beispiel weil jemand anderes sie bewertet hat. Nichts wurde gespeichert. Bitte sehen Sie erneut nach.';
$string['error:mark'] = 'Bitte geben Sie Punkte von {$a->min} bis {$a->max} ein. Nichts wurde gespeichert.';
$string['error:nothing'] = 'Bitte wählen Sie mindestens eine Schreibweise der Antwort. Nichts wurde gespeichert.';
$string['intro'] = 'Antworten gelten als gleich, wenn sie sich nur in Groß- und Kleinschreibung, in der Anzahl der Leerzeichen oder in einem Zeichen am Ende wie einem Punkt unterscheiden. Alles andere trennt sie, auch ein Minus oder ein Dezimalpunkt. Es wird keine KI verwendet, und es werden keine Punkte vorgeschlagen.';
$string['mark'] = 'Punkte für alle gewählten Antworten (bis {$a})';
$string['match'] = 'In dieser Frage zählt die Groß- und Kleinschreibung, deshalb werden Antworten mit anderer Schreibung getrennt gehalten.';
$string['noanswers'] = 'Noch keine kurzen Antworten. Diese Seite zeigt die Fragen der Typen Kurzantwort und Freitext, sobald jemand den Test abgeschlossen hat.';
$string['nogroups'] = 'Hier gibt es nichts mehr zu bewerten.';
$string['notes'] = 'Notizen für Bewertende';
$string['number'] = 'Nr.';
$string['open'] = 'Nicht bewertet';
$string['pluginname'] = 'Gleiche Antworten zusammen';
$string['privacy:metadata'] = 'Der Bericht speichert keine personenbezogenen Daten. Punkte und Kommentare gehören zum Test.';
$string['privateai'] = 'Gleiche Antworten zusammen';
$string['privateaireport'] = 'Gleiche Antworten zusammen';
$string['question'] = 'Frage';
$string['questions'] = 'Fragen mit geschriebenen Antworten';
$string['right'] = 'Richtige Antworten in der Frage';
$string['save'] = 'Punkte für diese Antwort speichern';
$string['saved'] = '{$a->count} Antworten haben {$a->mark} Punkte erhalten.';
$string['show'] = 'Antworten anzeigen';
$string['showall'] = 'Alle Antworten anzeigen';
$string['showopen'] = 'Nur Antworten anzeigen, die bewertet werden müssen';
$string['spellings'] = 'So geschrieben. Entfernen Sie, was nicht dasselbe ist.';
$string['spellings_warning'] = 'Groß- und Kleinschreibung kann die Bedeutung ändern: CO ist nicht Co. Lesen Sie jede Zeile.';
$string['state:auto'] = '{$a->count} mit {$a->mark} Punkten von Moodle';
$string['state:manual'] = '{$a->count} mit {$a->mark} Punkten von Hand';
$string['state:open'] = '{$a->count} noch nicht bewertet';
$string['times'] = '{$a}×';
$string['type'] = 'Typ';
