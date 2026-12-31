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
 * Checkpoints and question boxes placed in course text with [privateai].
 *
 * @module     filter_privateai/widget
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {init as listenToMaps} from 'local_privateai/concept_map';
import {flip} from 'local_privateai/flashcards';

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Method.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Show the answer.
 *
 * @param {HTMLElement} result Result region.
 * @param {Object} response Web service response.
 */
const showAnswer = (result, response) => {
    result.innerHTML = '';
    const answer = document.createElement('div');
    answer.className = 'filter-privateai-answer';
    // The answer HTML was cleaned on the server with format_text().
    answer.innerHTML = response.answerhtml;
    result.appendChild(answer);
    if (response.sources && response.sources.length) {
        const list = document.createElement('ul');
        list.className = 'filter-privateai-sources small mb-0';
        response.sources.forEach((source) => {
            const item = document.createElement('li');
            const link = document.createElement('a');
            link.href = source.url;
            link.textContent = `[${source.index}] ${source.label}`;
            item.appendChild(link);
            list.appendChild(item);
        });
        result.appendChild(list);
    }
};

/**
 * Wire one widget.
 *
 * @param {HTMLElement} root Widget.
 */
const setup = (root) => {
    root.dataset.filterPrivateaiReady = '1';
    const form = root.querySelector('form');
    const input = root.querySelector('textarea');
    const button = root.querySelector('button[type="submit"]');
    const result = root.querySelector('.filter-privateai-result');
    form.addEventListener('submit', async(e) => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) {
            input.setAttribute('aria-invalid', 'true');
            input.focus();
            return;
        }
        input.removeAttribute('aria-invalid');
        const pending = new Pending('filter_privateai/widget:ask');
        button.disabled = true;
        try {
            result.textContent = await getString('thinking', 'filter_privateai');
            const response = await call('local_privateai_ask', {
                question: text,
                courseid: parseInt(root.dataset.courseid, 10),
                cmid: parseInt(root.dataset.cmid, 10),
                mode: root.dataset.mode,
                prompt: root.dataset.prompt || '',
            });
            showAnswer(result, response);
        } catch (error) {
            result.textContent = '';
            Notification.exception(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Wire a box that makes flashcards or a concept map.
 *
 * @param {HTMLElement} root Box.
 */
const setupStudy = (root) => {
    root.dataset.filterPrivateaiReady = '1';
    const button = root.querySelector('button');
    const result = root.querySelector('.filter-privateai-result');
    const tool = root.dataset.tool;
    listenToMaps();
    result.addEventListener('click', (e) => {
        const card = e.target.closest('[data-action="flip"]');
        if (card) {
            flip(card);
        }
    });
    button.addEventListener('click', async() => {
        const pending = new Pending('filter_privateai/widget:study');
        button.disabled = true;
        try {
            result.textContent = await getString('thinking', 'filter_privateai');
            const response = await call('local_privateai_study_tool', {
                tool,
                courseid: parseInt(root.dataset.courseid, 10),
                cmid: parseInt(root.dataset.cmid, 10),
                topic: root.dataset.topic,
                count: 6,
            });
            const {html, js} = await Templates.renderForPromise('local_privateai/study_result', {
                html: response.html,
                sources: response.sources,
                flashcards: response.items.map((item, i) => ({n: i + 1, front: item.front, back: item.back})),
                practice: [],
            });
            Templates.replaceNodeContents(result, html, js);
        } catch (error) {
            result.textContent = '';
            Notification.exception(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};

/**
 * Initialise every widget on the page that is not set up yet.
 */
export const init = () => {
    document.querySelectorAll('[data-filter-privateai]:not([data-filter-privateai-ready])').forEach(setup);
    document.querySelectorAll('[data-filter-privateai-study]:not([data-filter-privateai-ready])').forEach(setupStudy);
};
