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
 * Buttons of the guided setup: find the AI server, test it, list and download models.
 *
 * @module     local_privateai/setup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import {getString} from 'core/str';

/** @type {String[]} Addresses where a local Ollama server usually answers. */
const CANDIDATES = ['http://127.0.0.1:11434', 'http://localhost:11434', 'http://host.docker.internal:11434',
    'http://ollama:11434', 'http://172.17.0.1:11434'];

/**
 * Run an admin check.
 *
 * @param {String} action Action.
 * @param {String} value Value.
 * @param {Number} connectionid Connection id.
 * @returns {Promise<Object>}
 */
const check = (action, value = '', connectionid = 0) => Promise.resolve(
    Ajax.call([{methodname: 'local_privateai_admin_check', args: {action, value, connectionid}}])[0]);

/**
 * Show a result.
 *
 * @param {HTMLElement} region Result region.
 * @param {Boolean} ok Success.
 * @param {String} message Message.
 */
const show = (region, ok, message) => {
    region.className = 'local-privateai-result alert ' + (ok ? 'alert-success' : 'alert-danger');
    region.textContent = message;
};

/**
 * Field value by name.
 *
 * @param {String} name Field name.
 * @returns {HTMLInputElement|null}
 */
const field = (name) => document.querySelector('[name="' + name + '"]');

/**
 * Start.
 */
export const init = () => {
    const region = document.querySelector('[data-region="lpai-result"]');
    if (!region) {
        return;
    }
    document.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-action^="lpai-"]');
        if (!button) {
            return;
        }
        e.preventDefault();
        const action = button.dataset.action.slice(5);
        const pending = new Pending('local_privateai/setup:' + action);
        button.disabled = true;
        region.className = 'local-privateai-result';
        region.textContent = await getString('setup:checking', 'local_privateai');
        try {
            if (action === 'find') {
                let found = null;
                for (const url of CANDIDATES) {
                    const result = await check('ping', url);
                    if (result.ok) {
                        found = url;
                        break;
                    }
                }
                if (found) {
                    field('endpoint').value = found;
                    show(region, true, await getString('setup:found', 'local_privateai', found));
                } else {
                    show(region, false, await getString('setup:notfound', 'local_privateai'));
                }
            } else if (action === 'ping') {
                const result = await check('ping', field('endpoint').value);
                show(region, result.ok, result.message);
            } else if (action === 'models') {
                const result = await check('models');
                show(region, result.ok, result.message);
                if (result.ok) {
                    const models = JSON.parse(result.data).models || [];
                    const list = document.getElementById('lpai-models');
                    list.replaceChildren(...models.map((name) => {
                        const option = document.createElement('option');
                        option.value = name;
                        return option;
                    }));
                    region.textContent += ' ' + models.join(', ');
                }
            } else if (action === 'pull') {
                const names = ['chatmodel', 'embedmodel', 'visionmodel'].map((n) => field(n)?.value.trim()).filter((v) => v);
                for (const name of names) {
                    region.textContent = await getString('setup:pulling', 'local_privateai', name);
                    const result = await check('pull', name);
                    if (!result.ok) {
                        show(region, false, result.message);
                        return;
                    }
                }
                show(region, true, await getString('setup:pulled', 'local_privateai'));
            } else if (action === 'testchat') {
                const result = await check('testchat', field('chatmodel').value.trim());
                show(region, result.ok, result.message);
            } else if (action === 'testembed') {
                const result = await check('testembed', field('embedmodel').value.trim());
                show(region, result.ok, result.message);
                if (result.ok && field('embeddingdims')) {
                    field('embeddingdims').value = JSON.parse(result.data).dims;
                }
            }
        } catch (error) {
            show(region, false, error.message || String(error));
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};
