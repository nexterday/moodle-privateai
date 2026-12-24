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
 * Tools of the setup wizard and the dashboard: find and test the AI server, download and test models, fix problems.
 *
 * @module     local_privateai/setup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import {getString} from 'core/str';
import Templates from 'core/templates';
import {download} from 'local_privateai/models';
import {arrivesLive} from 'local_privateai/sse';

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const call = (methodname, args = {}) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Run an admin check.
 *
 * @param {String} action Action.
 * @param {String} value Value.
 * @returns {Promise<Object>}
 */
const check = (action, value = '') => call('local_privateai_admin_check', {action, value});

/**
 * Preview, apply or undo a fix.
 *
 * @param {String} action Action.
 * @param {String} value Value.
 * @returns {Promise<Object>}
 */
const fix = (action, value = '') => call('local_privateai_setup_fix', {action, value});

/**
 * Find a region of the current step.
 *
 * @param {String} name Region.
 * @returns {HTMLElement|null}
 */
const region = (name) => document.querySelector('[data-region="lpai-' + name + '"]');

/**
 * Field by name.
 *
 * @param {String} name Field name.
 * @returns {HTMLInputElement|null}
 */
const field = (name) => document.querySelector('[name="' + name + '"]');

/**
 * Show a result.
 *
 * @param {Boolean} ok Success.
 * @param {String} message Message.
 */
const show = (ok, message) => {
    const result = region('result');
    if (result) {
        result.className = 'local-privateai-result alert ' + (ok ? 'alert-success' : 'alert-danger');
        result.textContent = message;
    }
};

/**
 * Show that work is going on.
 *
 * @param {String} key String key.
 * @param {String} param String parameter.
 */
const busy = async(key, param = '') => {
    const message = await getString(key, 'local_privateai', param);
    const result = region('result');
    if (result) {
        result.className = 'local-privateai-result';
        result.textContent = message;
    }
};

/**
 * Fill a region from a template.
 *
 * @param {String} name Region.
 * @param {String} template Template name without the component.
 * @param {Object} context Context.
 */
const fill = async(name, template, context) => {
    const {html, js} = await Templates.renderForPromise('local_privateai/' + template, context);
    const target = region(name);
    if (target) {
        Templates.replaceNodeContents(target, html, js);
    }
};

/**
 * Show what has to change so that Moodle can reach a server.
 *
 * @param {String} url Address.
 * @returns {Promise<Boolean>} Whether something has to change.
 */
const planServer = async(url) => {
    const plan = await fix('planserver', url);
    if (!plan.ok || !plan.changes.length) {
        region('httpfix')?.replaceChildren();
        return false;
    }
    await fill('httpfix', 'setup_httpfix', {url, changes: plan.changes});
    return true;
};

/**
 * Test the address in the form, or the saved one on pages without the form.
 */
const ping = async() => {
    const url = field('endpoint')?.value.trim() ?? '';
    const result = await check('ping', url);
    show(result.ok, result.message);
    if (!result.ok && url && region('httpfix')) {
        await planServer(url);
    }
};

/**
 * Look for AI servers and list them.
 */
const findServers = async() => {
    const found = (await call('local_privateai_probe')).servers;
    await fill('servers', 'setup_servers', {servers: found.map((server) => ({
        url: server.url,
        message: server.message,
        usable: server.kind === 'ollama' && server.status === 'ready',
        blocked: server.status === 'blocked',
        connecturl: server.status === 'ready' ? server.connecturl : '',
    }))});
    show(found.length > 0, await getString(found.length ? 'setup:foundservers' : 'setup:notfound', 'local_privateai',
        found.length));
};

/**
 * Show the hardware of this server and mark the profile that fits.
 */
const showHardware = async() => {
    const target = region('hardware');
    const message = await getString('detect:looking', 'local_privateai');
    target.textContent = message;
    const result = await call('local_privateai_probe');
    target.replaceChildren(result.message, ...result.servers.map((server) => {
        const line = document.createElement('div');
        const address = document.createElement('code');
        address.textContent = server.url;
        line.append(address, ' ', server.message);
        return line;
    }));
    const card = document.querySelector('[data-profile="' + result.profile + '"]');
    if (!result.profile || !card) {
        return;
    }
    card.querySelector('[data-region="lpai-recommended"]').hidden = false;
    // Never change a choice somebody made before or while the server was being checked.
    if (target.dataset.autoselect && !target.dataset.touched) {
        card.querySelector('input').checked = true;
    }
};

/**
 * Test streaming and use the way that works.
 */
const testStreaming = async() => {
    await busy('streamtest:running');
    const live = await arrivesLive();
    const result = await fix('streaming', live ? 'live' : 'poll');
    show(result.ok, result.message);
    const note = region('streamnote');
    if (note) {
        note.hidden = live;
    }
};

/** @type {Object} Buttons by action. */
const ACTIONS = {
    find: findServers,
    ping,
    use: async(button) => {
        field('endpoint').value = button.dataset.url;
        await ping();
    },
    planserver: async(button) => {
        field('endpoint').value = button.dataset.url;
        const needed = await planServer(button.dataset.url);
        show(!needed, await getString(needed ? 'httpfix:needed' : 'httpfix:notneeded', 'local_privateai'));
    },
    allowserver: async(button) => {
        const result = await fix('allowserver', button.dataset.url);
        region('undo').hidden = !result.canundo;
        if (!result.ok) {
            show(false, result.message);
            return;
        }
        region('httpfix').replaceChildren();
        region('servers')?.replaceChildren();
        const answer = await check('ping', button.dataset.url);
        show(answer.ok, result.message + ' ' + answer.message);
    },
    undoserver: async() => {
        const result = await fix('undoserver');
        region('undo').hidden = !result.canundo;
        show(result.ok, result.message);
    },
    models: async() => {
        const result = await check('models');
        if (!result.ok) {
            show(false, result.message);
            return;
        }
        const models = JSON.parse(result.data).models || [];
        document.getElementById('lpai-models')?.replaceChildren(...models.map((name) => {
            const option = document.createElement('option');
            option.value = name;
            return option;
        }));
        show(true, result.message + ' ' + models.join(', '));
    },
    pull: async() => {
        const names = ['chatmodel', 'embedmodel', 'visionmodel'].map((n) => field(n)?.value.trim()).filter((v) => v);
        for (const name of names) {
            await busy('setup:pulling', name);
            const result = await download(name, ({percent, message}) => {
                region('result').textContent = name + ': ' + percent + ' %. ' + message;
            });
            if (!result.ok) {
                show(false, result.message);
                return;
            }
        }
        show(true, await getString('setup:pulled', 'local_privateai'));
    },
    testchat: async() => {
        const result = await check('testchat', field('chatmodel').value.trim());
        show(result.ok, result.message);
    },
    testembed: async() => {
        const result = await check('testembed', field('embedmodel').value.trim());
        show(result.ok, result.message);
        if (result.ok) {
            field('embeddingdims').value = JSON.parse(result.data).dims;
        }
    },
    streamtest: testStreaming,
};

/**
 * Run a task and show its error, if any.
 *
 * @param {String} name Name for automated tests.
 * @param {Function} task Task.
 */
const run = async(name, task) => {
    const pending = new Pending('local_privateai/setup:' + name);
    try {
        await task();
    } catch (error) {
        show(false, error.message || String(error));
    } finally {
        pending.resolve();
    }
};

/**
 * Checks that start by themselves when a step opens.
 *
 * @param {String} step Step.
 */
export const enterStep = (step) => {
    if (step === 'profile') {
        run('hardware', showHardware);
    } else if (step === 'server' && region('httpfix')?.dataset.blocked) {
        run('planserver', async() => {
            // The saved address is only a guess on a new site. Servers that were found are the better offer.
            await findServers();
            if (!region('servers').querySelector('li')) {
                await planServer(field('endpoint').value);
            }
        });
    } else if (step === 'finish') {
        run('streamtest', testStreaming);
    }
};

/**
 * Start.
 */
export const init = () => {
    document.addEventListener('change', (e) => {
        if (e.target.name === 'profile') {
            region('hardware')?.setAttribute('data-touched', '1');
        }
    });
    document.addEventListener('click', async(e) => {
        const button = e.target.closest('[data-action^="lpai-"]');
        const action = button?.dataset.action.slice(5);
        if (!button || !ACTIONS[action]) {
            return;
        }
        e.preventDefault();
        button.disabled = true;
        await run(action, async() => {
            await busy('setup:checking');
            await ACTIONS[action](button);
        });
        button.disabled = false;
    });
};
