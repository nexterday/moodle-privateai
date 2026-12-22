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
 * Replay sandbox: sends the question through the web service and shows the answer with its timeline.
 *
 * @module     local_privateai/replay
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import {getString} from 'core/str';
import Templates from 'core/templates';

/**
 * Show a message above the result.
 *
 * @param {HTMLElement} region Status region.
 * @param {String} message Message, empty to clear.
 * @param {String} type Bootstrap alert type.
 */
const show = (region, message, type = 'info') => {
    region.className = message ? 'alert alert-' + type : '';
    region.textContent = message;
};

/**
 * Run the question of the form.
 *
 * @param {HTMLFormElement} form Form.
 * @param {HTMLElement} status Status region.
 * @param {HTMLElement} result Result region.
 */
const run = async(form, status, result) => {
    const data = new FormData(form);
    const args = {
        question: String(data.get('question') || '').trim(),
        userid: Number(data.get('userid') || 0),
        courseid: Number(data.get('courseid') || 0),
        cmid: 0,
        mode: String(data.get('mode') || ''),
    };
    result.replaceChildren();
    if (!args.userid || !args.question) {
        show(status, await getString('replay:incomplete', 'local_privateai'), 'warning');
        return;
    }
    show(status, await getString('replay:running', 'local_privateai'));
    const response = await Promise.resolve(Ajax.call([{methodname: 'local_privateai_replay', args}])[0]);
    const {html, js} = await Templates.renderForPromise('local_privateai/xray_result',
        {...response, hassources: response.sources.length > 0});
    Templates.replaceNodeContents(result, html, js);
    show(status, '');
};

/**
 * Start.
 */
export const init = () => {
    const form = document.querySelector('form[data-region="lpai-replay"]');
    const status = document.querySelector('[data-region="lpai-replay-status"]');
    const result = document.querySelector('[data-region="lpai-replay-result"]');
    if (!form || !status || !result) {
        return;
    }
    form.addEventListener('submit', async(e) => {
        e.preventDefault();
        const pending = new Pending('local_privateai/replay:run');
        const button = form.querySelector('[name="submitbutton"]');
        button.disabled = true;
        try {
            await run(form, status, result);
        } catch (error) {
            show(status, error.message || String(error), 'danger');
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};
