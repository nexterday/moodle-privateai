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
 * Wizard "Make a video": shows one step of the form at a time.
 *
 * @module     local_aivideo/wizard
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Start.
 */
export const init = () => {
    const strip = document.querySelector('[data-region="lav-wizard"]');
    const steps = [...document.querySelectorAll('form.mform section[data-step]')];
    if (!strip || !steps.length) {
        return;
    }
    const form = steps[0].closest('form');
    const buttons = [...strip.querySelectorAll('[data-action="lav-step"]')];
    const submit = form.querySelector('[name="submitbutton"]');
    const template = strip.querySelector('[data-region="lav-buttons"]');

    /**
     * Show a step.
     *
     * @param {Number} index Step.
     * @param {Boolean} focus Whether to move the focus to its heading.
     */
    const show = (index, focus = true) => {
        steps.forEach((step, i) => {
            step.hidden = i !== index;
            buttons[i].classList.toggle('btn-primary', i === index);
            buttons[i].classList.toggle('btn-outline-secondary', i !== index);
            if (i === index) {
                buttons[i].setAttribute('aria-current', 'step');
            } else {
                buttons[i].removeAttribute('aria-current');
            }
        });
        submit.hidden = index < steps.length - 1;
        if (focus) {
            steps[index].querySelector('h3').focus();
        }
    };

    steps.forEach((step, i) => {
        step.append(template.content.cloneNode(true));
        const back = step.querySelector('[data-action="lav-back"]');
        const next = step.querySelector('[data-action="lav-next"]');
        back.hidden = i === 0;
        next.hidden = i === steps.length - 1;
        back.addEventListener('click', () => show(i - 1));
        next.addEventListener('click', () => show(i + 1));
        buttons[i].addEventListener('click', () => show(i));
    });
    // The enter key goes on to the next step. It would send the unfinished form otherwise.
    steps[0].addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.matches('input[type="text"]')) {
            e.preventDefault();
            show(1);
        }
    });

    strip.hidden = false;
    show(Math.max(0, steps.findIndex((step) => step.querySelector('.is-invalid'))), false);
};
