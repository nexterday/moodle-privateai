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
 * Model Manager: downloads, removals, choices and their progress. Also keeps the strip of running work on the other
 * admin pages up to date.
 *
 * @module     local_privateai/models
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

/** @type {Number} Milliseconds between two looks at the progress. */
const INTERVAL = 2000;

/** @type {Number} Status requests that may fail in a row. */
const MAX_LOST = 5;

/** @type {String} Component of the strings. */
const COMPONENT = 'local_privateai';

/** @type {Number|null} Timer of the next look. */
let timer = null;

/** @type {String} What was going on at the last look. */
let known = '';

/** @type {String|null} What was going on when the result was shown. */
let shownfor = null;

/** @type {Number} When the result was shown. */
let shownat = 0;

/** @type {Number} Number of the latest action; only that one owns the result. */
let latest = 0;

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Wait.
 *
 * @param {Number} ms Milliseconds.
 * @returns {Promise<void>}
 */
const sleep = (ms) => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
});

/**
 * The Model Manager, if this page has one.
 *
 * @returns {HTMLElement|null}
 */
const manager = () => document.querySelector('[data-region="lpai-modelmanager"]');

/**
 * Server the page is about.
 *
 * @returns {Number}
 */
const connectionid = () => Number(manager()?.dataset.connectionid ?? 0);

/**
 * Download a model and wait for the end. The download goes on when the page is closed.
 *
 * @param {String} model Model.
 * @param {Function} onProgress Receives {model, percent, message}.
 * @returns {Promise<Object>} Result with ok and message.
 */
export const download = async(model, onProgress) => {
    const queued = await call('local_privateai_model_action', {action: 'pull', model});
    if (!queued.ok) {
        return queued;
    }
    let lost = 0;
    for (;;) {
        let operations = [];
        try {
            ({operations} = await call('local_privateai_model_status', {}));
            lost = 0;
        } catch (error) {
            // The download runs on the server. One lost request says nothing about it.
            if (++lost > MAX_LOST) {
                throw error;
            }
            await sleep(INTERVAL);
            continue;
        }
        const operation = operations.find(({id}) => id === queued.id);
        if (!operation?.active) {
            return {ok: Boolean(operation) && operation.percent === 100, message: operation?.message ?? ''};
        }
        onProgress(operation);
        await sleep(INTERVAL);
    }
};

/**
 * Show a result.
 *
 * @param {Boolean} ok Success.
 * @param {String} message Message, may contain escaped characters.
 */
const show = (ok, message) => {
    const result = document.querySelector('[data-region="lpai-modelresult"]');
    if (result) {
        result.className = 'local-privateai-result' + (message ? ' alert ' + (ok ? 'alert-success' : 'alert-danger') : '');
        result.textContent = message;
    } else if (!ok) {
        Notification.addNotification({message, type: 'error'});
    }
};

/**
 * Load the list again.
 */
const refresh = async() => {
    const list = document.querySelector('[data-region="lpai-modellist"]');
    if (!list) {
        return;
    }
    const focused = list.contains(document.activeElement);
    await new Promise((resolve, reject) => {
        loadFragment(COMPONENT, 'models', manager().dataset.contextid, {connectionid: connectionid()})
            .then((html, js) => {
                Templates.replaceNodeContents(list, html, js);
                return resolve();
            })
            .catch(reject);
    });
    if (focused) {
        // The button that was pressed is gone, so keyboard users go on from the top of the list.
        list.focus();
    }
};

/**
 * Move a progress bar.
 *
 * @param {HTMLElement|null} element Element that holds the bar.
 * @param {Object} progress Progress.
 * @param {Number} progress.percent Percent.
 * @param {String} progress.message Plain-language state.
 */
const move = (element, {percent, message}) => {
    const bar = element?.querySelector('[role="progressbar"]');
    if (!bar) {
        return;
    }
    bar.setAttribute('aria-valuenow', percent);
    bar.firstElementChild.style.width = percent + '%';
    element.querySelector('[data-region="lpai-message"]').textContent = message;
};

/**
 * Look at the progress, and look again later while something is going on.
 */
const watch = async() => {
    window.clearTimeout(timer);
    let busy = true;
    const asked = Date.now();
    try {
        const status = await call('local_privateai_model_status', {connectionid: connectionid()});
        const now = JSON.stringify([status.build.active, status.build.failed, status.build.title,
            status.operations.map(({id, active}) => [id, active])]);
        busy = status.busy;
        // A look that started before the result was shown cannot tell whether it is out of date.
        if (shownfor !== null && shownfor !== now && asked > shownat) {
            // The result describes a state that is over, the list shows the new one.
            show(true, '');
            shownfor = null;
        }
        if (known && known !== now) {
            if (manager()) {
                await refresh();
            } else {
                window.location.reload();
                return;
            }
        }
        known = now;
        move(document.querySelector('[data-region="lpai-build"]'), status.build);
        status.operations.forEach((operation) => {
            move(document.querySelector('[data-operation="' + operation.id + '"]'), operation);
        });
    } catch (error) {
        // The server may be busy for a moment. The next look shows whether it is back.
        window.console.warn(error);
    }
    if (busy) {
        timer = window.setTimeout(watch, INTERVAL);
    }
};

/**
 * Ask before something that cannot be taken back at once.
 *
 * @param {String} action Action.
 * @param {String} model Model.
 * @returns {Promise<Boolean>}
 */
const confirmed = async(action, model) => {
    if (action !== 'delete' && action !== 'cancelbuild') {
        return true;
    }
    const key = action === 'delete' ? 'models:confirmremove' : 'build:confirmcancel';
    const [title, question, button] = await getStrings([
        {key: 'confirm', component: 'core'},
        {key, component: COMPONENT, param: model},
        action === 'delete' ? {key: 'remove', component: 'core'} : {key: 'build:cancel', component: COMPONENT},
    ]);
    try {
        await Notification.saveCancelPromise(title, question, button);
        return true;
    } catch {
        return false;
    }
};

/**
 * Do what a button says.
 *
 * @param {String} action Action.
 * @param {Object} data Details.
 * @param {String} data.model Model.
 * @param {String} data.purpose Purpose, for use.
 * @param {Number|String} data.id Download, for cancel.
 */
const act = async(action, {model = '', purpose = '', id = 0}) => {
    const pending = new Pending('local_privateai/models:' + action);
    const own = ++latest;
    shownfor = null;
    try {
        const result = await call('local_privateai_model_action',
            {action, model, purpose, id: Number(id), connectionid: connectionid()});
        show(result.ok, result.message);
        await refresh();
        // The button can be far down the list, but the result and the progress are above it.
        document.querySelector('[data-region="lpai-modelresult"]')?.scrollIntoView({block: 'center'});
        known = known || 'changed';
        await watch();
        if (own === latest) {
            shownfor = known;
            shownat = Date.now();
        }
    } catch (error) {
        show(false, error.message || await getString('error:generic', COMPONENT));
    } finally {
        pending.resolve();
    }
};

/**
 * Start.
 */
export const init = () => {
    document.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-modelaction]');
        if (!button) {
            return;
        }
        const {modelaction, model} = button.dataset;
        // A build that failed is only dismissed, there is nothing to lose.
        const running = modelaction !== 'cancelbuild' || button.closest('[data-region="lpai-build"]');
        if (running && !await confirmed(modelaction, model)) {
            return;
        }
        button.disabled = true;
        await act(modelaction, button.dataset);
        button.disabled = false;
    });
    document.querySelector('[data-region="lpai-byname"]')?.addEventListener('submit', async(e) => {
        e.preventDefault();
        const input = e.target.elements.model;
        await act('pull', {model: input.value.trim()});
        input.value = '';
    });
    if (manager() || document.querySelector('[data-region="lpai-build"], [data-region="lpai-workstrip"]')) {
        watch();
    }
};
