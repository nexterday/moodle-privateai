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
 * Fills the settings form with the texts of the chosen template. What a teacher wrote is never replaced.
 *
 * @module     mod_aisimulator/template_picker
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const TEXTS = ['role', 'situation', 'briefing', 'goals'];

/**
 * All fields a template can fill.
 *
 * @param {HTMLFormElement} form Form.
 * @param {Object} template Template.
 * @returns {Array[]} Pairs of a field and its value.
 */
const pairs = (form, template) => {
    const list = [...TEXTS, 'maxturns', 'usecourse'].map((name) => [form.elements[name], String(template[name])]);
    for (let i = 0; form.elements[`critname[${i}]`]; i++) {
        const criterion = template.criteria[i] ?? {title: '', description: '', points: 10};
        list.push([form.elements[`critname[${i}]`], criterion.title]);
        list.push([form.elements[`critabout[${i}]`], criterion.description]);
        list.push([form.elements[`critpoints[${i}]`], String(criterion.points)]);
    }
    return list.filter(([field]) => field);
};

/**
 * Text in the form in which it can be compared. Browsers and servers write line breaks differently.
 *
 * @param {String} text Text.
 * @returns {String}
 */
const plain = (text) => text.replace(/\r\n?/g, '\n').trim();

/**
 * Start.
 */
export const init = () => {
    const data = document.querySelector('[data-region="asim-templates"]');
    const form = data?.closest('form');
    const picker = form?.elements.template;
    if (!picker) {
        return;
    }
    const templates = JSON.parse(data.textContent);
    const about = form.querySelector('[data-region="asim-about"]');
    let current = templates[picker.value];
    about.textContent = current.about;
    picker.addEventListener('change', () => {
        const before = pairs(form, current);
        current = templates[picker.value];
        pairs(form, current).forEach(([field, value], i) => {
            if (plain(field.value) === '' || plain(field.value) === plain(before[i][1])) {
                field.value = value;
                field.dispatchEvent(new Event('change', {bubbles: true}));
            }
        });
        about.textContent = current.about;
    });
};
