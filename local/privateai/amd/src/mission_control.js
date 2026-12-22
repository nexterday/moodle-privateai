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
 * Mission Control: keeps the live topology current and runs the one-click actions of the gap radar.
 *
 * @module     local_privateai/mission_control
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {loadFragment} from 'core/fragment';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString, getStrings} from 'core/str';
import Templates from 'core/templates';

/** @type {Number} Milliseconds between two looks at the topology. */
const INTERVAL = 30000;

/** @type {String} Component of the strings and fragments. */
const COMPONENT = 'local_privateai';

/**
 * Load a fragment into a region.
 *
 * @param {String} name Fragment.
 * @param {String} region Region.
 * @returns {Promise<void>}
 */
const reload = (name, region) => {
    const root = document.querySelector('[data-region="lpai-mc"]');
    const target = document.querySelector('[data-region="' + region + '"]');
    if (!root || !target) {
        return Promise.resolve();
    }
    return new Promise((resolve, reject) => {
        loadFragment(COMPONENT, name, root.dataset.contextid, {})
            .then((html, js) => {
                Templates.replaceNodeContents(target, html, js);
                return resolve();
            })
            .catch(reject);
    });
};

/**
 * Show what an action did.
 *
 * @param {Boolean} ok Success.
 * @param {String} message Message.
 */
const show = (ok, message) => {
    const result = document.querySelector('[data-region="lpai-gapresult"]');
    if (!result) {
        return;
    }
    result.className = 'local-privateai-result alert ' + (ok ? 'alert-success' : 'alert-danger');
    result.textContent = message;
};

/**
 * Ask before an action that does a lot of work, when the radar says so.
 *
 * @param {String} question Question, empty for none.
 * @returns {Promise<Boolean>}
 */
const confirmed = async(question) => {
    if (!question) {
        return true;
    }
    const [title, button] = await getStrings([
        {key: 'confirm', component: 'core'},
        {key: 'continue', component: 'core'},
    ]);
    try {
        await Notification.saveCancelPromise(title, question, button);
        return true;
    } catch {
        return false;
    }
};

/**
 * Run the action of a gap and show the radar again.
 *
 * @param {HTMLElement} button Button.
 */
const act = async(button) => {
    if (!await confirmed(button.dataset.confirm)) {
        return;
    }
    const pending = new Pending('local_privateai/mission_control:gap');
    button.disabled = true;
    try {
        const result = await Promise.resolve(Ajax.call([{
            methodname: 'local_privateai_gap_action',
            args: {kind: button.dataset.gapaction},
        }])[0]);
        show(result.ok, result.message);
        await reload('gaps', 'lpai-mc-gaps');
    } catch (error) {
        show(false, error.message || await getString('error:generic', COMPONENT));
        button.disabled = false;
    } finally {
        pending.resolve();
    }
};

/**
 * Look at the topology again, while the page is visible.
 */
const watch = async() => {
    if (!document.hidden) {
        const pending = new Pending('local_privateai/mission_control:topology');
        try {
            await reload('topology', 'lpai-mc-topology');
        } catch (error) {
            // The server may be busy for a moment; the next look shows whether it is back.
            window.console.warn(error);
        } finally {
            pending.resolve();
        }
    }
    window.setTimeout(watch, INTERVAL);
};

/**
 * Start.
 */
export const init = () => {
    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-gapaction]');
        if (button) {
            e.preventDefault();
            act(button);
        }
    });
    window.setTimeout(watch, INTERVAL);
};
