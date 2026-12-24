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
 * German language strings for block_privateai.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['back'] = 'Zurück zum Kurs';
$string['cachedef_texts'] = 'Was ein Modell geschrieben hat, für einen Tag';
$string['cachedef_waiting'] = 'Fragen im Aufwärmen jeder lernenden Person';
$string['client:about'] = 'Schlägt Ideen für die nächste Stunde vor, fasst Diskussionen zusammen, findet Themen im Feedback und entwirft Exit-Tickets für Lehrende.';
$string['discussion:short'] = 'Es gibt nicht genug Beiträge mit Text.';
$string['discussions'] = 'Diskussion zusammenfassen';
$string['discussions:about'] = 'Diskussionen, die Sie lesen dürfen, mit mindestens {$a} Beiträgen, die neuesten zuerst. Namen der Verfassenden werden entfernt, bevor die Beiträge an den KI-Server dieser Website gehen. Private Antworten werden ausgelassen.';
$string['discussions:ask'] = 'Zusammenfassen';
$string['discussions:name'] = '{$a} zusammenfassen';
$string['discussions:none'] = 'In diesem Kurs gibt es noch keine lange Diskussion.';
$string['discussions:posts'] = '{$a} Beiträge';
$string['draft'] = 'Fragen entwerfen lassen';
$string['draft:about'] = 'KI schreibt drei Fragen zu einer Aktivität und füllt das Formular unten aus. Was dort steht, wird ersetzt. KI markiert oft eine falsche Antwort als richtig, prüfen Sie also jede Frage.';
$string['draft:ask'] = 'Fragen entwerfen';
$string['draft:material'] = 'Thema aus';
$string['draft:ready'] = 'Der Entwurf steht im Formular. Prüfen Sie jede Frage und welche Antwort als richtig markiert ist.';
$string['draft:topic'] = 'Thema (optional)';
$string['event:ticket_answered'] = 'Exit-Ticket beantwortet';
$string['event:ticket_closed'] = 'Exit-Ticket geschlossen';
$string['event:ticket_deleted'] = 'Exit-Ticket gelöscht';
$string['event:ticket_opened'] = 'Exit-Ticket geöffnet';
$string['ideas'] = 'Ideen für die Stunde';
$string['ideas:ask'] = 'Ideen vorschlagen';
$string['ideas:figures'] = 'Diese Zahlen stehen nicht in der Frage. KI rechnet oft falsch, prüfen Sie sie also:';
$string['ideas:idea'] = 'Idee:';
$string['ideas:warning'] = 'KI weiß nicht, warum Lernende eine Antwort gewählt haben, die Gründe sind also Vermutungen. Ideen können Fehler enthalten, auch bei Zahlen. Prüfen Sie sie vor der Stunde.';
$string['lesson'] = 'Nächste Stunde vorbereiten';
$string['lesson:about'] = 'Die Fragen eines Tests, die die meisten Lernenden falsch beantwortet haben. Moodle zählt den letzten abgeschlossenen Versuch jeder Person. Freitextfragen (Aufsätze) werden ausgelassen.';
$string['lesson:difficult'] = 'Am schwierigsten für {$a} Lernende';
$string['lesson:noquizzes'] = 'Hier gibt es keinen Test, dessen Ergebnisse Sie sehen dürfen.';
$string['lesson:nothing'] = 'Keine Frage war für viele Lernende schwierig.';
$string['lesson:quiz'] = 'Test';
$string['lesson:show'] = 'Anzeigen';
$string['lesson:statistics'] = 'Statistik des Tests';
$string['lesson:toofew'] = '{$a->learners} Lernende haben diesen Test abgeschlossen. Mindestens {$a->least} sind nötig, weil weniger kaum etwas über eine Klasse aussagen.';
$string['noanswer'] = 'Das Modell hat keine brauchbare Antwort gegeben. Versuchen Sie es erneut.';
$string['obstacle'] = '{$a}';
$string['off'] = 'Die Unterrichtswerkzeuge von Private AI sind hier ausgeschaltet.';
$string['often'] = 'Häufigste falsche Antwort ({$a}-mal)';
$string['opinions'] = 'Was im Feedback gesagt wird';
$string['opinions:about'] = 'Fragen mit freien Antworten aus den Feedback-Aktivitäten dieses Kurses, mit mindestens {$a} Antworten. KI sortiert die Antworten nach Themen, damit Sie sehen, was viele erwähnen.';
$string['opinions:none'] = 'Noch hat keine Frage in einer Feedback-Aktivität genug schriftliche Antworten.';
$string['pluginname'] = 'Private AI Unterricht';
$string['privacy:answer'] = 'Was Lernende auf Exit-Tickets geantwortet haben. Lehrende sehen nur, wie viele jede Antwort gewählt haben.';
$string['privacy:answer:choices'] = 'Nummern der gewählten Antworten';
$string['privacy:answer:timecreated'] = 'Wann geantwortet wurde';
$string['privacy:card'] = 'Wann eine lernende Person eine Frage des Aufwärmens wieder sieht';
$string['privacy:card:questionid'] = 'Die Frage';
$string['privacy:card:step'] = 'Wie oft hintereinander die Person sie wusste';
$string['privacy:card:timedue'] = 'Wann sie wiederkommt';
$string['privacy:card:timemodified'] = 'Wann die Person sie zuletzt angesehen hat';
$string['privacy:ticket'] = 'Exit-Tickets von Lehrenden';
$string['privacy:ticket:questions'] = 'Die Fragen';
$string['privacy:ticket:timecreated'] = 'Wann es geöffnet wurde';
$string['privacy:ticket:title'] = 'Der Titel';
$string['privacy:ticket:userid'] = 'Wer es geöffnet hat';
$string['privacy:userid'] = 'Die lernende Person';
$string['privateai:addinstance'] = 'Block Private AI Unterricht hinzufügen';
$string['privateai:practise'] = 'Aufwärmen nutzen und Exit-Tickets beantworten';
$string['privateai:teach'] = 'Stunden vorbereiten, Exit-Tickets öffnen und Diskussionen und Feedback zusammenfassen lassen';
$string['ready'] = 'Fertig.';
$string['reload'] = 'Neu laden';
$string['right'] = 'Richtige Antwort';
$string['setup'] = 'Einrichten';
$string['summary:cut'] = 'Nur die ersten {$a->read} von {$a->total} Beiträgen wurden gelesen.';
$string['summary:disagreements'] = 'Wo die Meinungen auseinandergehen';
$string['summary:figures'] = 'Diese Zahlen stehen nicht in den Beiträgen:';
$string['summary:open'] = 'Fragen ohne Antwort';
$string['summary:points'] = 'Was gesagt wurde';
$string['summary:post'] = 'Beitrag {$a}';
$string['summary:warning'] = 'KI kann Gesagtes auslassen oder verwechseln, und sie merkt nicht, wenn ein Beitrag falsch ist. Öffnen Sie die Beiträge, bevor Sie sich darauf verlassen.';
$string['themes:ask'] = 'Themen finden';
$string['themes:count'] = 'Antworten: {$a}';
$string['themes:cut'] = 'Nur {$a->read} von {$a->total} Antworten wurden gelesen.';
$string['themes:figures'] = 'Diese Zahlen stehen nicht in den Antworten:';
$string['themes:good'] = 'Womit man zufrieden ist';
$string['themes:improve'] = 'Was geändert werden soll';
$string['themes:name'] = 'Themen in den Antworten finden auf: {$a}';
$string['themes:read'] = 'Antworten lesen';
$string['themes:rest'] = 'Lesen Sie auch diese. KI hat darin kein Thema gefunden';
$string['themes:toofew'] = 'Mindestens {$a} schriftliche Antworten sind nötig.';
$string['themes:warning'] = 'KI kann eine Antwort dem falschen Thema zuordnen, die Zahlen sind also nur grob. Sie sagt Ihnen nicht, wenn jemand Hilfe braucht oder jemanden beleidigt. Lesen Sie die Antworten selbst, vor allem bevor Sie etwas über eine Person entscheiden.';
$string['ticket'] = 'Exit-Ticket';
$string['ticket:about'] = 'Ihre Lehrperson sieht, wie viele welche Antwort gewählt haben, aber nicht wer. Es gibt keine Bewertung.';
$string['ticket:answer'] = 'Antwort: {$a}';
$string['ticket:answers'] = 'Antworten: {$a}.';
$string['ticket:close'] = 'Jetzt schließen';
$string['ticket:closed'] = 'Geschlossen am {$a}.';
$string['ticket:closes'] = 'Offen bis {$a}.';
$string['ticket:default'] = 'Exit-Ticket {$a}';
$string['ticket:delete'] = 'Mit allen Antworten löschen';
$string['ticket:deleted'] = 'Das Exit-Ticket wurde gelöscht.';
$string['ticket:group'] = 'Für';
$string['ticket:isclosed'] = 'Geschlossen';
$string['ticket:isopen'] = 'Offen';
$string['ticket:late'] = 'Diese Antwort zählt nicht. Das Ticket ist geschlossen, oder Sie haben schon geantwortet.';
$string['ticket:new'] = 'Neues Exit-Ticket';
$string['ticket:nogroup'] = 'Sie sind in keiner Gruppe dieses Kurses und können deshalb kein Exit-Ticket öffnen.';
$string['ticket:nomaterial'] = 'Diese Aktivität hat keinen Text, den KI lesen kann. Wählen Sie eine andere.';
$string['ticket:norightoption'] = 'Diese Antwort ist leer.';
$string['ticket:open'] = 'Für Lernende öffnen';
$string['ticket:option'] = 'Antwort {$a}';
$string['ticket:options'] = 'Schreiben Sie mindestens zwei verschiedene Antworten.';
$string['ticket:over'] = 'Dieses Exit-Ticket ist geschlossen.';
$string['ticket:question'] = 'Frage {$a}';
$string['ticket:right'] = 'Richtig ist';
$string['ticket:seconds'] = 'Offen für';
$string['ticket:send'] = 'Senden';
$string['ticket:tell'] = 'Lernende finden es im Block auf der Kursseite. Laden Sie diese Seite neu, um neue Antworten zu sehen.';
$string['ticket:text'] = 'Frage';
$string['ticket:thanks'] = 'Danke. Ihre Antwort zählt.';
$string['ticket:title'] = 'Titel';
$string['ticket:toofew'] = 'Sie sehen die Ergebnisse, sobald {$a} Lernende geantwortet haben. Bei weniger könnte man erkennen, wer es war.';
$string['ticket:wait'] = 'Sie sehen die richtigen Antworten, wenn das Ticket schließt: {$a}.';
$string['ticket:yours'] = 'Ihre Antwort';
$string['tickets'] = 'Exit-Tickets';
$string['tickets:about'] = 'Bis zu drei Fragen am Ende einer Stunde, um zu sehen, was verstanden wurde. Sie sehen, wie viele Lernende welche Antwort gewählt haben, aber nicht wer.';
$string['tickets:all'] = 'Alle Exit-Tickets';
$string['tickets:none'] = 'Es gibt noch keine Exit-Tickets.';
$string['title'] = 'Lernen und lehren';
$string['warmup'] = 'Aufwärmen';
$string['warmup:about'] = 'Das sind Fragen, die Sie in einem Test falsch beantwortet haben. Sie kommen nach einigen Tagen wieder, und später, wenn Sie sie können.';
$string['warmup:attempt'] = 'Frage in Ihrem Versuch ansehen';
$string['warmup:busy'] = 'Sie sind mitten in einem Test. Beenden Sie ihn zuerst, dann ist das Aufwärmen wieder offen.';
$string['warmup:done'] = 'Für heute fertig. Gut gemacht!';
$string['warmup:knew'] = 'Ich wusste es';
$string['warmup:left'] = 'Fragen heute: {$a}';
$string['warmup:none'] = 'Heute wartet keine Frage auf Sie.';
$string['warmup:notyet'] = 'Noch nicht';
$string['warmup:options'] = 'Zur Auswahl:';
$string['warmup:private'] = 'Ihre Lehrenden sehen nicht, wie Sie hier abschneiden, und es ändert keine Bewertung. Bilder und Tabellen werden nur in Ihrem Versuch angezeigt.';
$string['warmup:show'] = 'Antwort anzeigen';
$string['warmup:start'] = 'Aufwärmen starten';
$string['warmup:think'] = 'Überlegen Sie zuerst die Antwort und sehen Sie dann nach.';
$string['warmup:waiting'] = 'Fragen für ein kurzes Aufwärmen: {$a}';
$string['warmup:yours'] = 'Ihre Antwort im Test';
$string['working'] = 'KI arbeitet. Das kann eine Minute dauern.';
$string['wrong'] = 'Falsch: {$a->count} von {$a->of} ({$a->percent} %)';
