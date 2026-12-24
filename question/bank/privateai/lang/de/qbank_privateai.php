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
 * German language strings for qbank_privateai.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Fragen mit KI prüfen';
$string['check:advice'] = 'Dies sind Hinweise, keine Entscheidungen. Die KI übersieht Probleme und sieht manchmal welche, wo keine sind.';
$string['check:again'] = 'Erneut prüfen';
$string['check:changed'] = 'Der Test wurde seit dieser Prüfung geändert. Für ein vollständiges Bild prüfen Sie erneut.';
$string['check:count'] = 'Fragen';
$string['check:edit'] = 'Bearbeiten';
$string['check:estimate'] = 'Schätzung';
$string['check:failed'] = 'Die Prüfung hat nicht geklappt. Bitte versuchen Sie es erneut oder fragen Sie Ihre Administration, wenn es wieder passiert.';
$string['check:incomplete'] = 'Dieser Test ist sehr lang. Jede Frage wurde geprüft, aber nur die ersten wurden von der KI miteinander verglichen.';
$string['check:intro'] = 'Sehen Sie, wie anspruchsvoll die Fragen dieses Tests sind, und lassen Sie sie auf unklare Formulierungen, Voreingenommenheit und auf Fragen prüfen, die die Antwort auf eine andere verraten. An Ihrem Test wird nichts geändert.';
$string['check:last'] = 'Letzte Prüfung: {$a}';
$string['check:level'] = 'Stufe';
$string['check:levels'] = 'Denkstufen';
$string['check:levels_about'] = 'Die Stufen stammen aus den Tags der Fragen, zum Beispiel "Bloom: apply". Bei Fragen ohne ein solches Tag schätzt die Prüfung die Stufe.';
$string['check:marks'] = 'Punkte';
$string['check:nofindings'] = 'Nichts ist aufgefallen. Gut gemacht.';
$string['check:noquestions'] = 'In diesem Test gibt es noch keine Fragen zu prüfen.';
$string['check:question'] = '{$a->number}. {$a->name}';
$string['check:questions'] = 'Fragen';
$string['check:random'] = 'Zufallsfragen: {$a}. Sie sind in jedem Versuch anders und nicht Teil dieser Prüfung.';
$string['check:share'] = 'Anteil an den Fragen';
$string['check:start'] = 'Fragen prüfen';
$string['check:suggestion'] = 'Vorschlag:';
$string['check:waiting'] = 'Die Fragen werden im Hintergrund geprüft. Sie können diese Seite verlassen. Eine Nachricht sagt Ihnen, wann die Prüfung fertig ist.';
$string['client:about'] = 'Schreibt aus Kursmaterial Fragen für die Fragensammlung und prüft die Fragen eines Tests.';
$string['error:category'] = 'Diese Kategorie gehört nicht zu dieser Fragensammlung. Bitte wählen Sie eine andere.';
$string['error:gone'] = 'Diese Liste von Fragen gibt es nicht mehr. Listen werden 90 Tage nach ihrer letzten Änderung gelöscht.';
$string['error:noanswer'] = 'Das Modell hat keine brauchbare Frage geschrieben. Bitte versuchen Sie es erneut mit mehr Material oder weniger Fragen.';
$string['error:nomaterial'] = 'Es wurde kein Text gefunden, aus dem Fragen geschrieben werden können. Bitte wählen Sie andere Aktivitäten oder ein anderes Thema.';
$string['error:noquestions'] = 'In diesem Test gibt es keine Fragen zu prüfen.';
$string['error:notallowed'] = 'Sie dürfen das hier nicht mehr tun.';
$string['error:notyours'] = 'Diese Liste gehört jemand anderem.';
$string['error:off'] = 'Private AI steht Lehrenden hier nicht zur Verfügung.';
$string['event:questionssaved'] = 'Geschriebene Fragen gespeichert';
$string['event:questionswritten'] = 'Fragen geschrieben';
$string['event:quizchecked'] = 'Testfragen geprüft';
$string['finding:bias'] = 'Mögliche Voreingenommenheit';
$string['finding:leak'] = 'Verrät eine Antwort';
$string['finding:leak_text'] = 'Diese Wörter sind die richtige Antwort auf die andere Frage.';
$string['finding:leak_to'] = '(Frage {$a})';
$string['finding:wording'] = 'Unklare Formulierung';
$string['hint:low'] = 'Die meisten Fragen verlangen Erinnern oder Verstehen. Wenn Ihr Kurs auch Anwenden und Beurteilen übt, fügen Sie Fragen auf höheren Stufen hinzu.';
$string['hint:single'] = 'Alle Fragen sind auf derselben Stufe. Eine Mischung zeigt besser, was Lernende können.';
$string['level:analyse'] = 'Analysieren';
$string['level:analyse_about'] = 'Ursachen, Muster und Zusammenhänge finden';
$string['level:apply'] = 'Anwenden';
$string['level:apply_about'] = 'Eine Regel oder Methode in einer neuen Situation nutzen';
$string['level:create'] = 'Erschaffen';
$string['level:create_about'] = 'Etwas Neues planen oder herstellen';
$string['level:evaluate'] = 'Bewerten';
$string['level:evaluate_about'] = 'Nach Kriterien urteilen und Gründe nennen';
$string['level:none'] = 'Noch nicht bekannt';
$string['level:remember'] = 'Erinnern';
$string['level:remember_about'] = 'Fakten, Begriffe und Definitionen abrufen';
$string['level:understand'] = 'Verstehen';
$string['level:understand_about'] = 'Gedanken erklären, vergleichen oder zusammenfassen';
$string['message:check'] = 'Ihr Test wurde geprüft: {$a}';
$string['message:check_body'] = 'Die Prüfung Ihrer Fragen ist fertig: {$a}';
$string['message:failed'] = 'Das hat nicht geklappt: {$a}';
$string['message:failed_body'] = 'Die angeforderte Arbeit konnte nicht fertiggestellt werden. Öffnen Sie die Seite, um den Grund zu sehen. Sie gehört zu: {$a}';
$string['message:write'] = 'Ihre Fragen sind fertig: {$a}';
$string['message:write_body'] = 'Die angeforderten Fragen sind geschrieben und warten auf Ihre Prüfung. Sie gehören zu: {$a}';
$string['messageprovider:finished'] = 'Von KI geschriebene oder geprüfte Fragen';
$string['obstacle:connections'] = 'Seite Verbindungen öffnen';
$string['pluginname'] = 'Fragen mit Private AI';
$string['privacy:metadata:hub'] = 'Das Plugin local_privateai sendet Kursmaterial und Fragen an die Private AI Engine und die KI-Server dieser Website.';
$string['privacy:metadata:jobs'] = 'Fragen, die für jemanden geschrieben wurden, und angeforderte Prüfungen von Tests';
$string['privacy:metadata:jobs:kind'] = 'Ob Fragen geschrieben oder ein Test geprüft wurde';
$string['privacy:metadata:jobs:params'] = 'Was angefordert wurde: Aktivitäten, Thema, Anzahl der Fragen und Stufen';
$string['privacy:metadata:jobs:result'] = 'Die geschriebenen Fragen oder was die Prüfung gefunden hat';
$string['privacy:metadata:jobs:status'] = 'Ob es fertig ist';
$string['privacy:metadata:jobs:timecreated'] = 'Wann es angefordert wurde';
$string['privacy:metadata:jobs:timemodified'] = 'Wann es zuletzt geändert wurde';
$string['privacy:metadata:jobs:userid'] = 'Wer es angefordert hat';
$string['privacy:metadata:message'] = 'Eine Nachricht sagt Personen, dass die angeforderte Arbeit fertig ist.';
$string['privacy:metadata:question'] = 'Gespeicherte Fragen gehören zur Fragensammlung.';
$string['privateai:generate'] = 'Fragen von KI schreiben und prüfen lassen';
$string['review'] = 'Geschriebene Fragen prüfen';
$string['review:back'] = 'Andere Fragen schreiben';
$string['review:category'] = 'In dieser Kategorie speichern';
$string['review:delete'] = 'Diese Liste löschen';
$string['review:deleted'] = 'Die Liste wurde gelöscht. Gespeicherte Fragen bleiben in der Fragensammlung.';
$string['review:empty'] = 'Kein Text gefunden in: {$a}';
$string['review:explanation'] = 'Erklärung:';
$string['review:failed'] = 'Die Fragen konnten nicht geschrieben werden. Löschen Sie diese Liste und beginnen Sie neu, oder fragen Sie Ihre Administration, wenn es wieder passiert.';
$string['review:incomplete'] = 'Es gab mehr Material, als auf einmal gelesen werden konnte, deshalb wurde nur der Anfang der längeren Texte verwendet.';
$string['review:intro'] = 'KI macht Fehler. Bitte lesen Sie jede Frage und ihre Antworten und entfernen Sie den Haken bei denen, die Sie nicht möchten. Nach dem Speichern können Sie die Texte in der Fragensammlung ändern.';
$string['review:issaved'] = 'Gespeichert';
$string['review:level'] = 'Stufe der Frage {$a}';
$string['review:missing'] = 'Nur {$a->written} von {$a->wanted} Fragen waren gut genug, um sie zu zeigen. Mehr Material oder weniger Fragen können helfen.';
$string['review:nothing'] = 'Keine Frage war ausgewählt, deshalb wurde nichts gespeichert.';
$string['review:pair'] = '{$a->item} → {$a->match}';
$string['review:pick'] = 'Frage {$a} speichern';
$string['review:progress'] = 'Bisher geschrieben: {$a->written} von {$a->wanted}';
$string['review:question'] = 'Frage {$a}';
$string['review:right'] = 'Richtig:';
$string['review:save'] = 'In der Fragensammlung speichern';
$string['review:saved'] = 'Gespeicherte Fragen: {$a}.';
$string['review:source'] = 'Aus: {$a}';
$string['review:status'] = 'Speichern als';
$string['review:status_about'] = 'Entwürfe können erst zu einem Test hinzugefügt werden, wenn Sie sie in der Fragensammlung auf "Bereit" setzen. Lassen Sie bei einer Prüfung, die zählt, eine zweite Person die Fragen prüfen.';
$string['review:status_draft'] = 'Entwurf';
$string['review:status_ready'] = 'Bereit zur Verwendung';
$string['review:tobank'] = 'Fragensammlung öffnen';
$string['review:waiting'] = 'Ihre Fragen werden im Hintergrund geschrieben. Sie können diese Seite verlassen. Eine Nachricht sagt Ihnen, wann sie fertig sind.';
$string['review:wrong'] = 'Falsch:';
$string['state:done'] = 'Bereit zum Prüfen';
$string['state:failed'] = 'Nicht geklappt';
$string['state:queued'] = 'Wird geschrieben';
$string['task:cleanup'] = 'Alte Listen geschriebener Fragen und alte Prüfungen entfernen';
$string['task:runjob'] = 'Fragen schreiben oder prüfen';
$string['write'] = 'Fragen mit KI schreiben';
$string['write:activities'] = 'Material';
$string['write:activities_help'] = 'Die Fragen werden aus dem Text dieser Aktivitäten geschrieben. Ohne Auswahl wird der ganze Kurs nach Ihrem Thema durchsucht.';
$string['write:activity'] = '{$a->section}: {$a->name}';
$string['write:badcount'] = 'Wählen Sie insgesamt zwischen 1 und {$a} Fragen.';
$string['write:counts'] = 'Wie viele Fragen';
$string['write:earlier'] = 'Früher für Sie geschriebene Fragen';
$string['write:intro'] = 'Wählen Sie Material aus Ihrem Kurs und wie viele Fragen Sie möchten. Sie sehen sich jede Frage an, bevor etwas in der Fragensammlung gespeichert wird.';
$string['write:levels'] = 'Denkstufen';
$string['write:levels_about'] = 'Die Fragen wechseln sich zwischen den gewählten Stufen ab. Jede Frage erhält ein Tag mit ihrer Stufe.';
$string['write:new'] = 'Neue Fragen';
$string['write:nolevels'] = 'Wählen Sie mindestens eine Stufe.';
$string['write:nomaterial'] = 'Wählen Sie oben mindestens eine Aktivität oder geben Sie ein Thema ein, nach dem der Kurs durchsucht werden soll.';
$string['write:questions'] = 'Fragen: {$a}';
$string['write:start'] = 'Fragen schreiben';
$string['write:topic'] = 'Thema';
$string['write:topic_help'] = 'Worum es in den Fragen gehen soll, zum Beispiel "wie Flüsse Täler formen". Sie können dies leer lassen, wenn Sie Material gewählt haben.';
$string['write:wholecourse'] = 'Ganzer Kurs';
