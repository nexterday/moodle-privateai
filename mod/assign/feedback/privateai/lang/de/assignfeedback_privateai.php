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
 * German language strings for assignfeedback_privateai.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowhints'] = 'Hinweise vor der Abgabe erlauben';
$string['allowhints_help'] = 'Lehrende können Lernende Hinweise zu einem Entwurf anfordern lassen, Aufgabe für Aufgabe. Jede Anforderung fragt das Modell einmal für jedes Kriterium der Bewertungsrubrik oder Bewertungsrichtlinie.';
$string['batch:label'] = 'Feedback entwerfen';
$string['batch:question'] = 'Für die ausgewählten Abgaben Feedback entwerfen lassen? Das läuft im Hintergrund. Sie erhalten eine Nachricht, wenn es fertig ist. Lernende sehen nichts, bis Sie einen Entwurf geprüft und als Ihr Feedback gespeichert haben.';
$string['batch:start'] = 'Feedback entwerfen';
$string['batch:title'] = 'Feedback entwerfen';
$string['card:again'] = 'Erneut entwerfen';
$string['card:approved'] = 'Im Feedback verwendet';
$string['card:draft'] = 'Entwurf';
$string['card:evidence'] = 'Aus der Arbeit';
$string['card:incomplete'] = 'Nur ein Teil der Arbeit konnte gelesen werden. Bitte sehen Sie sich den Rest selbst an.';
$string['card:outdated'] = 'Die Arbeit wurde seither geändert';
$string['card:suggestion'] = 'Vorschlag:';
$string['card:use'] = 'Diesen Entwurf verwenden';
$string['client:about'] = 'Entwirft Feedback für Bewertende von Aufgaben sowie Bewertungsrubriken und Bewertungsrichtlinien.';
$string['default'] = 'Standardmäßig aktiviert';
$string['default_help'] = 'Wenn gesetzt, wird entworfenes Feedback in allen neuen Aufgaben angeboten.';
$string['enabled'] = 'Von Private AI entworfenes Feedback';
$string['enabled_help'] = 'Wenn aktiviert, können Bewertende Feedback zu jedem Kriterium entwerfen lassen. Ein Entwurf ist ein Vorschlag für die bewertende Person. Lernende sehen nur, was diese geprüft und gespeichert hat.';
$string['error:empty'] = 'In dieser Abgabe ist kein Text zum Lesen.';
$string['error:formexists'] = 'Diese Aufgabe hat bereits ein Formular dieser Art. Es wurde nicht geändert.';
$string['error:hintslate'] = 'Der KI-Server war einen ganzen Tag lang nicht frei.';
$string['error:hintsoff'] = 'Diese Aufgabe bietet keine Hinweise an.';
$string['error:logclosed'] = 'Die Abgabe ist geschlossen, deshalb kann diese Liste nicht mehr geändert werden.';
$string['error:logfull'] = 'Sie haben die Höchstzahl der Einträge für eine Aufgabe erreicht.';
$string['error:lognotasked'] = 'Diese Aufgabe fragt nicht, wie Sie KI genutzt haben.';
$string['error:longnotes'] = 'Die Notizen sind zu lang. Möglich sind höchstens {$a} Zeichen.';
$string['error:noanswer'] = 'Das Modell hat keine brauchbare Antwort geliefert. Bitte versuchen Sie es erneut.';
$string['error:nocriterion'] = 'Dieses Kriterium gibt es nicht mehr. Bitte laden Sie die Seite neu.';
$string['error:nonotes'] = 'Bitte schreiben Sie zuerst ein paar Notizen.';
$string['error:nosubmission'] = 'Noch nichts abgegeben, deshalb gibt es nichts zu entwerfen.';
$string['error:notenabled'] = 'Entworfenes Feedback ist in dieser Aufgabe nicht eingeschaltet.';
$string['error:notyourlearner'] = 'Sie bewerten diese lernende Person nicht.';
$string['error:off'] = 'Private AI steht Lehrenden hier nicht zur Verfügung.';
$string['error:resting'] = '{$a}';
$string['error:scanpending'] = 'Die gescannten Seiten werden noch gelesen. Bitte versuchen Sie es später erneut.';
$string['error:unreadable'] = 'Die Dateien in dieser Abgabe enthalten keinen lesbaren Text.';
$string['event:draftapproved'] = 'Feedback-Entwurf verwendet';
$string['event:draftcreated'] = 'Feedback entworfen';
$string['event:gradingformdrafted'] = 'Bewertungsformular entworfen';
$string['event:hintsrequested'] = 'Hinweise zu einem Entwurf angefordert';
$string['event:logentrycreated'] = 'Eintrag zur KI-Nutzung hinzugefügt';
$string['event:logentrydeleted'] = 'Eintrag zur KI-Nutzung entfernt';
$string['fill:done'] = 'Der Entwurf für "{$a}" steht im Formular. Prüfen Sie ihn, ändern Sie, was Sie möchten, und speichern Sie dann.';
$string['fill:nofield'] = 'Für diesen Text gibt es kein Feld, weil Feedback als Kommentar in dieser Aufgabe ausgeschaltet ist. Sie können den Text kopieren.';
$string['form:criteria'] = 'Anzahl der Kriterien';
$string['form:done'] = 'Hier ist ein Entwurf. Prüfen Sie jede Zeile und speichern Sie ihn dann, damit er verwendet werden kann.';
$string['form:intro'] = 'Der Entwurf wird aus der Beschreibung der Aufgabe und Ihren Notizen geschrieben. Er öffnet sich im üblichen Editor, wo Sie alles ändern können, bevor jemand damit bewertet wird.';
$string['form:levels'] = 'Stufen pro Kriterium';
$string['form:notes'] = 'Was Ihnen wichtig ist';
$string['form:notes_help'] = 'Zum Beispiel, was Sie unterrichtet haben, was Lernende zeigen sollen, oder Kriterien, die Sie auf jeden Fall haben möchten.';
$string['form:offer_guide'] = 'Sie können mit einer Bewertungsrichtlinie beginnen, die aus der Beschreibung der Aufgabe entworfen wird.';
$string['form:offer_rubric'] = 'Sie können mit einer Bewertungsrubrik beginnen, die aus der Beschreibung der Aufgabe entworfen wird.';
$string['form:start'] = 'Entwurf schreiben';
$string['form:title_guide'] = 'Bewertungsrichtlinie entwerfen';
$string['form:title_rubric'] = 'Bewertungsrubrik entwerfen';
$string['guidance'] = 'Notizen für entworfenes Feedback';
$string['guidance_help'] = 'Was eine gute Antwort enthält, typische Fehler oder der Ton, den Sie mögen. Wird nur zum Entwerfen von Feedback verwendet. Lernende sehen diese Notizen nie.';
$string['hints'] = 'Hinweise zu Ihrem Entwurf';
$string['hints:ask'] = 'Hinweise holen';
$string['hints:choose'] = 'Sie können jeden Hinweis markieren oder ihn so lassen. Was Sie ändern möchten, kommt auf Ihre Liste für diesen Entwurf. Nur Sie sehen Ihre Markierungen und Ihre Liste, Ihre Lehrenden nicht.';
$string['hints:closed'] = 'Für diese Aufgabe können Sie keine Hinweise mehr anfordern.';
$string['hints:days'] = 'Hinweise: bis';
$string['hints:days_help'] = 'Danach können Lernende nicht mehr fragen. Verlängerungen für einzelne Lernende zählen. Ohne Fälligkeitsdatum enden die Hinweise, wenn die Abgabe schließt.';
$string['hints:daysbefore'] = 'Tage vor dem Fälligkeitsdatum: {$a}';
$string['hints:done'] = 'Erledigt';
$string['hints:failed'] = 'Es hat diesmal nicht geklappt, und der Versuch zählt nicht.';
$string['hints:fine'] = 'Nichts gefunden. Es kann trotzdem Fehler geben.';
$string['hints:incomplete'] = 'Ein Teil Ihres Entwurfs konnte nicht gelesen werden, zum Beispiel ein Bild, oder er war zu lang.';
$string['hints:intro'] = 'Eine KI liest den Entwurf, den Sie in dieser Aufgabe gespeichert haben, und zeigt, wo etwas fehlen könnte. Sie entscheiden, was Sie ändern.';
$string['hints:left'] = 'Verbleibende Versuche: {$a}.';
$string['hints:list'] = 'Ihre Liste für diesen Entwurf';
$string['hints:log'] = 'Ihre Lehrperson fragt, wie Sie KI genutzt haben. Ergänzen Sie, dass Sie diese Hinweise genutzt haben:';
$string['hints:look'] = 'Sehen Sie sich diese Stelle noch einmal an:';
$string['hints:nodraft'] = 'Speichern Sie zuerst einen Entwurf in der Aufgabe.';
$string['hints:noform'] = 'Hinweise vor der Abgabe sind eingeschaltet, aber Lernende sehen sie noch nicht. Sie brauchen eine Bewertungsrubrik oder Bewertungsrichtlinie, die verwendbar ist.';
$string['hints:nonleft'] = 'Sie haben alle Versuche verbraucht.';
$string['hints:notshared'] = 'Ihre Lehrenden sehen, wie oft Sie Hinweise genutzt haben, aber nicht die Hinweise.';
$string['hints:of'] = 'Hinweise vom {$a}';
$string['hints:offer'] = 'Sie können Hinweise zu Ihrem Entwurf erhalten, bevor Sie ihn abgeben.';
$string['hints:open'] = 'Hinweise zu Ihrem Entwurf';
$string['hints:outdated'] = 'Sie haben Ihren Entwurf seither geändert.';
$string['hints:quiz'] = 'Sie haben in diesem Kurs einen offenen Testversuch. Nach der Abgabe können Sie Hinweise anfordern.';
$string['hints:reload'] = 'Erneut nachsehen';
$string['hints:setting'] = 'Hinweise vor der Abgabe';
$string['hints:setting_help'] = 'Lernende können eine KI um Hinweise zu ihrem Entwurf bitten. Sie sehen für jedes Kriterium Ihrer Bewertungsrubrik oder Bewertungsrichtlinie, wo etwas fehlen könnte, aber keine Punkte und keinen Text zum Kopieren. Dafür brauchen Sie eine Bewertungsrubrik oder Bewertungsrichtlinie. Lernende sehen die Namen der Kriterien, und Hinweise können zeigen, was die Kriterien verlangen, auch wenn Sie das Formular vor der Bewertung verbergen. Ihre Notizen für entworfenes Feedback und die Texte für Bewertende werden nicht verwendet.

Hinweise sind oft falsch. Sagen Sie Ihren Lernenden, dass gute Hinweise keine gute Bewertung bedeuten.';
$string['hints:shared'] = 'Ihre Lehrenden können diese Hinweise lesen und sehen, wie oft Sie sie genutzt haben.';
$string['hints:sharedsetting'] = 'Hinweise: Lehrende können sie lesen';
$string['hints:sharedsetting_help'] = 'Sie sehen immer, wie oft eine lernende Person Hinweise genutzt hat. Mit "Ja" können Sie auch die Hinweise lesen, und Lernende erfahren das, bevor sie fragen. Eine Änderung gilt nur für Hinweise, die danach angefordert werden.';
$string['hints:skip'] = 'Passt nicht';
$string['hints:take'] = 'Das ändere ich';
$string['hints:toend'] = 'Abgabe schließt';
$string['hints:tries'] = 'Hinweise: Anzahl der Versuche';
$string['hints:unsaid'] = 'Hier scheint etwas zu fehlen oder falsch zu sein. Vergleichen Sie Ihren Entwurf mit dem Kriterium.';
$string['hints:until'] = 'Sie können bis {$a} fragen.';
$string['hints:waiting'] = 'Ihr Entwurf wird gelesen. Das kann ein paar Minuten dauern, länger, wenn viele andere fragen. Sie erhalten eine Nachricht.';
$string['hints:warning'] = 'Hinweise können falsch sein. Sie können einen Fehler übersehen, und oft finden sie etwas an einem Teil, der schon gut ist. Gute Hinweise bedeuten keine gute Bewertung: Ihre Lehrperson beurteilt Ihre Arbeit, nicht die KI.';
$string['log'] = 'Wie ich KI genutzt habe';
$string['log:add'] = 'Hinzufügen';
$string['log:added'] = 'Hinzugefügt.';
$string['log:ask'] = 'Ihre Lehrperson fragt, wie Sie KI für diese Aufgabe genutzt haben.';
$string['log:back'] = 'Zurück zur Aufgabe';
$string['log:deleted'] = 'Entfernt.';
$string['log:intro'] = 'Sagen Sie in eigenen Worten, wo KI Ihnen geholfen hat. Ihre Lehrperson sieht diese Liste beim Bewerten Ihrer Arbeit. Nichts wird automatisch hinzugefügt, und Ihre Unterhaltungen mit dem Kursassistenten bleiben privat.';
$string['log:none'] = 'Sie haben noch nichts hinzugefügt. Wenn Sie keine KI genutzt haben, müssen Sie das nicht.';
$string['log:note'] = 'Was Sie damit gemacht haben';
$string['log:note_help'] = 'Zum Beispiel, was Sie gefragt haben, was Sie übernommen haben und was Sie selbst geändert oder geprüft haben.';
$string['log:open'] = 'Angeben, wie Sie KI genutzt haben (Einträge: {$a})';
$string['log:purpose'] = 'Wobei es geholfen hat';
$string['log:remove'] = 'Entfernen';
$string['log:tool'] = 'Werkzeug';
$string['log:tool_help'] = 'Zum Beispiel der Kursassistent, ein Chatbot oder ein Übersetzungs- oder Grammatikwerkzeug.';
$string['message:body'] = 'Die von Ihnen angeforderten Feedback-Entwürfe in "{$a}" sind fertig. Bitte prüfen Sie sie, bevor Sie sie als Ihr Feedback speichern.';
$string['message:failed'] = 'Abgaben ohne Entwurf: {$a}. Die Übersicht nennt den Grund.';
$string['message:hints'] = 'Hinweise zu Ihrem Entwurf für "{$a}"';
$string['message:hints_body'] = 'Die Hinweise zu Ihrem Entwurf für "{$a}" sind da. Sie können falsch sein, und gute Hinweise bedeuten keine gute Bewertung.';
$string['message:nohints'] = 'Keine Hinweise zu Ihrem Entwurf für "{$a}"';
$string['message:nohints_body'] = 'Die Hinweise zu Ihrem Entwurf für "{$a}" haben diesmal nicht geklappt. Der Versuch zählt nicht, Sie können also erneut fragen.';
$string['message:subject'] = 'Die Feedback-Entwürfe für "{$a}" sind fertig';
$string['messageprovider:draftsfinished'] = 'Feedback-Entwürfe sind fertig';
$string['messageprovider:hintsready'] = 'Hinweise zu Ihrem Entwurf sind da';
$string['notes:about'] = 'Schreiben Sie in wenigen Worten, was gut ist und was fehlt. Die KI macht daraus Sätze. Sie liest die Arbeit nicht und beurteilt sie nicht.';
$string['notes:check'] = 'Genau hinsehen: Das sagt vielleicht etwas anderes als Ihre Notiz';
$string['notes:compare'] = 'Vergleichen Sie jeden Satz mit Ihrer Notiz. Die KI kann etwas hinzufügen oder verdrehen, und nicht jeder Fehler ist markiert. Ändern Sie einen Satz, oder leeren Sie ihn, um ihn wegzulassen.';
$string['notes:done'] = 'Die Sätze stehen unten. Noch ist nichts gespeichert.';
$string['notes:empty'] = 'Es gibt keinen Satz für das Formular.';
$string['notes:for'] = 'Die Notizen betreffen';
$string['notes:label'] = 'Ihre Notizen';
$string['notes:missing'] = 'Zu diesen Notizen wurde nichts geschrieben:';
$string['notes:note'] = 'Ihre Notiz:';
$string['notes:title'] = 'Aus Notizen Feedback machen';
$string['notes:use'] = 'Ins Formular übernehmen';
$string['notes:used'] = 'Ihr Text für "{$a}" steht im Formular. Lesen Sie ihn noch einmal und speichern Sie dann.';
$string['notes:working'] = 'Sätze werden geschrieben…';
$string['notes:write'] = 'Sätze schreiben';
$string['overall'] = 'Gesamtfeedback';
$string['overview'] = 'Feedback-Entwürfe';
$string['overview:about'] = 'Entwürfe werden im Hintergrund erstellt, eine Abgabe nach der anderen. Sie finden sie neben jeder Arbeit, wenn Sie sie bewerten. Lernende sehen nichts, bis Sie einen Entwurf geprüft und als Ihr Feedback gespeichert haben.';
$string['overview:added'] = 'Zur Liste hinzugefügte Abgaben: {$a}. Sie erhalten eine Nachricht, wenn die Entwürfe fertig sind.';
$string['overview:all'] = 'Feedback für alle unbewerteten Abgaben entwerfen';
$string['overview:back'] = 'Zu den Abgaben';
$string['overview:cancel'] = 'Wartendes abbrechen';
$string['overview:cancelled'] = 'Die Liste ist jetzt leer. Fertige Entwürfe sind noch da.';
$string['overview:connections'] = 'Seite Verbindungen öffnen';
$string['overview:failed'] = 'Abgaben ohne Entwurf nach einem Fehler: {$a}';
$string['overview:nothing'] = 'Es gab nichts hinzuzufügen. Die Abgaben haben schon Entwürfe, warten oder wurden nicht abgegeben.';
$string['overview:ready'] = 'Abgaben mit Entwürfen: {$a}';
$string['overview:waiting'] = 'Wartende Abgaben: {$a}';
$string['panel:about'] = 'Vorschläge für Sie. Lernende sehen nur, was Sie übernehmen und speichern.';
$string['panel:done'] = 'Der Entwurf ist fertig. Das Feedback und die vorgeschlagenen Punkte können falsch sein, auch wenn sie sicher klingen. Lesen Sie die Arbeit und entscheiden Sie selbst.';
$string['panel:draftall'] = 'Feedback entwerfen';
$string['panel:draftallagain'] = 'Alles erneut entwerfen';
$string['panel:failed'] = 'Der Entwurf im Hintergrund hat nicht geklappt: {$a}';
$string['panel:hints'] = 'Vor der Abgabe genutzte Hinweise: {$a}';
$string['panel:log'] = 'Was die lernende Person zur KI-Nutzung sagt';
$string['panel:nolog'] = 'Keine Einträge.';
$string['panel:waiting'] = 'Diese Abgabe wartet auf einen Entwurf im Hintergrund.';
$string['panel:working'] = 'Arbeit wird gelesen und Feedback geschrieben: {$a->number} von {$a->total}…';
$string['pluginname'] = 'Feedback-Entwürfe mit Private AI';
$string['privacy:metadata:drafts'] = 'Für Bewertende entworfenes Feedback. Es wird nach 180 Tagen entfernt.';
$string['privacy:metadata:drafts:approvedby'] = 'Die bewertende Person, die den Entwurf verwendet hat';
$string['privacy:metadata:drafts:draft'] = 'Das entworfene Feedback';
$string['privacy:metadata:drafts:draftedby'] = 'Die bewertende Person, die den Entwurf angefordert hat';
$string['privacy:metadata:drafts:evidence'] = 'Wörter aus der Abgabe, auf die sich der Entwurf bezieht';
$string['privacy:metadata:drafts:status'] = 'Ob eine bewertende Person den Entwurf verwendet hat';
$string['privacy:metadata:drafts:suggestedlevel'] = 'Die vorgeschlagene Stufe der Bewertungsrubrik';
$string['privacy:metadata:drafts:suggestedscore'] = 'Die vorgeschlagenen Punkte in der Bewertungsrichtlinie';
$string['privacy:metadata:drafts:timeapproved'] = 'Wann der Entwurf verwendet wurde';
$string['privacy:metadata:drafts:timemodified'] = 'Wann der Entwurf erstellt wurde';
$string['privacy:metadata:hints'] = 'Hinweise, die Lernende zu einem Entwurf angefordert haben';
$string['privacy:metadata:hints:content'] = 'Die Hinweise, mit kurzen Stellen aus dem Entwurf';
$string['privacy:metadata:hints:marks'] = 'Welche Hinweise die lernende Person befolgen will, erledigt oder verworfen hat. Lehrende sehen das nicht.';
$string['privacy:metadata:hints:shared'] = 'Ob Lehrende die Hinweise lesen können';
$string['privacy:metadata:hints:timecreated'] = 'Wann die lernende Person gefragt hat';
$string['privacy:metadata:hub'] = 'Abgaben werden über Private AI an die Private AI Engine und die KI-Server der Website gesendet, ohne den Namen der lernenden Person.';
$string['privacy:metadata:learner'] = 'Die lernende Person';
$string['privacy:metadata:log'] = 'Was Lernende über ihre KI-Nutzung für eine Aufgabe angeben.';
$string['privacy:metadata:log:note'] = 'Was sie damit gemacht haben';
$string['privacy:metadata:log:purpose'] = 'Wobei es geholfen hat';
$string['privacy:metadata:log:timecreated'] = 'Wann der Eintrag hinzugefügt wurde';
$string['privacy:metadata:log:tool'] = 'Das genutzte Werkzeug';
$string['privacy:metadata:message'] = 'Bewertende erhalten eine Nachricht, wenn ihre Entwürfe fertig sind.';
$string['privacy:metadata:reqs'] = 'Abgaben, die im Hintergrund auf einen Entwurf warten.';
$string['privacy:metadata:reqs:requestedby'] = 'Die bewertende Person, die den Entwurf angefordert hat';
$string['privacy:metadata:reqs:status'] = 'Ob die Abgabe wartet oder der Entwurf fehlgeschlagen ist';
$string['privacy:metadata:reqs:timecreated'] = 'Wann die bewertende Person gefragt hat';
$string['privacy:you'] = 'Sie';
$string['privateai:draft'] = 'Feedback und Bewertungsformulare entwerfen lassen';
$string['purpose:code'] = 'Code schreiben oder prüfen';
$string['purpose:explain'] = 'Etwas verstehen';
$string['purpose:feedback'] = 'Feedback zu meinem Entwurf';
$string['purpose:ideas'] = 'Ideen finden';
$string['purpose:language'] = 'Rechtschreibung, Grammatik oder Übersetzung';
$string['purpose:other'] = 'Etwas anderes';
$string['purpose:sources'] = 'Quellen finden';
$string['purpose:text'] = 'Teile des Textes schreiben';
$string['suggestion:level'] = '{$a->text} ({$a->points} Punkte)';
$string['suggestion:points'] = '{$a->points} von {$a->max} Punkten';
$string['task:cleanup'] = 'Alte Feedback-Entwürfe entfernen';
$string['task:draftsubmission'] = 'Feedback für eine Abgabe entwerfen';
$string['task:givehints'] = 'Hinweise zu einem Entwurf schreiben';
$string['transparency'] = 'Lernende fragen, wie sie KI genutzt haben';
$string['transparency_help'] = 'Lernende können bis zum Ende der Abgabe auflisten, wo KI ihnen geholfen hat. Sie sehen die Liste beim Bewerten. Es sind die eigenen Angaben der Lernenden, keine Überprüfung.';
