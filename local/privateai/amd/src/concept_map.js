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
 * Concept maps: choosing an idea shows what it is connected with.
 *
 * @module     local_privateai/concept_map
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Boolean} Whether the page listens already. */
let listening = false;

/**
 * Choose an idea, or let go of it when it is chosen already.
 *
 * @param {Element} idea Idea.
 */
const choose = (idea) => {
    const map = idea.closest('[data-region="lpai-map"]');
    const chosen = idea.getAttribute('aria-pressed') !== 'true';
    const id = idea.dataset.id;
    const near = new Set([id]);
    const touches = (node) => node.dataset.from === id || node.dataset.to === id;
    map.querySelectorAll('.local-privateai-map-link').forEach((link) => {
        if (touches(link)) {
            near.add(link.dataset.from).add(link.dataset.to);
        }
        link.classList.toggle('local-privateai-map-faded', chosen && !touches(link));
    });
    map.querySelectorAll('[data-action="lpai-map-idea"]').forEach((node) => {
        node.setAttribute('aria-pressed', chosen && node === idea ? 'true' : 'false');
        node.classList.toggle('local-privateai-map-faded', chosen && !near.has(node.dataset.id));
    });
    const list = document.createElement('ul');
    list.append(...[...map.querySelectorAll('[data-region="lpai-map-links"] > li')].filter(touches)
        .map((item) => item.cloneNode(true)));
    map.querySelector('[data-region="lpai-map-about"]').replaceChildren(...(chosen ? [list] : []));
};

/**
 * Listen for every map on the page, also for those added later.
 */
export const init = () => {
    if (listening) {
        return;
    }
    listening = true;
    document.addEventListener('click', (e) => {
        const idea = e.target.closest('[data-action="lpai-map-idea"]');
        if (idea) {
            choose(idea);
        }
    });
    document.addEventListener('keydown', (e) => {
        const idea = e.target.closest('[data-action="lpai-map-idea"]');
        if (idea && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            choose(idea);
        }
    });
};
