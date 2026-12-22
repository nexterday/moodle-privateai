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
 * Setup wizard: moves between the steps without reloading the page.
 *
 * @module     local_privateai/stepper
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import DynamicForm from 'core_form/dynamicform';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {enterStep, init as initTools} from 'local_privateai/setup';

/**
 * Start the wizard.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lpai-setup"]');
    if (!root) {
        return;
    }
    const heading = root.querySelector('[data-region="lpai-heading"]');
    const saved = root.querySelector('[data-region="lpai-saved"]');
    const items = [...root.querySelectorAll('[data-step]')];
    const form = new DynamicForm(root.querySelector('[data-region="lpai-form"]'), 'local_privateai\\form\\setup_form');
    const marked = () => items.findIndex((item) => item.hasAttribute('aria-current'));

    /**
     * Step of the form on the page. The form arrives a moment before the progress strip is updated.
     *
     * @returns {Number} Index.
     */
    const current = () => {
        const index = items.findIndex((item) => item.dataset.step === form.getFormNode()?.elements.namedItem('step')?.value);
        return index < 0 ? marked() : index;
    };

    /**
     * Update the progress strip.
     *
     * @param {Number} index New step.
     */
    const mark = (index) => {
        items.forEach((item, i) => {
            item.classList.toggle('lpai-done', i < index);
            item.classList.toggle('lpai-current', i === index);
            item.toggleAttribute('aria-current', false);
            if (i <= index) {
                item.querySelector('a').href = item.dataset.url;
            }
        });
        items[index].setAttribute('aria-current', 'step');
        heading.textContent = items[index].dataset.label;
    };

    /**
     * Show a step.
     *
     * @param {Number} index Step.
     * @param {Boolean} remember Whether to add the step to the browser history.
     */
    const show = async(index, remember = true) => {
        if (index < 0 || index >= items.length) {
            return;
        }
        const pending = new Pending('local_privateai/stepper:show');
        const step = items[index].dataset.step;
        try {
            if (form.getFormNode()) {
                form.notifyResetFormChanges();
            }
            await form.load({step});
            mark(index);
            if (remember) {
                window.history.pushState({step}, '', items[index].dataset.url);
            }
            heading.focus();
            enterStep(step);
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    };

    form.addEventListener(form.events.FORM_SUBMITTED, (e) => {
        e.preventDefault();
        const result = e.detail;
        if (!result.next) {
            window.location.href = result.url;
            return;
        }
        saved.className = 'alert ' + (result.ok ? 'alert-success' : 'alert-warning');
        saved.textContent = result.message;
        show(items.findIndex((item) => item.dataset.step === result.next));
    });
    root.addEventListener('click', (e) => {
        const target = e.target.closest('[data-action="lpai-back"], [data-action="lpai-step"]');
        if (!target) {
            return;
        }
        e.preventDefault();
        const item = target.closest('[data-step]');
        if (item && !target.hasAttribute('href')) {
            return;
        }
        saved.className = '';
        saved.textContent = '';
        show(item ? items.indexOf(item) : current() - 1);
    });
    window.addEventListener('popstate', () => {
        const step = new URL(window.location.href).searchParams.get('step') || items[0].dataset.step;
        show(items.findIndex((item) => item.dataset.step === step), false);
    });

    initTools();
    enterStep(items[marked()].dataset.step);
};
