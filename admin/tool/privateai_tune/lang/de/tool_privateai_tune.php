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
 * German texts.
 *
 * @package    tool_privateai_tune
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['answer'] = 'Antwort, die das Modell geben soll';
$string['answer_help'] = 'Schreiben Sie so, wie Sie Lernenden antworten würden: vollständig, richtig und im gewünschten Ton. Das Modell übernimmt den Stil genauso wie den Inhalt.';
$string['base'] = 'Ausgangsmodell';
$string['base_help'] = 'Modelle im Ordner der Private AI Engine. Ein kleines Modell bis etwa 4 Milliarden Parameter braucht weniger Speicher und lernt einen Stil genauso gut.';
$string['change:open'] = 'Das Modell der Website wechseln';
$string['checked'] = 'Ich habe beide Texte gelesen. Sie enthalten keinen Namen und keine andere Angabe zu einer Person, und alle auf dieser Website dürfen sie lesen.';
$string['compare'] = 'Vor dem Einsatz vergleichen';
$string['compare:about'] = 'Noch nutzt niemand das neue Modell. Stellen Sie beiden Modellen Ihre Testfragen und lesen Sie die Antworten nebeneinander. Ein trainiertes Modell kann bei Dingen schlechter werden, die nicht in den Beispielen vorkamen.';
$string['compare:open'] = 'Modelle vergleichen';
$string['confirm:delete'] = 'Das Training "{$a}" löschen? Auch das Modell auf der Engine wird gelöscht. Eine Kopie auf Ihrem KI-Server bleibt, bis Sie sie dort löschen, zum Beispiel mit "ollama rm". Das lässt sich nicht rückgängig machen.';
$string['confirm:licence'] = 'Die Lizenz des Ausgangsmodells erlaubt veränderte Versionen, und ich halte ihre Bedingungen ein.';
$string['confirm:remembers'] = 'Mir ist klar, dass das Modell die Beispiele allen wiedergeben kann, die es nutzen, und dass es einzelne Beispiele nicht vergessen kann.';
$string['courseof'] = '{$a->name} ({$a->count})';
$string['courses'] = 'Beispiele aus diesen Kursen';
$string['deleted'] = 'Das Training "{$a}" wurde gelöscht.';
$string['deletedcourse'] = 'Gelöschter Kurs';
$string['error:gone'] = 'Diese Antwort ist nicht mehr mit dem ganzen Kurs geteilt oder schon ein Beispiel.';
$string['error:locked'] = 'Dieses Training wird gerade von anderer Stelle geändert. Versuchen Sie es in einer Minute noch einmal.';
$string['error:name'] = 'Verwenden Sie 2 bis 60 Kleinbuchstaben, Ziffern, Punkte, Binde- und Unterstriche, und beginnen Sie mit einem Buchstaben oder einer Ziffer.';
$string['error:nameused'] = 'Es gibt schon ein Training mit diesem Namen.';
$string['error:noright'] = 'Wer dieses Training angeordnet hat, darf keine Modelle mehr trainieren. Ordnen Sie es neu an.';
$string['error:personal'] = 'Dieser Text enthält den Namen einer Person aus diesem Kurs, eine E-Mail-Adresse, eine Telefon- oder eine ID-Nummer. Entfernen Sie die Angabe, denn ein trainiertes Modell kann sie nicht vergessen.';
$string['error:toofew'] = 'Es braucht mindestens {$a->least} Beispiele. Verwendbar sind {$a->found}.';
$string['error:toolong'] = 'Höchstens {$a} Zeichen.';
$string['error:toomany'] = 'Ein Kurs kann höchstens {$a} Beispiele haben.';
$string['error:toomuch'] = 'Ein Training nimmt höchstens {$a->most} Beispiele, und diese Kurse haben {$a->found}. Wählen Sie weniger Kurse.';
$string['event:pair_changed'] = 'Trainingsbeispiel geändert';
$string['event:run_changed'] = 'Training eines Modells angeordnet oder gelöscht';
$string['examples'] = 'Beispiele';
$string['examples:few'] = 'Es gibt {$a->count} Beispiele. Ein Training braucht mindestens {$a->least} verschiedene Fragen.';
$string['examples:none'] = 'Noch hat keine Lehrperson Beispiele freigegeben. Lehrpersonen finden die Seite "Beispiele für ein Modell" im Menü ihres Kurses.';
$string['find'] = 'Ich habe es hinzugefügt: nach dem Modell suchen';
$string['found'] = 'Das Modell "{$a}" ist auf Ihrem KI-Server. Vergleichen Sie es, bevor Sie es einsetzen.';
$string['install'] = 'Auf Ihren KI-Server bringen';
$string['install:about'] = 'Das Modell ist ein Ordner auf dem Server der Engine. Führen Sie dort einen dieser Befehle aus. Ist Ihr KI-Server ein anderer Rechner, kopieren Sie zuerst den Ordner und passen Sie den Pfad an. Diese Schritte machen Sie selbst, weil die Dateien mehrere Gigabyte gross sind.';
$string['instruction'] = 'Anweisung (freiwillig)';
$string['instruction_help'] = 'Ein Satz, den das Modell vor jedem Beispiel liest, etwa "Du bist ein freundlicher Tutor". Lassen Sie das Feld leer, wenn Sie nicht sicher sind.';
$string['intro'] = 'Trainieren Sie ein kleines Modell mit Fragen und Antworten, die Lehrpersonen geprüft haben. Es lernt den Ton und die üblichen Antworten Ihrer Institution. Für Fakten eignet sich Kursmaterial besser: Der Assistent liest es, nennt seine Quellen, und eine Änderung gilt sofort.';
$string['madefrom'] = 'Aus {$a->base}, mit {$a->courses}. {$a->time}';
$string['name'] = 'Name des neuen Modells';
$string['name_help'] = 'So erscheint es auf Ihrem KI-Server, zum Beispiel campus-tutor.';
$string['night'] = 'Aufwendige Arbeit wartet auf das Zeitfenster {$a}.';
$string['nobases'] = 'Die Engine kann Modelle trainieren, aber in ihrem Ordner liegt keines. Legen Sie eines dort ab und prüfen Sie die Verbindung noch einmal.';
$string['noengine'] = 'Für ein Training braucht es eine Private AI Engine mit einer Grafikkarte, einigen zusätzlichen Bibliotheken und einem Ordner mit Modellen. Die Anleitung für Administratoren erklärt es.';
$string['noengine:open'] = 'Verbindungen öffnen';
$string['notfound'] = 'Auf Ihrem KI-Server gibt es noch kein Modell "{$a}". Führen Sie zuerst den Befehl aus.';
$string['order'] = 'Ein Modell trainieren';
$string['ordered'] = 'Das Training ist angeordnet. Es beginnt in wenigen Minuten oder im Zeitfenster für aufwendige Arbeit.';
$string['pair:add'] = 'Ein Beispiel hinzufügen';
$string['pairs'] = 'Beispiele für ein Modell';
$string['pairs:count'] = 'Dieser Kurs hat {$a->count} Beispiele. Ein Training braucht mindestens {$a->least}, und sie können aus mehreren Kursen stammen.';
$string['pairs:none'] = 'Noch nichts freigegeben.';
$string['pairs:released'] = 'Freigegebene Beispiele';
$string['pluginname'] = 'Tuning-Studio';
$string['privacy:engine'] = 'Freigegebene Beispiele werden für ein Training an die Private AI Engine gesendet. Sie löscht sie, wenn das Training endet. Das Modell, das sie gelernt hat, bleibt.';
$string['privacy:pair'] = 'Fragen und Antworten, die eine Lehrperson für das Training eines Modells freigegeben hat. Sie gehören zum Kurs.';
$string['privacy:pair:answer'] = 'Die Antwort.';
$string['privacy:pair:question'] = 'Die Frage.';
$string['privacy:pair:timemodified'] = 'Wann es freigegeben oder geändert wurde.';
$string['privacy:pair:usermodified'] = 'Wer es freigegeben hat.';
$string['privacy:run'] = 'Trainings von Modellen.';
$string['privacy:run:instruction'] = 'Was dem Modell vor jeder Frage gesagt wird.';
$string['privacy:run:name'] = 'Name des Modells.';
$string['privacy:run:timecreated'] = 'Wann es angeordnet wurde.';
$string['privacy:run:usermodified'] = 'Wer es angeordnet hat.';
$string['privateai_tune:approve'] = 'Beispiele eines Kurses für das Training eines Modells freigeben';
$string['privateai_tune:manage'] = 'Modelle mit freigegebenen Beispielen trainieren';
$string['question'] = 'Frage';
$string['released'] = 'Das Beispiel wurde freigegeben.';
$string['report'] = 'Aus {$a->learned} Beispielen gelernt. {$a->held} andere wurden zum Testen zurückgehalten.';
$string['report:better'] = 'Es passt besser zu den zurückgehaltenen Beispielen als vorher. Das ist ein erstes Zeichen, kein Beweis.';
$string['report:same'] = 'Es passt nicht besser zu den zurückgehaltenen Beispielen als vorher. Setzen Sie es nicht ein: Fügen Sie lieber mehr und unterschiedlichere Beispiele hinzu.';
$string['skipped'] = 'Beispiele, die wegen einer persönlichen Angabe weggelassen wurden: {$a}';
$string['status:done'] = 'Fertig, noch nicht auf dem KI-Server';
$string['status:failed'] = 'Fehlgeschlagen';
$string['status:queued'] = 'Wartet auf die Engine';
$string['status:ready'] = 'Auf dem KI-Server';
$string['status:waiting'] = 'Angeordnet';
$string['status:working'] = 'Wird trainiert';
$string['suggestions'] = 'Antworten, die Sie freigeben könnten';
$string['suggestions:about'] = 'Lehrpersonen haben diese Antworten mit dem ganzen Kurs geteilt. Lesen Sie jede noch einmal, bevor Sie sie freigeben.';
$string['take'] = 'Freigeben';
$string['takeback'] = 'Zurücknehmen';
$string['takenback'] = 'Das Beispiel wurde zurückgenommen. Modelle, die vorher damit trainiert wurden, kennen es weiterhin.';
$string['task:follow'] = 'Trainings starten und ihren Fortschritt verfolgen';
$string['warning:order'] = 'Ein Training braucht die Grafikkarte Minuten bis Stunden. Läuft der Assistent auf derselben Karte, ist er in dieser Zeit langsam oder antwortet nicht.';
$string['warning:pairs'] = 'Was Sie hier freigeben, kann ein Modell lernen und allen auf dieser Website wiedergeben, auch ausserhalb dieses Kurses. Späteres Zurücknehmen lässt ein trainiertes Modell nichts vergessen. Geben Sie darum keine Namen, keine Noten, keine Prüfungsfragen und nichts frei, was nur dieser Kurs wissen darf.';
$string['warning:studio'] = 'Ein trainiertes Modell behält seine Beispiele auf Dauer, und es kann sich weiterhin irren. Sie sind dafür verantwortlich, es zu prüfen, bevor Lernende es nutzen, und für die Rechtsgrundlage der Beispiele. In der EU kann, wer ein Modell verändert, nach dem AI Act Pflichten eines Anbieters bekommen.';
