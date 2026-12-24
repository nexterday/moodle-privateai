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
 * Cards and practice questions made by a study tool.
 *
 * @module     local_privateai/study_result
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import {flip} from 'local_privateai/flashcards';

/**
 * Check the answer to a practice question.
 *
 * @param {HTMLElement} item Question.
 * @returns {Promise<void>}
 */
export const check = async(item) => {
    const chosen = item.querySelector('input:checked');
    if (!chosen) {
        return;
    }
    const [correct, incorrect] = await getStrings([
        {key: 'study:correct', component: 'local_privateai'},
        {key: 'study:incorrect', component: 'local_privateai'},
    ]);
    const feedback = item.querySelector('[data-region="feedback"]');
    feedback.querySelector('[data-region="verdict"]').textContent = chosen.dataset.correct === '1' ? correct : incorrect;
    feedback.hidden = false;
    item.querySelectorAll('input').forEach((input) => {
        input.disabled = true;
    });
};

/**
 * Listen to the cards and questions in a region. Call it once; results can come and go inside.
 *
 * @param {HTMLElement} region Region.
 */
export const init = (region) => {
    region.addEventListener('click', (e) => {
        const target = e.target.closest('[data-action="flip"], [data-action="check"]');
        if (!target) {
            return;
        }
        if (target.dataset.action === 'flip') {
            flip(target);
        } else {
            check(target.closest('[data-region="practice-question"]')).catch(window.console.error);
        }
    });
};
