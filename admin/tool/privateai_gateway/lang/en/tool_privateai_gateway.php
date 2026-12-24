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
 * English texts.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about'] = 'Other programs of your institution, such as a library search or a research script, can use the AI server of this site. They speak the interface of OpenAI, get a key each, and stay within the limits you set. The privacy filter, a pause of all AI and the usage report of Private AI apply to them as well. The filter does not recognise names of people here, only e-mail addresses, phone numbers and the id formats you have set.';
$string['client:about'] = 'Lets other programs of the institution use the AI server, with keys and daily limits.';
$string['close'] = 'Switch off the gateway';
$string['closed'] = 'The gateway is off. No key works now.';
$string['confirm:delete'] = 'Delete the key of "{$a}" and its numbers? The program gets no more answers. This cannot be undone.';
$string['confirm:renew'] = 'Replace the key of "{$a}"? The old key stops working at once, and the program needs the new one.';
$string['connect'] = 'What a program needs';
$string['connect:about'] = 'Programs name these models, and Private AI decides which model answers. You can change it on the page Plugins without any change in the programs. Pictures, sound and files are not accepted.';
$string['connect:address'] = 'Address';
$string['connect:chat'] = 'Model for texts';
$string['connect:embed'] = 'Model for vectors';
$string['delete'] = 'Delete';
$string['deleted'] = '"{$a}" was deleted.';
$string['error:addresses'] = 'This is not an address or a range: {$a}';
$string['error:nothing'] = 'Allow texts, vectors or both.';
$string['error:number'] = 'Enter a number between 0 and 2,000,000,000.';
$string['event:key_changed'] = 'Gateway key changed';
$string['key:add'] = 'Add a key';
$string['key:addresses'] = 'Allowed addresses';
$string['key:addresses_help'] = 'Addresses or ranges of the computers that may use this key, one per line, for example 10.1.2.3 or 10.1.0.0/16. Empty allows every address. A key that leaks is useless elsewhere when this is set.';
$string['key:dailyrequests'] = 'Requests per day';
$string['key:dailyrequests_help'] = 'After this number the program has to wait until midnight, in the time zone of the server. 0 means no limit.';
$string['key:dailytokens'] = 'Tokens per day';
$string['key:dailytokens_help'] = 'A token is about three quarters of an English word. Questions and answers count. The number is known only after an answer, so the last requests of a day can go a little over it. 0 means no limit.';
$string['key:edit'] = 'Change the key';
$string['key:enabled'] = 'Active';
$string['key:limits'] = 'Limits';
$string['key:maychat'] = 'May ask for texts';
$string['key:mayembed'] = 'May ask for vectors';
$string['key:mayembed_help'] = 'Vectors turn a text into numbers, so that a program can search by meaning.';
$string['key:name'] = 'Program';
$string['key:name_help'] = 'Name the program and who is responsible for it, for example "Library search, information desk". Do not use the name of a learner.';
$string['key:parallel'] = 'Requests at the same time';
$string['key:parallel_help'] = 'Every waiting request keeps a process of this web server busy, which people using Moodle then lack. Choose a low number.';
$string['key:restsinexams'] = 'Rest during an exam lockdown';
$string['key:restsinexams_help'] = 'While an exam lockdown is on, programs with this key get no answers. If you switch this off, learners could reach the model through that program during an exam.';
$string['key:safety'] = 'Safety';
$string['key:state'] = 'State';
$string['key:timeexpires'] = 'Valid until';
$string['keys'] = 'Keys';
$string['keys:anywhere'] = 'works from every address';
$string['keys:inexams'] = 'also works during an exam lockdown';
$string['keys:month'] = 'Requests in 30 days';
$string['keys:none'] = 'There are no keys yet. Make one for each program, so that you can see and stop each one alone.';
$string['keys:refused'] = 'Refused in 30 days';
$string['keys:today'] = 'Requests today';
$string['keys:tokens'] = 'Tokens in 30 days';
$string['keys:until'] = 'until {$a}';
$string['newkey'] = 'Copy the new key now';
$string['newkey:about'] = 'It is shown only once and cannot be read again, because this site keeps no copy. Send it over a safe way, not by e-mail.';
$string['newkey:label'] = 'New key';
$string['open'] = 'Switch on the gateway';
$string['opened'] = 'The gateway is on.';
$string['pluginname'] = 'Campus gateway';
$string['privacy:key'] = 'Keys of programs. No request is linked to a person, and no text of a request is stored.';
$string['privacy:key:name'] = 'Name of the program, which can hold the name of a responsible person';
$string['privacy:key:timemodified'] = 'When the key was changed last';
$string['privacy:key:usermodified'] = 'Who changed the key last';
$string['privacy:local_privateai'] = 'Requests go to the AI server through the Private AI hub, without a person.';
$string['privateai_gateway:manage'] = 'Manage the campus gateway and its keys';
$string['renew'] = 'Replace';
$string['state:closed'] = 'The gateway is off';
$string['state:expired'] = 'Expired';
$string['state:off'] = 'Switched off';
$string['state:on'] = 'Active';
$string['state:open'] = 'The gateway is on';
$string['task:cleanup'] = 'Remove old numbers of the campus gateway';
$string['warning:insecure'] = 'This site does not use HTTPS. Keys and texts would travel unprotected and anybody on the way could read them. Set up HTTPS before you hand out a key.';
$string['warning:open'] = 'Whoever has a key can ask the model anything, from anywhere the key is allowed. This site sees the program and never the person: limits per person, course settings and the lock during a quiz do not apply. Give keys to programs with a responsible person, never to learners.';
