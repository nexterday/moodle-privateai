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
 * German language strings for local_aitranslate.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aitranslate:manage'] = 'Kursmaterial übersetzen und Lernenden Übersetzungen anzeigen';
$string['approved'] = 'Lernende können diese Übersetzung jetzt lesen.';
$string['client:about'] = 'Übersetzt Textseiten, Bücher und Aufgabenbeschreibungen. Eine Lehrperson prüft jede Übersetzung, bevor Lernende sie sehen.';
$string['deleted'] = 'Die Übersetzung ist gelöscht.';
$string['edit'] = 'Übersetzung prüfen';
$string['edit:approve'] = 'Lernenden anzeigen';
$string['edit:back'] = 'Alle Texte';
$string['edit:compared'] = 'Ich habe die Übersetzung mit dem Original verglichen.';
$string['edit:delete'] = 'Diese Übersetzung löschen';
$string['edit:doubtful'] = 'Stellen, die Sie zuerst ansehen sollten: {$a}.';
$string['edit:marks'] = 'Markierungen wie &lt;1&gt;Wörter&lt;/1&gt; stehen für Links oder fette Wörter, &lt;2/&gt; für eine Formel, ein Bild oder Code. Behalten Sie jede genau einmal und setzen Sie sie an die passende Stelle.';
$string['edit:new'] = 'Neu oder geändert. Lernende sehen das Original.';
$string['edit:notshown'] = 'Lernende sehen diese Übersetzung nicht.';
$string['edit:open'] = 'Stellen ohne Übersetzung: {$a}. Lernende sehen sie im Original.';
$string['edit:passage'] = 'Übersetzung von Stelle {$a}';
$string['edit:preview'] = 'Vorschau';
$string['edit:save'] = 'Entwurf speichern';
$string['edit:shown'] = 'Lernende können diese Übersetzung lesen.';
$string['edit:translate'] = 'Speichern und Fehlendes übersetzen';
$string['edit:unseen'] = 'Lernende sehen noch die frühere Fassung, bis Sie „Lernenden anzeigen“ wählen.';
$string['edit:warning'] = 'Übersetzungen der KI können richtig klingen und trotzdem etwas anderes sagen. Sehen Sie sich Anweisungen, Daten, Verneinungen und Fachbegriffe genau an. Wenn Sie die Sprache nicht sprechen, fragen Sie jemanden, der sie spricht, bevor Sie die Übersetzung Lernenden zeigen.';
$string['edit:withdraw'] = 'Vor Lernenden verbergen';
$string['error:compare'] = 'Ihre Änderungen sind gespeichert. Um die Übersetzung Lernenden zu zeigen, bestätigen Sie, dass Sie sie mit dem Original verglichen haben.';
$string['error:gone'] = 'Diese Übersetzung ist nicht verfügbar.';
$string['event:shown'] = 'Übersetzung Lernenden angezeigt';
$string['event:withdrawn'] = 'Übersetzung vor Lernenden verborgen';
$string['index:about'] = 'KI übersetzt, Sie prüfen. Lernende sehen eine Übersetzung erst, wenn Sie sie freigegeben haben, und können immer zum Original zurück. Testfragen werden ausgelassen, weil ein kleiner Fehler die richtige Antwort ändern kann.';
$string['index:ask'] = 'Gewählte Texte übersetzen';
$string['index:check'] = 'Prüfen';
$string['index:none'] = 'In diesem Kurs gibt es keine Textseite, kein Buch und keine Aufgabe.';
$string['index:original'] = 'Original';
$string['index:show'] = 'Texte auflisten';
$string['index:solve'] = 'Das beheben';
$string['index:unchecked'] = 'Niemand, der {$a} spricht, hat geprüft, wie gut die Modelle die Sprache schreiben. Kleine Modelle machen in anderen Sprachen als Englisch mehr Fehler. Lesen Sie alles, bevor Sie es Lernenden zeigen.';
$string['language'] = 'Übersetzen in';
$string['message:finished'] = 'Übersetzungen in {$a->language} sind fertig';
$string['message:finished_body'] = 'Die Übersetzungen in {$a->language} für „{$a->course}“ sind fertig. Bitte prüfen Sie sie. Lernende sehen sie noch nicht.';
$string['messageprovider:finished'] = 'Übersetzungen sind zum Prüfen bereit';
$string['notes'] = 'Wünsche zur Übersetzung';
$string['notes:help'] = 'Zum Beispiel, wie Lernende angesprochen werden oder wie ein Begriff übersetzt werden soll. Lassen Sie das Feld leer, wenn Sie keine Wünsche haben.';
$string['nothingqueued'] = 'Es gab nichts zu übersetzen.';
$string['off'] = 'Private AI steht Lehrenden hier nicht zur Verfügung.';
$string['offer'] = 'Diesen Text gibt es auch in anderen Sprachen, mit KI übersetzt und von einer Lehrperson geprüft:';
$string['pluginname'] = 'Private AI Kursübersetzung';
$string['privacy:item'] = 'Übersetzungen von Kursmaterial';
$string['privacy:item:approvedby'] = 'Lehrperson, die sie Lernenden angezeigt hat';
$string['privacy:item:timeapproved'] = 'Wann sie Lernenden angezeigt wurde';
$string['privacy:item:timecreated'] = 'Wann sie angefordert wurde';
$string['privacy:item:userid'] = 'Lehrperson, die sie angefordert hat';
$string['problem:figures'] = 'Eine Zahl ist anders oder fehlt.';
$string['problem:length'] = 'Viel kürzer oder länger als das Original.';
$string['problem:marks'] = 'Eine Markierung fehlt oder kommt doppelt vor, deshalb steht ein Link, eine Formel oder ein Bild nicht an der richtigen Stelle.';
$string['problem:missing'] = 'Das Modell hat keine Übersetzung geliefert.';
$string['problem:mixed'] = 'Mehrere Schriftsysteme sind gemischt.';
$string['problem:same'] = 'Nicht übersetzt.';
$string['problem:terms'] = 'Ein Begriff aus dem Kursglossar wurde übersetzt, deshalb verlinkt Moodle ihn nicht.';
$string['problem:toolong'] = 'Zu lang für eine Anfrage. Teilen Sie den Absatz im Original oder übersetzen Sie ihn selbst.';
$string['queued'] = 'Zu übersetzende Texte: {$a}. Das geschieht im Hintergrund. Sie erhalten eine Nachricht.';
$string['saved'] = 'Der Entwurf ist gespeichert. Lernende sehen Ihre Änderungen noch nicht.';
$string['status:draft'] = 'Bereit zum Prüfen.';
$string['status:empty'] = 'Nichts zu übersetzen.';
$string['status:failed'] = 'Es hat nicht geklappt: {$a}';
$string['status:multilang'] = 'Enthält schon mehrere Sprachen für den Multilang-Filter. Ergänzen Sie die Übersetzung dort.';
$string['status:none'] = 'Nicht übersetzt.';
$string['status:open'] = 'Stellen ohne Übersetzung: {$a}.';
$string['status:queued'] = 'Wartet auf die Übersetzung.';
$string['status:shown'] = 'Lernende können es lesen.';
$string['task:translate'] = 'Kursmaterial übersetzen';
$string['translations'] = 'Übersetzungen';
$string['view:draft'] = 'Dies ist ein Entwurf. Lernende sehen ihn so nicht.';
$string['view:mixed'] = 'Stellen mit einer Linie am Rand werden im Original angezeigt, weil ihre Übersetzung noch nicht geprüft ist.';
$string['view:next'] = 'Nächstes Kapitel';
$string['view:note'] = 'Mit KI übersetzt und von einer Lehrperson geprüft. Wenn etwas unklar ist, gilt das Original.';
$string['view:original'] = 'Original anzeigen';
$string['view:previous'] = 'Vorheriges Kapitel';
$string['withdrawn'] = 'Lernende sehen diese Übersetzung nicht mehr. Der Entwurf ist noch hier.';
