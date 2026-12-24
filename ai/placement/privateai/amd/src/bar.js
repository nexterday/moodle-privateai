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
 * Study buttons above the content of an activity.
 *
 * @module     aiplacement_privateai/bar
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Policy from 'core_ai/policy';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {init as listenToResult} from 'local_privateai/study_result';

/**
 * Show the AI policy of the site and wait for a decision.
 *
 * @param {HTMLElement} content Region for the policy.
 * @returns {Promise<Boolean>} Whether the person accepted.
 */
const askForPolicy = async(content) => {
    const {html, js} = await Templates.renderForPromise('core_ai/policyblock', {});
    await Templates.replaceNodeContents(content, html, js);
    return new Promise((resolve, reject) => {
        content.querySelector('[data-action="accept"]').addEventListener('click', () => {
            Promise.resolve(Policy.acceptPolicy()).then(() => resolve(true)).catch(reject);
        });
        content.querySelector('[data-action="decline"]').addEventListener('click', () => resolve(false));
    });
};

/** The buttons and the result of one activity. */
class Bar {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Region.
     */
    constructor(root) {
        this.root = root;
        this.panel = root.querySelector('[data-region="panel"]');
        this.title = root.querySelector('[data-region="title"]');
        this.status = root.querySelector('[data-region="status"]');
        this.content = root.querySelector('[data-region="content"]');
        this.note = root.querySelector('[data-region="note"]');
        // Counts up with every click, so a late answer never replaces a newer one.
        this.turn = 0;
        this.button = null;
        root.addEventListener('click', (e) => {
            const target = e.target.closest('[data-action="study"], [data-action="close"]');
            if (target && target.dataset.action === 'study') {
                this.study(target);
            } else if (target) {
                this.close();
            }
        });
        listenToResult(this.content);
    }

    /**
     * Prepare study material and show it.
     *
     * @param {HTMLElement} button Button of the study tool.
     */
    async study(button) {
        const turn = ++this.turn;
        const pending = new Pending('aiplacement_privateai/bar:study');
        this.open(button);
        try {
            if (!await Policy.getPolicyStatus(Number(this.root.dataset.userid))) {
                // Waiting for a person is no background work.
                const question = askForPolicy(this.content);
                pending.resolve();
                if (!await question) {
                    this.close();
                    return;
                }
                this.title.focus();
            }
            await this.load(button.dataset.tool, turn);
        } catch (error) {
            if (turn === this.turn) {
                this.content.textContent = '';
                this.status.textContent = error.message || await getString('error:generic', 'local_privateai');
            }
        } finally {
            pending.resolve();
        }
    }

    /**
     * Ask the server and show the result.
     *
     * @param {String} tool Study tool.
     * @param {Number} turn Turn this belongs to.
     */
    async load(tool, turn) {
        const pending = new Pending('aiplacement_privateai/bar:load');
        try {
            this.content.textContent = '';
            this.status.textContent = await getString('study:working', 'local_privateai');
            const args = {contextid: Number(this.root.dataset.contextid), tool};
            const result = await Ajax.call([{methodname: 'aiplacement_privateai_study', args}])[0];
            if (turn !== this.turn) {
                return;
            }
            // The server cleaned and escaped the texts.
            await Templates.replaceNodeContents(this.content, result.html, '');
            this.status.textContent = await getString('ready', 'aiplacement_privateai');
            this.note.hidden = false;
        } finally {
            pending.resolve();
        }
    }

    /**
     * Open the panel for a study tool.
     *
     * @param {HTMLElement} button Button.
     */
    open(button) {
        this.button = button;
        this.root.querySelectorAll('[data-action="study"]').forEach((other) => {
            other.setAttribute('aria-expanded', other === button ? 'true' : 'false');
        });
        this.title.textContent = button.textContent;
        this.status.textContent = '';
        this.content.textContent = '';
        this.note.hidden = true;
        this.panel.hidden = false;
        this.title.focus();
    }

    /** Close the panel and go back to the button. */
    close() {
        this.turn++;
        this.panel.hidden = true;
        this.content.textContent = '';
        if (this.button) {
            this.button.setAttribute('aria-expanded', 'false');
            this.button.focus();
        }
    }
}

/**
 * Start the buttons.
 *
 * @param {String} id Id of the region.
 */
export const init = (id) => {
    const root = document.getElementById(id);
    if (root) {
        new Bar(root);
    }
};
