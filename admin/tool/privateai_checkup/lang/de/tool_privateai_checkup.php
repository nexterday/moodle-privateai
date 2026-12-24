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
 * German language strings for tool_privateai_checkup.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:afterend'] = 'Das kann richtig sein, etwa bei einer Wiederholungsprüfung.';
$string['about:beforestart'] = 'Diese Daten stammen oft noch aus einem früheren Kurs.';
$string['about:closesfirst'] = 'Lernende können an diesen Aktivitäten nie teilnehmen.';
$string['about:contradiction'] = 'Lernende wissen vielleicht nicht, was davon gilt.';
$string['about:courseends'] = 'Eines der beiden Daten in den Kurseinstellungen ist falsch.';
$string['about:deadlink'] = 'Lernende erhalten hier einen Fehler, oder die Adresse gehört inzwischen jemand anderem.';
$string['about:emptysection'] = 'Lernende sehen nur den Titel und sonst nichts. Verbergen Sie diese Abschnitte, bis sie etwas enthalten.';
$string['about:headingjump'] = 'Wer sich eine Seite vorlesen lässt, springt von Überschrift zu Überschrift. Fehlt eine Ebene, glaubt man, etwas verpasst zu haben.';
$string['about:lostlink'] = 'Diese Links führen zu etwas auf dieser Website, das es nicht mehr gibt.';
$string['about:missingfile'] = 'Der Text zeigt oder verlinkt eine Datei, die nicht da ist. Lernende sehen eine Lücke oder einen Fehler.';
$string['about:noalt'] = 'Lernende, die diese Bilder nicht sehen können, hören nichts oder nur einen Dateinamen. Schreiben Sie eine Beschreibung oder lassen Sie KI eine vorschlagen.';
$string['about:nofile'] = 'Lernende sehen beim Öffnen einen Fehler.';
$string['about:noheader'] = 'In einer Tabelle mit Kopfzellen nennt ein Screenreader zu jedem Wert die Spalte. Legen Sie diese in den Tabelleneigenschaften im Editor fest.';
$string['about:othercourse'] = 'Nach dem Kopieren eines Kurses führen Links oft noch in den alten. Lernende können ihn vielleicht nicht öffnen.';
$string['about:vaguelink'] = 'Wer sich eine Liste von Links vorlesen lässt, hört nur diese Wörter. Sagen Sie im Link, wohin er führt.';
$string['alt'] = 'Bild beschreiben';
$string['alt:about'] = 'Ein Screenreader liest die Beschreibung Lernenden vor, die das Bild nicht sehen. Sie erscheint auch, wenn das Bild nicht lädt.';
$string['alt:around'] = 'Der Text darum herum:';
$string['alt:back'] = 'Zurück zum Kurs-Check';
$string['alt:changed'] = 'Jemand hat diesen Text inzwischen geändert. Prüfen Sie den Kurs erneut.';
$string['alt:decoration'] = 'Dieses Bild ist nur Schmuck, ohne es fehlt niemandem etwas';
$string['alt:done'] = 'Im Text des Kurses gespeichert.';
$string['alt:empty'] = 'Schreiben Sie eine Beschreibung oder haken Sie an, dass das Bild nur Schmuck ist.';
$string['alt:gone'] = 'Dieses Bild hat inzwischen eine Beschreibung oder ist nicht mehr da. Prüfen Sie den Kurs erneut.';
$string['alt:isdecoration'] = 'Als Schmuck markiert.';
$string['alt:noanswer'] = 'Das Modell hat das Bild nicht beschrieben. Versuchen Sie es erneut oder schreiben Sie die Beschreibung selbst.';
$string['alt:nopreview'] = 'Dieses Bild liegt auf einer anderen Website oder ist zu groß, um hier angezeigt zu werden.';
$string['alt:off'] = 'Vorschläge von KI sind hier ausgeschaltet. Sie können die Beschreibung selbst schreiben.';
$string['alt:picture'] = 'Das Bild {$a}, das Sie gleich beschreiben';
$string['alt:save'] = 'Speichern';
$string['alt:saved'] = 'Jetzt beschrieben als: {$a}';
$string['alt:suggest'] = 'Mit KI vorschlagen';
$string['alt:text'] = 'Beschreibung';
$string['alt:tip'] = 'Ein oder zwei Sätze, die sagen, wozu das Bild da ist. Nennen Sie bei einem Diagramm die Aussage und die wichtigsten Werte.';
$string['alt:undo'] = 'Rückgängig';
$string['alt:undone'] = 'Die Beschreibung wurde zurückgenommen.';
$string['alt:unreadable'] = 'KI kann diese Art von Bild nicht lesen.';
$string['alt:wait'] = 'Das kann eine Minute dauern. Das Bild geht an den KI-Server dieser Website.';
$string['alt:warning'] = 'KI kann Zahlen und Beschriftungen falsch lesen und Wichtiges übersehen. Vergleichen Sie diesen Text mit dem Bild, bevor Sie ihn speichern.';
$string['cachedef_links'] = 'Ergebnisse der Linkprüfung';
$string['checklinks'] = 'Links zu anderen Websites prüfen';
$string['checklinks_desc'] = 'Diese Website öffnet die öffentlichen Webseiten, auf die Lehrende verlinken, und sieht nach, ob es sie noch gibt. Die anderen Websites sehen die Adresse dieses Servers und nichts über Lehrende oder Kurse. Jeder Kurs-Check fragt höchstens 30-mal bei einer Website und insgesamt höchstens 300-mal an, und ein Ergebnis gilt einen Tag lang. Adressen in Ihrem eigenen Netzwerk werden nie geöffnet.';
$string['checkup'] = 'Kurs-Check';
$string['client:about'] = 'Findet ohne KI alte Daten, tote Links und fehlende Dateien in einem Kurs. Mit KI weist er auf Regeln hin, die sich widersprechen, und schlägt Bildbeschreibungen vor.';
$string['dismiss'] = 'Ausblenden';
$string['dismissed'] = 'Ausgeblendet. Es erscheint erst wieder, wenn sich daran etwas ändert.';
$string['dismissedlist'] = 'Ausgeblendet: {$a}';
$string['dismissname'] = 'Ausblenden: {$a}';
$string['error:running'] = 'Für diesen Kurs läuft noch ein Kurs-Check.';
$string['event:checkup_run'] = 'Kurs geprüft';
$string['event:finding_dismissed'] = 'Fund ausgeblendet';
$string['event:finding_restored'] = 'Ausgeblendeten Fund wieder angezeigt';
$string['fix'] = 'Beheben';
$string['fixname'] = 'Beheben: {$a}';
$string['found:afterend'] = 'Geplant für {$a->date}, aber der Kurs endet am {$a->end}.';
$string['found:beforestart'] = 'Endet am {$a->date}, aber der Kurs beginnt am {$a->start}.';
$string['found:closesfirst'] = 'Öffnet am {$a->opens}, schließt am {$a->closes}.';
$string['found:courseends'] = 'Beginnt am {$a->start}, endet am {$a->end}.';
$string['found:deadlinkgone'] = '{$a->url}: Die Website meldet, dass es diese Seite nicht gibt.';
$string['found:deadlinknohost'] = '{$a->url}: Dieser Server findet keine Website mit diesem Namen. Probieren Sie den Link selbst aus, denn auch ein Filter in Ihrem Netzwerk kann der Grund sein.';
$string['found:emptysection'] = 'Kein Text und keine Aktivität, die Lernende sehen können.';
$string['found:headingjump'] = '„{$a->heading}“ ist eine Überschrift der Ebene {$a->to}, die vorherige hat aber Ebene {$a->from}.';
$string['found:lostlink'] = '{$a->url}';
$string['found:missingfile'] = 'Fehlende Datei: {$a->file}';
$string['found:noalt'] = 'Bild: {$a->file}';
$string['found:nofile'] = 'Es wurde keine Datei hochgeladen.';
$string['found:noheader'] = 'Die Tabelle beginnt mit „{$a->begin}“';
$string['found:othercourse'] = '{$a->url}';
$string['found:vaguelink'] = '„{$a->link}“ führt zu {$a->url}';
$string['hints:about'] = 'Zum Beispiel zwei Daten für einen Termin. Die Texte und Dokumente des Kurses gehen an die KI-Server dieser Website. Das dauert einige Minuten.';
$string['hints:ask'] = 'KI auch nach Regeln suchen lassen, die sich widersprechen';
$string['hints:cut'] = 'Widersprüche: KI hat einen Teil der Texte und Einstellungen verglichen. Dieser Kurs hat mehr.';
$string['hints:done'] = 'Widersprüche: KI hat die Texte und Einstellungen verglichen.';
$string['hints:failed'] = 'Widersprüche: Die Suche ist fehlgeschlagen. Versuchen Sie es später erneut oder fragen Sie Ihre Administration.';
$string['hints:none'] = 'Widersprüche: diesmal nicht gesucht.';
$string['hints:off'] = 'Die Suche nach Widersprüchen mit KI ist hier ausgeschaltet. Alle anderen Prüfungen funktionieren.';
$string['hints:setup'] = 'Einrichten';
$string['hints:waiting'] = 'Widersprüche: KI vergleicht noch. Das dauert meist einige Minuten.';
$string['hints:warning'] = 'Hinweise der KI sind oft falsch, und manche Widersprüche werden nicht gefunden. Lesen Sie beide Stellen, bevor Sie etwas ändern.';
$string['intro'] = 'Sucht nach alten Daten, toten Links, fehlenden Dateien, leeren Abschnitten und Texten, die mit einem Screenreader schwer zu nutzen sind. In Ihrem Kurs wird nichts geändert. Sie entscheiden, was Sie beheben.';
$string['links:done'] = 'Links zu anderen Websites: {$a->checked} geprüft, {$a->unknown} ohne klare Antwort. Öffnen Sie diese selbst.';
$string['links:failed'] = 'Links zu anderen Websites: Die Prüfung wurde nicht fertig. Versuchen Sie es später erneut oder fragen Sie Ihre Administration.';
$string['links:off'] = 'Links zu anderen Websites: nicht geprüft. Die Administration hat das ausgeschaltet.';
$string['links:waiting'] = 'Links zu anderen Websites: werden noch geprüft. Das dauert meist einige Minuten.';
$string['nothing'] = 'Nichts gefunden. Das heißt nicht, dass alles richtig ist.';
$string['place:course'] = 'Kurseinstellungen';
$string['pluginname'] = 'Private AI Kurs-Check';
$string['privacy:finding'] = 'Was in Kursen gefunden wurde';
$string['privacy:finding:dismissedby'] = 'Wer den Fund ausgeblendet hat';
$string['privacy:finding:timedismissed'] = 'Wann er ausgeblendet wurde';
$string['privacy:run'] = 'Der letzte Kurs-Check jedes Kurses';
$string['privacy:run:timestarted'] = 'Wann er gestartet wurde';
$string['privacy:run:userid'] = 'Wer ihn gestartet hat';
$string['privateai_checkup:check'] = 'Einen Kurs auf Fehler prüfen';
$string['reload'] = 'Neu laden';
$string['restore'] = 'Wieder anzeigen';
$string['restored'] = 'Der Fund steht wieder in der Liste.';
$string['restorename'] = 'Wieder anzeigen: {$a}';
$string['results'] = 'Letzte Prüfung: {$a}';
$string['setting:attempts'] = 'Einstellung: erlaubte Versuche: {$a}';
$string['setting:deadline'] = 'Einstellung: endet oder ist fällig am {$a}';
$string['setting:points'] = 'Einstellung: Höchstpunktzahl: {$a}';
$string['setting:timelimit'] = 'Einstellung: Zeitbegrenzung: {$a}';
$string['start'] = 'Jetzt prüfen';
$string['task:contradictions'] = 'In einem Kurs nach Widersprüchen suchen';
$string['task:links'] = 'Links zu anderen Websites prüfen';
$string['type:afterend'] = 'Nach dem Kursende';
$string['type:beforestart'] = 'Endet vor Kursbeginn';
$string['type:closesfirst'] = 'Schließt, bevor es öffnet';
$string['type:contradiction'] = 'Regeln, die sich widersprechen könnten';
$string['type:courseends'] = 'Der Kurs endet, bevor er beginnt';
$string['type:deadlink'] = 'Tote Links';
$string['type:emptysection'] = 'Leere Abschnitte';
$string['type:headingjump'] = 'Überschriften, die eine Ebene überspringen';
$string['type:lostlink'] = 'Links zu gelöschten Aktivitäten oder Kursen';
$string['type:missingfile'] = 'Fehlende Bilder und Dateien';
$string['type:noalt'] = 'Bilder ohne Beschreibung';
$string['type:nofile'] = 'Datei-Aktivitäten ohne Datei';
$string['type:noheader'] = 'Tabellen ohne Kopfzellen';
$string['type:othercourse'] = 'Links in einen anderen Kurs';
$string['type:vaguelink'] = 'Links, die nicht sagen, wohin sie führen';
