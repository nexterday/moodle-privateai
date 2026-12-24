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
 * Asks the model for something while the teacher waits, and shows it.
 *
 * @module     block_privateai/assist
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';

let started = false;

/**
 * Call a service. A small server needs a while, so there is no limit here.
 *
 * @param {String} methodname Service.
 * @param {Object} args Arguments.
 * @return {Promise<Object>}
 */
const request = (methodname, args) => Ajax.call([{methodname, args, timeout: 0}])[0];

/**
 * Show what a service returned in a template.
 *
 * @param {HTMLElement} root Part of the page.
 * @param {HTMLElement} button Button that was chosen.
 */
const show = async(root, button) => {
    const answer = await request(button.dataset.method, JSON.parse(button.dataset.args));
    const context = {...answer, iscut: answer.read < answer.total};
    ['points', 'disagreements', 'open', 'good', 'improve', 'rest'].forEach((part) => {
        context[`has${part}`] = Boolean(answer[part]?.length);
    });
    const {html, js} = await Templates.renderForPromise(button.dataset.template, context);
    await Templates.replaceNodeContents(root.querySelector('[data-region="result"]'), html, js);
};

/**
 * Fill the form of an exit ticket.
 *
 * @param {HTMLElement} root Part of the page.
 * @param {HTMLElement} button Button that was chosen.
 */
const draft = async(root, button) => {
    const {questions} = await request('block_privateai_draft_ticket', {
        courseid: Number(button.dataset.courseid),
        cmid: Number(root.querySelector('[data-region="material"]').value),
        topic: root.querySelector('[data-region="topic"]').value,
    });
    const form = root.closest('form');
    questions.forEach((question, i) => {
        form.elements[`text[${i}]`].value = question.text;
        form.elements[`right[${i}]`].value = question.right;
        for (let j = 0; form.elements[`option[${i}][${j}]`]; j++) {
            form.elements[`option[${i}][${j}]`].value = question.options[j] ?? '';
        }
    });
};

/**
 * React to a button.
 *
 * @param {Event} e Click.
 */
const click = async(e) => {
    const button = e.target.closest('[data-action="lpaib-assist"], [data-action="lpaib-draft"]');
    const root = button?.closest('[data-region="lpaib-assist"]');
    if (!root || root.hasAttribute('aria-busy')) {
        return;
    }
    const pending = new Pending('block_privateai/assist:work');
    const isdraft = button.dataset.action === 'lpaib-draft';
    const status = root.querySelector('[data-region="status"]');
    const problem = root.querySelector('[data-region="problem"]');
    root.setAttribute('aria-busy', 'true');
    problem.hidden = true;
    try {
        status.textContent = await getString('working', 'block_privateai');
        await (isdraft ? draft : show)(root, button);
        status.textContent = await getString(isdraft ? 'draft:ready' : 'ready', 'block_privateai');
    } catch (error) {
        status.textContent = '';
        problem.textContent = error.message;
        problem.hidden = false;
    } finally {
        root.removeAttribute('aria-busy');
        pending.resolve();
    }
};

/**
 * Start.
 */
export const init = () => {
    if (!started) {
        started = true;
        document.addEventListener('click', click);
    }
};
