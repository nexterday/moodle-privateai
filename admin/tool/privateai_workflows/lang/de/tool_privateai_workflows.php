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
 * German language strings for tool_privateai_workflows.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:copy'] = 'Wenn jemand aus diesem Kurs einen neuen erstellt, sucht der Kurs-Check in der Kopie nach alten Daten, toten Links und fehlenden Dateien und informiert deren Lehrende. Dafür ist keine KI nötig.';
$string['about:reply'] = 'Wenn niemand auf ein neues Thema in einem Forum geantwortet hat, entwirft KI eine Antwort aus dem Material des Kurses. Sie prüfen sie und veröffentlichen sie unter Ihrem Namen.';
$string['about:sheet'] = 'Wenn die Bewertung von Lernenden in einem Test niedrig ist, entwirft KI ein Lernblatt zu den Fragen, die schiefgingen. Sie prüfen es und senden es an die Person.';
$string['allowed'] = 'Erlaubte Rezepte';
$string['allowed_desc'] = 'Lehrende können nur diese einschalten. Das Rezept für Lernblätter sieht Bewertungen von Lernenden an. Prüfen Sie, ob Ihre Datenschutzregeln das erlauben, und informieren Sie die Lernenden darüber.';
$string['allquizzes'] = 'Alle Tests';
$string['anyquiz'] = 'einem beliebigen Test';
$string['blank:hours'] = 'Stunden ohne Antwort';
$string['blank:hours_help'] = 'Von 1 bis 336 Stunden. Wochenenden zählen mit.';
$string['blank:limit'] = 'Höchstens pro Tag';
$string['blank:limit_help'] = 'Das Rezept bereitet innerhalb von 24 Stunden nicht mehr als so viele vor. Der Rest wartet bis zum nächsten Tag. Sie erhalten höchstens drei Nachrichten pro Tag, egal wie viele Entwürfe es gibt.';
$string['blank:percent'] = 'Bewertung unter (Prozent)';
$string['blank:percent_help'] = 'Prozent der Höchstbewertung des Tests. Es zählt die Bewertung, die Moodle aus allen Versuchen berechnet. Tests, die noch von Hand bewertet werden müssen, zählen, sobald ihre Bewertung da ist.';
$string['blank:quiz'] = 'Test';
$string['blank:quiz_help'] = 'Wählen Sie einen Test oder alle Tests des Kurses.';
$string['change'] = 'Ändern';
$string['check'] = 'Prüfen';
$string['checkname'] = 'Prüfen: {$a}';
$string['client:about'] = 'Bereitet Entwürfe für Lehrende vor, wenn in einem Kurs etwas passiert.';
$string['dismiss'] = 'Verwerfen';
$string['dismissed'] = 'Der Entwurf wurde verworfen.';
$string['draft:reply'] = 'Antwort';
$string['draft:sheet'] = 'Lernblatt';
$string['drafts'] = 'Wartet auf Sie';
$string['error:activityhidden'] = 'Diese Person kann die Aktivität im Moment nicht öffnen.';
$string['error:done'] = 'Dieser Entwurf wurde schon bearbeitet.';
$string['error:empty'] = 'Es gibt noch keinen Text.';
$string['error:gradehidden'] = 'Diese Person darf die Bewertung des Tests noch nicht sehen, und ein Lernblatt würde sie verraten. Versuchen Sie es noch einmal, sobald die Überprüfungsoptionen des Tests und die Bewertungsübersicht die Bewertung zeigen.';
$string['error:hold'] = 'Das kann jetzt nicht gesendet werden. {$a}';
$string['error:left'] = 'Diese Person ist in diesem Kurs nicht mehr aktiv, oder die Aktivität gibt es nicht mehr.';
$string['error:nosheet'] = 'Dieses Lernblatt ist nicht verfügbar.';
$string['error:notposted'] = 'Die Antwort konnte nicht veröffentlicht werden. {$a}';
$string['error:range'] = 'Bitte geben Sie eine Zahl von {$a->least} bis {$a->most} ein.';
$string['error:recipe'] = 'Dieses Rezept gibt es nicht.';
$string['event:draft_dismissed'] = 'Entwurf eines Ablaufrezepts verworfen';
$string['event:draft_released'] = 'Entwurf eines Ablaufrezepts veröffentlicht oder gesendet';
$string['event:recipe_switched'] = 'Ablaufrezept ein- oder ausgeschaltet';
$string['evidence'] = 'Worauf der Entwurf beruht';
$string['exercise'] = 'Das sieht nach einer Übungsaufgabe aus. Der Entwurf könnte die Lösung verraten.';
$string['failedabout'] = 'Es konnte kein Entwurf geschrieben werden. Sie können selbst einen schreiben oder diesen Eintrag verwerfen.';
$string['history'] = 'Was getan wurde';
$string['intro'] = 'Ein Rezept beobachtet den Kurs für Sie und bereitet etwas vor. Nichts erreicht Lernende, bevor Lehrende es gelesen haben.';
$string['keepdays'] = 'Aufbewahren (Tage)';
$string['keepdays_desc'] = 'Entwürfe und Lernblätter werden nach dieser Zeit gelöscht, mindestens 30 Tage. Antworten in Foren bleiben dort.';
$string['message:copy'] = 'Der kopierte Kurs {$a->course} wurde geprüft';
$string['message:copy_body'] = 'Der Kurs-Check hat {$a->course} auf alte Daten, tote Links und fehlende Dateien geprüft. Stellen zum Ansehen: {$a->count}. Links zu anderen Websites werden etwas später geprüft.';
$string['message:copy_link'] = 'Kurs-Check öffnen';
$string['message:ready'] = 'In {$a->course} warten Entwürfe auf Sie';
$string['message:ready_body'] = 'Entwürfe, die in {$a->course} auf Sie warten: {$a->count}. Nichts wird veröffentlicht oder gesendet, bevor Sie es geprüft haben.';
$string['message:ready_link'] = 'Entwürfe prüfen';
$string['message:sheet'] = 'Ein Lernblatt für Sie: {$a->quiz}';
$string['message:sheet_body'] = 'Ihre Lehrperson in {$a->course} hat Ihnen ein Lernblatt zu {$a->quiz} gesendet.';
$string['message:sheet_link'] = 'Lernblatt lesen';
$string['messageprovider:ready'] = 'Entwürfe von Ablaufrezepten, die auf Sie warten';
$string['messageprovider:sheet'] = 'Lernblätter von Ihrer Lehrperson';
$string['missing'] = 'Es gibt keinen Entwurf, weil das Material dies offenbar nicht beantwortet. Sie können selbst eine Antwort schreiben.';
$string['nocheckup'] = 'Das Plugin für den Kurs-Check ist nicht installiert.';
$string['nodrafts'] = 'Keine Entwürfe warten auf Sie.';
$string['nomaterial'] = 'Im Material, das diese Person sehen darf, wurde nichts dazu gefunden.';
$string['noquestions'] = 'Keine Frage des letzten Versuchs war eindeutig falsch beantwortet.';
$string['notactive'] = 'Aus';
$string['notallowed'] = 'Die Administration erlaubt dieses Rezept nicht.';
$string['note'] = 'Hinweis zur KI';
$string['note:add'] = 'Angeben, dass KI den Entwurf erstellt hat';
$string['note:text'] = 'Mit KI entworfen und von einer Lehrperson geprüft.';
$string['note_help'] = 'Fügt einen Satz hinzu, damit Lesende wissen, wie der Text entstanden ist.';
$string['off'] = 'KI für Lehrende ist hier ausgeschaltet, deshalb bereitet dieses Rezept nichts vor.';
$string['on'] = 'Ein';
$string['opentopic'] = 'Thema öffnen';
$string['outdated:reply'] = 'Jemand hat inzwischen geantwortet. Sehen Sie sich zuerst das Thema an.';
$string['outdated:sheet'] = 'Die Bewertung liegt nicht mehr unter Ihrer Grenze.';
$string['ownerleft'] = 'Dieses Rezept wurde ausgeschaltet, weil die Person, die es eingeschaltet hatte, in diesem Kurs keine Rezepte mehr nutzen kann.';
$string['paused'] = 'Alle Rezepte pausieren';
$string['paused_desc'] = 'Kein Rezept tut irgendwo auf der Website etwas. Fertige Entwürfe bleiben, und Lehrende können sie weiterhin veröffentlichen oder senden.';
$string['pausednow'] = 'Die Administration hat alle Rezepte auf dieser Website pausiert.';
$string['pluginname'] = 'Ablaufrezepte';
$string['preview'] = 'Vorschau';
$string['preview:about'] = 'Die Vorschau nutzt dieselbe Suche wie das Rezept. Nichts wird vorbereitet oder gesendet. Die nächste Woche kann anders aussehen.';
$string['preview:busiest'] = 'Höchstzahl an einem Tag: {$a}.';
$string['preview:count'] = 'In den letzten sieben Tagen: {$a}';
$string['preview:more'] = 'Und {$a} weitere.';
$string['preview:toomany'] = 'Ihre Grenze ist {$a}, also hätten einige bis zum nächsten Tag gewartet.';
$string['privacy:item'] = 'Was Rezepte gefunden und vorbereitet haben';
$string['privacy:item:content'] = 'Der Entwurf oder das Lernblatt';
$string['privacy:item:doneby'] = 'Lehrperson, die es veröffentlicht, gesendet oder verworfen hat';
$string['privacy:item:label'] = 'Thema im Forum oder Name des Tests';
$string['privacy:item:timecreated'] = 'Wann es gefunden wurde';
$string['privacy:item:userid'] = 'Lernende Person, um die es geht';
$string['privacy:rule'] = 'Rezepte, die in einem Kurs eingeschaltet wurden';
$string['privacy:rule:timeactive'] = 'Wann es eingeschaltet wurde';
$string['privacy:rule:userid'] = 'Wer es eingeschaltet hat';
$string['privateai_workflows:manage'] = 'Ablaufrezepte nutzen';
$string['recipe:copy'] = 'Kopierte Kurse prüfen';
$string['recipe:reply'] = 'Auf unbeantwortete Fragen antworten';
$string['recipe:sheet'] = 'Lernblatt nach schwachem Test';
$string['recipes'] = 'Ablaufrezepte';
$string['release:reply'] = 'Antwort veröffentlichen';
$string['release:sheet'] = 'An die lernende Person senden';
$string['released:reply'] = 'Die Antwort wurde veröffentlicht.';
$string['released:sheet'] = 'Das Lernblatt wurde gesendet.';
$string['reply:subject'] = 'Re: {$a}';
$string['review:reply'] = 'Antwort prüfen';
$string['review:sheet'] = 'Lernblatt prüfen';
$string['sentence:copy'] = 'Wenn aus diesem Kurs ein neuer erstellt wird, wird die Kopie geprüft. Höchstens <strong>{$a->limit}</strong> pro Tag.';
$string['sentence:reply'] = 'Wenn ein Thema von Lernenden nach <strong>{$a->hours} Stunden</strong> keine Antwort hat, wird ein Entwurf vorbereitet. Höchstens <strong>{$a->limit}</strong> pro Tag.';
$string['sentence:sheet'] = 'Wenn die Bewertung in <strong>{$a->quiz}</strong> unter <strong>{$a->percent} %</strong> liegt, wird ein Lernblatt vorbereitet. Höchstens <strong>{$a->limit}</strong> pro Tag.';
$string['setup'] = 'Einrichten';
$string['setupname'] = 'Einrichten: {$a}';
$string['setuprecipe'] = 'Einrichten';
$string['sheet'] = 'Lernblatt';
$string['sheet:intro'] = 'Ihre Lehrperson hat Ihnen dies als Lernhilfe gesendet. Nur Sie und die Lehrenden dieses Kurses können es lesen.';
$string['sheet:points'] = 'Kernpunkte';
$string['sheet:practice'] = 'Zum Nachdenken';
$string['sheet:sources'] = 'Weiterlesen';
$string['sheet:terms'] = 'Begriffe';
$string['sheet:title'] = 'Lernblatt: {$a}';
$string['somebody'] = 'Jemand, der nicht mehr hier ist';
$string['state:dismissed'] = 'Verworfen';
$string['state:done_copy'] = 'Geprüft';
$string['state:done_reply'] = 'Veröffentlicht';
$string['state:done_sheet'] = 'Gesendet';
$string['state:dropped'] = 'Nicht mehr nötig';
$string['state:failed'] = 'Fehlgeschlagen';
$string['state:ready'] = 'Wartet auf Sie';
$string['switchedoff'] = 'Das Rezept ist aus. Fertige Entwürfe bleiben.';
$string['switchedon'] = 'Das Rezept ist ein. Es berücksichtigt nur, was ab jetzt passiert.';
$string['switchedonby'] = 'Eingeschaltet von {$a}.';
$string['switchoff'] = 'Ausschalten';
$string['switchoffname'] = 'Ausschalten: {$a}';
$string['switchon'] = 'Speichern und einschalten';
$string['task:prepare'] = 'Entwürfe eines Ablaufrezepts vorbereiten';
$string['task:watch'] = 'Arbeit für die Ablaufrezepte suchen';
$string['unsupported'] = 'Diese Zahlen stehen nicht im Material: {$a}. Prüfen Sie sie.';
$string['warning:reply'] = 'KI kann sich irren, und Lernende halten Ihre Antwort für Ihre eigene. Oft gibt sie eine Regel richtig wieder und sagt dann das Falsche darüber, was daraus folgt. Vergleichen Sie jeden Entwurf mit dem Material, bevor Sie ihn veröffentlichen.';
$string['warning:sheet'] = 'Eine niedrige Bewertung kann viele Gründe haben, und KI kennt keinen davon. Entscheiden Sie für jede Person, ob ein Blatt hilft. KI kann sich irren, lesen Sie das Blatt also zuerst. Lernende merken, dass Sie ihr Ergebnis kennen, warten Sie deshalb, bis sie es auch sehen dürfen.';
