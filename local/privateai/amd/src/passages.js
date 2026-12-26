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
 * Sources below an answer, and the dialogue that shows the passage behind a number.
 *
 * @module     local_privateai/passages
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Modal from 'core/modal';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';

/** @type {RegExp} Numbers in square brackets, such as [1], [1, 3] or [2-5]. */
const CITATION = /\[(\d{1,3}(?:\s*[,\-–]\s*\d{1,3})*)\]/g;

/** @type {String} Places where a number in brackets is no citation. */
const SKIP = 'a, button, code, pre, script, .MathJax, .filter_mathjaxloader_equation';

/**
 * Plain text for a place that takes HTML, such as the title of a dialogue.
 *
 * @param {String} text Text.
 * @returns {String} HTML.
 */
const asHtml = (text) => {
    const element = document.createElement('span');
    element.textContent = text;
    return element.innerHTML;
};

/**
 * Show a passage.
 *
 * @param {Object} source Source.
 * @param {HTMLElement} button Button, gets the focus back.
 */
const open = async(source, button) => {
    const pending = new Pending('local_privateai/passages:open');
    try {
        const passage = await Ajax.call([{methodname: 'local_privateai_get_passage',
            args: {type: source.type, id: source.id, hash: source.hash}}])[0];
        const {html} = await Templates.renderForPromise('local_privateai/passage', {
            text: passage.text,
            changed: passage.state === 'changed',
            gone: passage.state === 'gone',
            url: passage.url,
            label: passage.label || source.label,
        });
        await Modal.create({
            title: await getString('passage:title', 'local_privateai', asHtml(passage.label || source.label)),
            body: html,
            show: true,
            removeOnClose: true,
            returnElement: button,
        });
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * The numbers of one part of a citation. Small models write a range, such as 2-5.
 *
 * @param {String} part Number or range.
 * @param {Map} known Sources, by number.
 * @returns {Number[]} Empty for a range that names no sources, such as an interval in a formula.
 */
const expand = (part, known) => {
    const ends = part.split(/[-–]/).map(Number);
    if (ends.length === 1) {
        return ends;
    }
    const [first, last] = ends;
    const isrange = ends.length === 2 && first > 0 && last > first && known.has(first) && known.has(last);
    return isrange ? Array.from({length: last - first + 1}, (_, i) => first + i) : [];
};

/**
 * Turn the numbers in an answer into buttons.
 *
 * @param {HTMLElement} bubble Answer.
 * @param {Map} known Sources that can be opened, by number.
 * @returns {Set} Numbers the answer names.
 */
const link = (bubble, known) => {
    const cited = new Set();
    const walker = document.createTreeWalker(bubble, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) {
        if (!walker.currentNode.parentElement.closest(SKIP) && walker.currentNode.data.includes('[')) {
            nodes.push(walker.currentNode);
        }
    }
    nodes.forEach((node) => {
        const parts = document.createDocumentFragment();
        let end = 0;
        for (const match of node.data.matchAll(CITATION)) {
            const numbers = match[1].split(',').flatMap((part) => expand(part, known));
            numbers.filter((number) => known.has(number)).forEach((number) => cited.add(number));
            if (!numbers.some((number) => known.has(number) && known.get(number).hash)) {
                // A number without a source stays plain text.
                continue;
            }
            parts.append(node.data.slice(end, match.index), '[');
            numbers.forEach((number, i) => {
                parts.append(i ? ', ' : '');
                const source = known.get(number);
                if (!source || !source.hash) {
                    parts.append(String(number));
                    return;
                }
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-link local-privateai-source';
                button.dataset.action = 'passage';
                button.dataset.index = number;
                button.textContent = number;
                button.setAttribute('aria-label', number + ': ' + source.label);
                parts.append(button);
            });
            parts.append(']');
            end = match.index + match[0].length;
        }
        if (end) {
            parts.append(node.data.slice(end));
            node.replaceWith(parts);
        }
    });
    return cited;
};

/**
 * Show the sources of a complete answer: those it names first, then what else was found.
 *
 * @param {HTMLElement} wrapper Message.
 * @param {Object[]} sources Sources.
 * @param {Boolean} nosource Whether the answer names none.
 */
export const show = async(wrapper, sources, nosource) => {
    const known = new Map(sources.map((source) => [source.index, source]));
    const cited = link(wrapper.querySelector('.local-privateai-bubble'), known);
    const item = (source) => ({...source, own: source.index === 0, canopen: !!source.hash});
    const named = sources.filter((source) => source.index === 0 || cited.has(source.index));
    const places = new Set(named.map((source) => source.url + source.label));
    const found = sources.filter((source) => {
        const place = source.url + source.label;
        const isnew = !named.includes(source) && !places.has(place);
        places.add(place);
        return isnew;
    });
    wrapper.querySelectorAll('[data-region="sources"]').forEach((el) => el.remove());
    if (sources.length || nosource) {
        const {html} = await Templates.renderForPromise('local_privateai/sources', {
            nosource,
            hascited: named.length > 0,
            cited: named.map(item),
            hasfound: found.length > 0,
            found: found.map(item),
        });
        wrapper.querySelector('.local-privateai-bubble').insertAdjacentHTML('afterend', html);
    }
    wrapper.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="passage"]');
        if (button) {
            open(known.get(Number(button.dataset.index)), button);
        }
    });
};

/**
 * Show the sources of earlier answers on a page.
 *
 * @param {HTMLElement} root Where the messages are.
 */
export const init = async(root) => {
    const pending = new Pending('local_privateai/passages:init');
    await Promise.all([...root.querySelectorAll('[data-sources]')].map((el) =>
        show(el.closest('.local-privateai-msg'), JSON.parse(el.dataset.sources || '[]'), !!el.dataset.nosource)));
    pending.resolve();
};
