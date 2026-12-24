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
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about'] = 'Andere Programme Ihrer Einrichtung, etwa eine Bibliothekssuche oder ein Forschungsskript, können den KI-Server dieser Website nutzen. Sie sprechen die Schnittstelle von OpenAI, erhalten je einen Schlüssel und bleiben in den Grenzen, die Sie setzen. Datenschutzfilter, KI-Pause und Nutzungsbericht von Private AI gelten auch für sie. Namen von Personen erkennt der Filter hier nicht, nur E-Mail-Adressen, Telefonnummern und die ID-Formate, die Sie eingestellt haben.';
$string['client:about'] = 'Lässt andere Programme der Einrichtung den KI-Server nutzen, mit Schlüsseln und Tagesgrenzen.';
$string['close'] = 'Gateway ausschalten';
$string['closed'] = 'Das Gateway ist ausgeschaltet. Jetzt funktioniert kein Schlüssel.';
$string['confirm:delete'] = 'Schlüssel von "{$a}" und seine Zahlen löschen? Das Programm erhält keine Antworten mehr. Das kann nicht rückgängig gemacht werden.';
$string['confirm:renew'] = 'Schlüssel von "{$a}" ersetzen? Der alte Schlüssel funktioniert sofort nicht mehr, und das Programm braucht den neuen.';
$string['connect'] = 'Was ein Programm braucht';
$string['connect:about'] = 'Programme nennen diese Modelle, und Private AI entscheidet, welches Modell antwortet. Sie können es auf der Seite Plugins ändern, ohne dass sich in den Programmen etwas ändert. Bilder, Ton und Dateien werden nicht angenommen.';
$string['connect:address'] = 'Adresse';
$string['connect:chat'] = 'Modell für Texte';
$string['connect:embed'] = 'Modell für Vektoren';
$string['delete'] = 'Löschen';
$string['deleted'] = '"{$a}" wurde gelöscht.';
$string['error:addresses'] = 'Das ist keine Adresse und kein Bereich: {$a}';
$string['error:nothing'] = 'Erlauben Sie Texte, Vektoren oder beides.';
$string['error:number'] = 'Geben Sie eine Zahl zwischen 0 und 2.000.000.000 ein.';
$string['event:key_changed'] = 'Gateway-Schlüssel geändert';
$string['key:add'] = 'Schlüssel hinzufügen';
$string['key:addresses'] = 'Erlaubte Adressen';
$string['key:addresses_help'] = 'Adressen oder Bereiche der Computer, die diesen Schlüssel nutzen dürfen, je eine pro Zeile, zum Beispiel 10.1.2.3 oder 10.1.0.0/16. Leer erlaubt jede Adresse. Ist das gesetzt, nützt ein verlorener Schlüssel anderswo nichts.';
$string['key:dailyrequests'] = 'Anfragen pro Tag';
$string['key:dailyrequests_help'] = 'Nach dieser Zahl muss das Programm bis Mitternacht warten, in der Zeitzone des Servers. 0 bedeutet keine Grenze.';
$string['key:dailytokens'] = 'Tokens pro Tag';
$string['key:dailytokens_help'] = 'Ein Token ist etwa drei Viertel eines englischen Wortes. Fragen und Antworten zählen. Die Zahl ist erst nach einer Antwort bekannt, daher können die letzten Anfragen eines Tages etwas darüber liegen. 0 bedeutet keine Grenze.';
$string['key:edit'] = 'Schlüssel ändern';
$string['key:enabled'] = 'Aktiv';
$string['key:limits'] = 'Grenzen';
$string['key:maychat'] = 'Darf Texte anfragen';
$string['key:mayembed'] = 'Darf Vektoren anfragen';
$string['key:mayembed_help'] = 'Vektoren machen aus einem Text Zahlen, damit ein Programm nach der Bedeutung suchen kann.';
$string['key:name'] = 'Programm';
$string['key:name_help'] = 'Nennen Sie das Programm und wer dafür verantwortlich ist, zum Beispiel "Bibliothekssuche, Infoschalter". Verwenden Sie nicht den Namen von Lernenden.';
$string['key:parallel'] = 'Anfragen zur gleichen Zeit';
$string['key:parallel_help'] = 'Jede wartende Anfrage belegt einen Prozess dieses Webservers, der dann den Menschen in Moodle fehlt. Wählen Sie eine niedrige Zahl.';
$string['key:restsinexams'] = 'Während einer Prüfungssperre ruhen';
$string['key:restsinexams_help'] = 'Solange eine Prüfungssperre gilt, erhalten Programme mit diesem Schlüssel keine Antworten. Schalten Sie das aus, könnten Lernende das Modell während einer Prüfung über dieses Programm erreichen.';
$string['key:safety'] = 'Sicherheit';
$string['key:state'] = 'Zustand';
$string['key:timeexpires'] = 'Gültig bis';
$string['keys'] = 'Schlüssel';
$string['keys:anywhere'] = 'funktioniert von jeder Adresse';
$string['keys:inexams'] = 'funktioniert auch während einer Prüfungssperre';
$string['keys:month'] = 'Anfragen in 30 Tagen';
$string['keys:none'] = 'Es gibt noch keine Schlüssel. Erstellen Sie für jedes Programm einen eigenen, damit Sie jedes einzeln sehen und stoppen können.';
$string['keys:refused'] = 'Abgelehnt in 30 Tagen';
$string['keys:today'] = 'Anfragen heute';
$string['keys:tokens'] = 'Tokens in 30 Tagen';
$string['keys:until'] = 'bis {$a}';
$string['newkey'] = 'Kopieren Sie den neuen Schlüssel jetzt';
$string['newkey:about'] = 'Er wird nur einmal angezeigt und kann nicht noch einmal gelesen werden, weil diese Website keine Kopie behält. Senden Sie ihn auf einem sicheren Weg, nicht per E-Mail.';
$string['newkey:label'] = 'Neuer Schlüssel';
$string['open'] = 'Gateway einschalten';
$string['opened'] = 'Das Gateway ist eingeschaltet.';
$string['pluginname'] = 'Campus-Gateway';
$string['privacy:key'] = 'Schlüssel von Programmen. Keine Anfrage ist mit einer Person verknüpft, und kein Text einer Anfrage wird gespeichert.';
$string['privacy:key:name'] = 'Name des Programms, der den Namen einer verantwortlichen Person enthalten kann';
$string['privacy:key:timemodified'] = 'Wann der Schlüssel zuletzt geändert wurde';
$string['privacy:key:usermodified'] = 'Wer den Schlüssel zuletzt geändert hat';
$string['privacy:local_privateai'] = 'Anfragen gehen ohne eine Person über den Hub von Private AI an den KI-Server.';
$string['privateai_gateway:manage'] = 'Campus-Gateway und seine Schlüssel verwalten';
$string['renew'] = 'Ersetzen';
$string['state:closed'] = 'Das Gateway ist ausgeschaltet';
$string['state:expired'] = 'Abgelaufen';
$string['state:off'] = 'Ausgeschaltet';
$string['state:on'] = 'Aktiv';
$string['state:open'] = 'Das Gateway ist eingeschaltet';
$string['task:cleanup'] = 'Alte Zahlen des Campus-Gateways löschen';
$string['warning:insecure'] = 'Diese Website nutzt kein HTTPS. Schlüssel und Texte wären unterwegs ungeschützt und für andere lesbar. Richten Sie HTTPS ein, bevor Sie einen Schlüssel ausgeben.';
$string['warning:open'] = 'Wer einen Schlüssel hat, kann das Modell alles fragen, von überall, wo der Schlüssel erlaubt ist. Diese Website sieht das Programm und nie die Person: Grenzen pro Person, Kurseinstellungen und die Sperre während eines Tests gelten nicht. Geben Sie Schlüssel an Programme mit einer verantwortlichen Person, nie an Lernende.';
