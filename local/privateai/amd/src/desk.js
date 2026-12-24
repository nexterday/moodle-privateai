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
 * The desk: opens explanations of course totals, passes questions to the assistant and keeps the chosen view.
 *
 * @module     local_privateai/desk
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {setUserPreference} from 'core_user/repository';

/**
 * Load a part of the page.
 *
 * @param {HTMLElement} target Where to show it.
 * @param {String} name Name of the fragment.
 * @param {Number} contextid System context.
 * @param {Object} args Arguments.
 */
const load = async(target, name, contextid, args = {}) => {
    const pending = new Pending('local_privateai/desk:' + name);
    try {
        const [html, js] = await new Promise((resolve, reject) => {
            Fragment.loadFragment('local_privateai', name, contextid, args).then((...parts) => resolve(parts)).catch(reject);
        });
        await Templates.replaceNodeContents(target, html, js);
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Pass a question to the assistant on the same page.
 *
 * @param {HTMLElement} area Area of the desk.
 * @param {String} question Question.
 */
const ask = (area, question) => {
    const chat = area.closest('[data-region="local-privateai-chat"]')
        || document.querySelector('.local-privateai-chat-fullpage');
    const input = chat.querySelector('[data-region="input"]');
    input.value = question;
    input.focus();
    chat.querySelector('[data-region="form"]').requestSubmit();
};

/**
 * Show or hide how a course total comes about.
 *
 * @param {HTMLElement} button Name of the course.
 * @param {Number} contextid System context.
 */
const toggleGrade = async(button, contextid) => {
    const target = button.parentElement.querySelector('[data-region="desk-grade"]');
    const open = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
    target.hidden = !open;
    if (open && !target.childElementCount) {
        await load(target, 'gradecard', contextid, {courseid: button.dataset.courseid});
    }
};

/**
 * Keep a choice and show the desk again.
 *
 * @param {HTMLElement} area Area of the desk.
 * @param {HTMLInputElement} box Switch.
 * @param {Number} contextid System context.
 */
const setView = async(area, box, contextid) => {
    const name = box.dataset.preference;
    try {
        await setUserPreference(name, box.checked ? 1 : 0);
    } catch (error) {
        Notification.exception(error);
        return;
    }
    await load(area.querySelector('[data-region="desk-content"]') || area, 'desk', contextid);
    const again = area.querySelector('[data-preference="' + name + '"]');
    if (again) {
        again.closest('details').open = true;
        again.focus();
    }
};

/**
 * Start the desk.
 *
 * @param {String|HTMLElement} target Area, or a selector.
 * @param {Number} contextid System context.
 */
export const init = (target, contextid) => {
    const area = typeof target === 'string' ? document.querySelector(target) : target;
    area.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action]');
        if (button?.dataset.action === 'desk-ask') {
            ask(area, button.dataset.question);
        } else if (button?.dataset.action === 'desk-grade') {
            toggleGrade(button, contextid);
        }
    });
    area.addEventListener('change', (e) => {
        if (e.target.dataset.preference) {
            setView(area, e.target, contextid);
        }
    });
};

/**
 * Load the desk above a chat panel, once.
 *
 * @param {HTMLElement} chat Panel.
 */
export const loadInto = async(chat) => {
    const area = chat.querySelector('[data-region="desk-area"]');
    if (!area) {
        return;
    }
    const contextid = parseInt(area.dataset.contextid, 10);
    init(area, contextid);
    // A question needs the room.
    chat.querySelector('[data-region="form"]').addEventListener('submit', () => {
        area.open = false;
    });
    await load(area.querySelector('[data-region="desk-content"]'), 'desk', contextid);
};
