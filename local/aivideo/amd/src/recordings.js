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
 * Recordings of a course: follows running transcripts until they end.
 *
 * @module     local_aivideo/recordings
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';

/** @type {Number} Milliseconds between two looks. */
const INTERVAL = 10000;

/**
 * Ask for the state of all running jobs, and go on while there are any.
 *
 * @param {HTMLElement} root Page.
 */
const watch = async(root) => {
    const running = [...root.querySelectorAll('[data-region="lav-status"][data-active]')];
    if (!running.length) {
        return;
    }
    if (!document.hidden) {
        const pending = new Pending('local_aivideo/recordings:watch');
        try {
            const jobs = await Promise.all(Ajax.call(running.map((node) => ({
                methodname: 'local_aivideo_get_job_status',
                args: {jobid: node.dataset.jobid},
            }))));
            await Promise.all(jobs.map(async(job, i) => {
                const {html} = await Templates.renderForPromise('local_aivideo/job_status', job);
                running[i].outerHTML = html;
            }));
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
 * Follow the running jobs in a part of a page.
 *
 * @param {HTMLElement} root Element with job states.
 */
export const follow = (root) => {
    window.setTimeout(watch, INTERVAL, root);
};

/**
 * Start.
 */
export const init = () => {
    const root = document.querySelector('[data-region="lav-recordings"]');
    if (root) {
        follow(root);
    }
};
