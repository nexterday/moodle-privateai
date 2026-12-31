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
 * Sends a question to the teachers when an answer of the assistant did not help.
 *
 * @module     local_privateai/ask_teacher
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getStrings} from 'core/str';
import {requireSession} from 'local_privateai/session';

/** @type {Number} For ids of text fields. */
let counter = 0;

/**
 * Show what happened, with a link to the page where the answer will be.
 *
 * @param {HTMLElement} area Where the button was.
 * @param {String} text Text.
 * @param {String} linktext Text of the link.
 * @param {String} url Address.
 */
const showSent = (area, text, linktext, url) => {
    const note = document.createElement('p');
    note.setAttribute('role', 'status');
    note.className = 'mt-2 mb-0';
    note.textContent = text + ' ';
    const link = document.createElement('a');
    link.href = url;
    link.textContent = linktext;
    note.appendChild(link);
    area.replaceChildren(note);
};

/**
 * Open the form. Nothing is sent before the learner confirms the text.
 *
 * @param {HTMLElement} area Where the button is.
 * @param {HTMLButtonElement} button Button.
 * @param {Number} courseid Course.
 * @param {String} question Question.
 * @param {String[]} texts Texts for a sent question.
 */
const openForm = async(area, button, courseid, question, texts) => {
    const pending = new Pending('local_privateai/ask_teacher:open');
    // At once, else a double click opens two forms.
    button.disabled = true;
    try {
        const data = {id: 'lpai-ask-' + (++counter), question};
        const {html, js} = await Templates.renderForPromise('local_privateai/ask_teacher', data);
        button.hidden = true;
        await Templates.appendNodeContents(area, html, js);
    } catch (error) {
        Notification.exception(error);
        pending.resolve();
        return;
    } finally {
        button.disabled = false;
    }
    const form = area.querySelector('[data-region="ask-teacher-form"]');
    const field = form.querySelector('textarea');
    const problem = form.querySelector('[data-region="ask-teacher-error"]');
    form.querySelector('[data-action="ask-teacher-cancel"]').addEventListener('click', () => {
        form.remove();
        button.hidden = false;
        button.focus();
    });
    form.addEventListener('submit', async(e) => {
        e.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled) {
            return;
        }
        submit.disabled = true;
        problem.hidden = true;
        const sending = new Pending('local_privateai/ask_teacher:send');
        try {
            await requireSession();
            const result = await Ajax.call([{methodname: 'local_privateai_ask_teacher',
                args: {courseid, question: field.value.trim()}}])[0];
            showSent(area, texts[1], texts[2], result.url);
        } catch (error) {
            problem.textContent = error.message;
            problem.hidden = false;
            submit.disabled = false;
        } finally {
            sending.resolve();
        }
    });
    field.focus();
    pending.resolve();
};

/**
 * Add the button under an answer.
 *
 * @param {HTMLElement} wrapper Message.
 * @param {Number} courseid Course.
 * @param {String} question Question of the learner.
 */
export const addButton = async(wrapper, courseid, question) => {
    const texts = await getStrings(['asked:button', 'asked:sent', 'asked:title']
        .map((key) => ({key, component: 'local_privateai'})));
    const area = document.createElement('div');
    const button = document.createElement('button');
    button.type = 'button';
    // Under every answer, because one that did not help can have sources too.
    button.className = 'btn btn-outline-secondary btn-sm mt-2';
    button.textContent = texts[0];
    button.addEventListener('click', () => openForm(area, button, courseid, question, texts));
    area.appendChild(button);
    wrapper.appendChild(area);
};
