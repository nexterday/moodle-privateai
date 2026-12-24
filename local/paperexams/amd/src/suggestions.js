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
 * Puts one suggested result into the rubric or marking guide. There is no button for all of them: a teacher decides about each.
 *
 * @module     local_paperexams/suggestions
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {exception as showException} from 'core/notification';
import {getString} from 'core/str';

const SELECTORS = {
    REGION: '[data-region="local-paperexams-suggestions"]',
    STATUS: '[data-region="local-paperexams-status"]',
    BUTTON: '[data-action="local-paperexams-use"]',
};

/**
 * Fill in the result of a criterion.
 *
 * @param {DOMStringMap} data Data of the button.
 * @returns {Boolean} False when the form has no such field.
 */
const fill = (data) => {
    const prefix = `advancedgrading[criteria][${data.criterion}]`;
    if (Number(data.level)) {
        const radio = document.querySelector(`input[type="radio"][name="${prefix}[levelid]"][value="${data.level}"]`);
        // A click on the chosen level would take it back.
        if (radio && !radio.checked) {
            (radio.closest('.level') ?? radio).click();
        }
        return radio !== null;
    }
    const score = document.querySelector(`input[name="${prefix}[score]"]`);
    if (score) {
        score.value = data.points;
        score.dispatchEvent(new Event('input', {bubbles: true}));
        score.dispatchEvent(new Event('change', {bubbles: true}));
    }
    return score !== null;
};

/**
 * Listen to the buttons.
 */
export const init = () => {
    const region = document.querySelector(SELECTORS.REGION);
    region?.addEventListener('click', (e) => {
        const button = e.target.closest(SELECTORS.BUTTON);
        if (!button) {
            return;
        }
        const pending = new Pending('local_paperexams/suggestions');
        getString(fill(button.dataset) ? 'suggest:used' : 'suggest:nofield', 'local_paperexams', button.dataset.name)
            .then((text) => {
                region.querySelector(SELECTORS.STATUS).textContent = text;
                return text;
            })
            .catch(showException)
            .finally(() => pending.resolve());
    });
};
