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
 * Settings Studio: one section at a time, filters over all of them, and changes that are collected, reviewed and
 * saved together.
 *
 * @module     local_privateai/settings_studio
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import ModalEvents from 'core/modal_events';
import ModalSaveCancel from 'core/modal_save_cancel';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';
import Templates from 'core/templates';

/** @type {String} Component of the strings and templates. */
const COMPONENT = 'local_privateai';

/** @type {String} Start of the field names of the plugin's admin settings. */
const PREFIX = 's_local_privateai_';

/** @type {Map<String, String>} Fields of each setting as they are saved, URL encoded. */
const saved = new Map();

/** @type {Boolean} Set while the page loads again after saving, so nobody is asked about unsaved changes. */
let leaving = false;

/**
 * Region of the page.
 *
 * @param {String} name Region.
 * @returns {HTMLElement}
 */
const region = (name) => document.querySelector('[data-region="lpai-studio' + (name ? '-' + name : '') + '"]');

/**
 * Every setting on the page.
 *
 * @returns {HTMLElement[]}
 */
const settings = () => [...region('form').querySelectorAll('[data-setting]')];

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * The fields of every setting, URL encoded.
 *
 * @returns {Map<String, String>}
 */
const read = () => {
    const fields = [...new FormData(region('form'))];
    return new Map(settings().map((element) => {
        const name = PREFIX + element.dataset.setting;
        const own = fields.filter(([key]) => key === name || key.startsWith(name + '['));
        return [element.dataset.setting, new URLSearchParams(own).toString()];
    }));
};

/**
 * Settings whose fields differ from what is saved.
 *
 * @param {Map<String, String>} current Result of read().
 * @returns {String[]}
 */
const dirty = (current) => [...current].filter(([name, data]) => data !== saved.get(name)).map(([name]) => name);

/**
 * Whether the setting this one depends on has the value that makes it apply.
 *
 * @param {HTMLElement} element Setting.
 * @param {Map<String, String>} current Result of read().
 * @returns {Boolean}
 */
const applies = (element, current) => {
    const {depends, dependsvalue} = element.dataset;
    // A switch sends its "off" value first, so the last one counts. Fixed settings send nothing.
    const values = depends ? new URLSearchParams(current.get(depends)).getAll(PREFIX + depends) : [];
    return !values.length || values.pop() === dependsvalue;
};

/**
 * Show the settings that match the filters: the open section, or matches from all sections.
 *
 * @param {Map<String, String>} current Result of read().
 * @param {String[]} changes Unsaved settings.
 */
const filter = (current, changes) => {
    const query = document.getElementById('lpai-studio-search').value.trim().toLowerCase();
    const changed = document.getElementById('lpai-studio-changed').checked;
    const serious = document.getElementById('lpai-studio-serious').checked;
    const filtering = query !== '' || changed || serious;

    settings().forEach((element) => {
        const {setting, risk} = element.dataset;
        element.hidden = !applies(element, current)
            || (serious && risk !== 'serious')
            || (changed && !element.dataset.changed && !changes.includes(setting))
            || (query !== '' && !element.textContent.toLowerCase().includes(query));
    });
    let found = false;
    region('form').querySelectorAll('[data-panel]').forEach((panel) => {
        const matches = panel.querySelector('[data-setting]:not([hidden])') !== null;
        const tab = document.getElementById('lpai-studio-tab-' + panel.dataset.panel);
        panel.hidden = filtering ? !matches : tab.getAttribute('aria-selected') !== 'true';
        panel.querySelector('[data-region="lpai-studio-end"]').hidden = filtering;
        const group = panel.querySelector('[data-region="lpai-studio-group"]');
        if (group) {
            group.hidden = group.querySelector('[data-setting]:not([hidden])') === null;
        }
        found = found || matches;
    });
    region('nomatch').hidden = found;
};

/**
 * Bring the page in line with the fields: dependent settings, filters and the bar with unsaved changes.
 */
const update = async() => {
    const pending = new Pending('local_privateai/settings_studio:update');
    try {
        const current = read();
        const changes = dirty(current);
        filter(current, changes);
        settings().forEach((element) => {
            element.classList.toggle('local-privateai-studio-dirty', changes.includes(element.dataset.setting));
        });
        const serious = settings().filter(({dataset}) => dataset.risk === 'serious' && changes.includes(dataset.setting)).length;
        region('buttons').hidden = !changes.length;
        region('bar').classList.toggle('local-privateai-studio-bar-active', changes.length > 0);
        let text = '';
        if (changes.length) {
            text = serious
                ? await getString('studio:unsavedserious', COMPONENT, {count: changes.length, serious})
                : await getString('studio:unsaved', COMPONENT, changes.length);
        }
        const count = region('count');
        // The fields may have changed again while the string was loading; the later call has the right number.
        if (count.textContent !== text && dirty(read()).length === changes.length) {
            count.textContent = text;
        }
    } finally {
        pending.resolve();
    }
};

/**
 * Open a section.
 *
 * @param {String} section Section.
 */
const open = (section) => {
    region('').querySelectorAll('[role="tab"]').forEach((tab) => {
        const selected = tab.dataset.section === section;
        tab.setAttribute('aria-selected', selected ? 'true' : 'false');
        tab.tabIndex = selected ? 0 : -1;
    });
    document.getElementById('lpai-studio-search').value = '';
    document.getElementById('lpai-studio-changed').checked = false;
    document.getElementById('lpai-studio-serious').checked = false;
    const url = new URL(window.location.href);
    url.searchParams.set('section', section);
    window.history.replaceState(null, '', url);
    update().catch(Notification.exception);
};

/**
 * Move through the rail with the keyboard.
 *
 * @param {KeyboardEvent} e Event.
 */
const navigate = (e) => {
    const tabs = [...region('').querySelectorAll('[role="tab"]')];
    const index = tabs.indexOf(e.target.closest('[role="tab"]'));
    const target = {
        ArrowDown: (index + 1) % tabs.length,
        ArrowUp: (index + tabs.length - 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1,
    }[e.key];
    if (index === -1 || target === undefined) {
        return;
    }
    e.preventDefault();
    open(tabs[target].dataset.section);
    tabs[target].focus();
};

/**
 * Show why settings cannot be saved, and go to the first of them.
 *
 * @param {Object[]} changes Changes with their errors.
 */
const showErrors = (changes) => {
    const errors = new Map(changes.filter(({error}) => error).map(({name, error}) => [name, error]));
    settings().forEach((element) => {
        const target = element.querySelector('[data-region="lpai-studio-error"]');
        target.textContent = errors.get(element.dataset.setting) ?? '';
        target.hidden = !errors.has(element.dataset.setting);
    });
    const first = changes.find(({error}) => error);
    if (first) {
        open(first.section);
        const element = region('form').querySelector('[data-setting="' + first.name + '"]');
        // An error must be seen, also on a setting that does not apply at the moment.
        element.hidden = false;
        element.scrollIntoView({block: 'center'});
        element.querySelector('input:not([type="hidden"]), select, textarea')?.focus({preventScroll: true});
    }
};

/**
 * Save the reviewed changes and load the page again.
 *
 * @param {Object} modal Dialog.
 * @param {Object[]} changes Arguments for the web service.
 */
const save = async(modal, changes) => {
    const pending = new Pending('local_privateai/settings_studio:save');
    const body = modal.getBody()[0];
    const acknowledged = [...body.querySelectorAll('[data-acknowledge]:checked')].map(({dataset}) => dataset.acknowledge);
    modal.setButtonDisabled('save', true);
    try {
        const result = await call('local_privateai_settings_save', {changes, acknowledged});
        if (result.ok) {
            leaving = true;
            window.location.reload();
            // Pending on purpose: the page is going away.
            return;
        }
        // What was saved is no longer a change; the rest stays with the reason next to it.
        if (result.saved) {
            const failed = result.changes.filter(({error}) => error).map(({name}) => name);
            changes.filter(({name}) => !failed.includes(name)).forEach(({name, data}) => saved.set(name, data));
        }
        modal.destroy();
        showErrors(result.changes);
        await Notification.addNotification({message: result.message, type: 'error'});
    } catch (error) {
        const target = body.querySelector('[data-region="lpai-studio-saveerror"]');
        target.textContent = error.message || await getString('error:generic', COMPONENT);
        target.hidden = false;
        modal.setButtonDisabled('save', false);
    }
    pending.resolve();
};

/**
 * Check the changes and list them in a dialog.
 */
const review = async() => {
    const pending = new Pending('local_privateai/settings_studio:review');
    try {
        const current = read();
        const changes = dirty(current).map((name) => ({name, data: current.get(name)}));
        const plan = await call('local_privateai_settings_save', {changes, preview: true});
        showErrors(plan.changes);
        if (!plan.ok) {
            return;
        }
        if (!plan.changes.length) {
            // Written differently, but the same value.
            changes.forEach(({name, data}) => saved.set(name, data));
            await update();
            return;
        }
        const {html} = await Templates.renderForPromise('local_privateai/settings_studio_review', plan);
        const modal = await ModalSaveCancel.create({
            title: await getString('studio:review', COMPONENT),
            body: html,
            buttons: {save: await getString('studio:save', COMPONENT)},
            large: true,
            removeOnClose: true,
            show: true,
        });
        const body = modal.getBody()[0];
        const ready = () => modal.setButtonDisabled('save', body.querySelector('[data-acknowledge]:not(:checked)') !== null);
        body.addEventListener('change', ready);
        ready();
        modal.getRoot().on(ModalEvents.save, (e) => {
            e.preventDefault();
            save(modal, changes);
        });
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Put every field back to what is saved.
 */
const discard = () => {
    // Loading the page again also resets fields with their own scripts, such as the password.
    leaving = true;
    window.location.reload();
};

/**
 * Mark a section as looked through.
 *
 * @param {HTMLElement} button Button.
 */
const confirm = async(button) => {
    const pending = new Pending('local_privateai/settings_studio:confirm');
    const section = button.dataset.confirmsection;
    button.disabled = true;
    try {
        const {pills} = await call('local_privateai_settings_review', {section});
        const {html, js} = await Templates.renderForPromise('local_privateai/settings_studio_pills', {pills});
        Templates.replaceNodeContents(
            document.querySelector('#lpai-studio-tab-' + section + ' [data-region="lpai-studio-pills"]'), html, js);
        button.closest('[data-panel]').querySelectorAll('[data-region="lpai-studio-fresh"]').forEach((badge) => badge.remove());
        const message = await getString('studio:confirmed', COMPONENT);
        document.getElementById(button.getAttribute('aria-describedby')).textContent = message;
    } catch (error) {
        Notification.exception(error);
    } finally {
        button.disabled = false;
        pending.resolve();
    }
};

/**
 * Start.
 */
export const init = () => {
    const root = region('');
    const form = region('form');
    read().forEach((data, name) => saved.set(name, data));

    const refresh = () => update().catch(Notification.exception);
    root.addEventListener('input', refresh);
    root.addEventListener('change', refresh);
    root.addEventListener('keydown', navigate);
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (dirty(read()).length) {
            review();
        }
    });
    root.addEventListener('click', (e) => {
        const tab = e.target.closest('[role="tab"]');
        const button = e.target.closest('[data-confirmsection]');
        if (tab) {
            open(tab.dataset.section);
        } else if (button) {
            confirm(button);
        } else if (e.target.closest('[data-action="lpai-review"]')) {
            review();
        } else if (e.target.closest('[data-action="lpai-discard"]')) {
            discard();
        }
    });
    window.addEventListener('beforeunload', (e) => {
        if (!leaving && dirty(read()).length) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
    refresh();
};
