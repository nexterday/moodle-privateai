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
 * Model tests: follows a test run until it ends.
 *
 * @module     local_privateai/evaluation
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Fragment from 'core/fragment';
import Pending from 'core/pending';
import Templates from 'core/templates';

/** @type {Number} Milliseconds between two looks. */
const INTERVAL = 4000;

/**
 * Load the runs again, and go on while one is in progress.
 *
 * @param {HTMLElement} root Page.
 */
const watch = async(root) => {
    const region = root.querySelector('[data-region="lpai-evalruns"]');
    if (!region.querySelector('[data-active]')) {
        return;
    }
    // A rebuilt table would take the focus away from a button in it.
    if (!document.hidden && !region.contains(document.activeElement)) {
        const pending = new Pending('local_privateai/evaluation:watch');
        try {
            const html = await Fragment.loadFragment('local_privateai', 'evaluationruns', root.dataset.contextid,
                {courseid: root.dataset.courseid});
            Templates.replaceNodeContents(region, html, '');
        } catch (error) {
            // The server may be busy for a moment; the next look shows whether it is back.
            window.console.warn(error);
        } finally {
            pending.resolve();
        }
    }
    window.setTimeout(watch, INTERVAL, root);
};

/**
 * Start.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lpai-evaluation"]');
    if (root) {
        window.setTimeout(watch, INTERVAL, root);
    }
};
