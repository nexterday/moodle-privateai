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
 * A button under an answer to tell the teachers, without a name, that it was wrong.
 *
 * @module     local_privateai/report_answer
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getStrings} from 'core/str';

/**
 * Add the button under an answer. Learners read what happens before anything is sent.
 *
 * @param {HTMLElement} wrapper Message.
 * @param {Number} courseid Course.
 * @param {String} question Question of the learner.
 */
export const addButton = async(wrapper, courseid, question) => {
    const [label, title, body, send, sent, gone] = await getStrings(['report:button', 'report:title', 'report:body', 'report:send',
        'report:sent', 'report:gone'].map((key) => ({key, component: 'local_privateai'})));
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-outline-secondary btn-sm mt-2 me-1';
    button.textContent = label;
    button.addEventListener('click', async() => {
        try {
            await Notification.saveCancelPromise(title, body, send);
        } catch {
            button.focus();
            return;
        }
        const pending = new Pending('local_privateai/report_answer:send');
        try {
            const result = await Ajax.call([{methodname: 'local_privateai_report_answer', args: {courseid, question}}])[0];
            const note = document.createElement('p');
            note.setAttribute('role', 'status');
            note.className = 'mt-2 mb-0';
            note.textContent = result.reported ? sent : gone;
            button.replaceWith(note);
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    });
    wrapper.appendChild(button);
};
