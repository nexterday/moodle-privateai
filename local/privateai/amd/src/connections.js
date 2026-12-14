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
 * Knowledge source preview and mapping suggestions on the connection form.
 *
 * @module     local_privateai/connections
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import {getString} from 'core/str';

/** @type {Object} Field name candidates for each mapping slot. */
const GUESSES = {
    'map_id': ['id', 'uuid', 'key', 'code', 'identifier'],
    'map_title': ['title', 'name', 'subject', 'heading', 'label'],
    'map_text': ['text', 'content', 'body', 'description', 'abstract', 'summary'],
    'map_url': ['url', 'link', 'href', 'permalink'],
    'map_updated': ['updated', 'modified', 'updated_at', 'timemodified', 'lastmodified'],
};

/**
 * Suggest mappings for empty fields from the first record.
 *
 * @param {Object} record Sample record.
 * @returns {String[]} Field names that were filled.
 */
const suggest = (record) => {
    const filled = [];
    if (!record || typeof record !== 'object') {
        return filled;
    }
    const keys = Object.keys(record);
    Object.entries(GUESSES).forEach(([field, candidates]) => {
        const input = document.querySelector('[name="' + field + '"]');
        if (!input || (input.value.trim() !== '' && !['id', 'title', 'text'].includes(input.value.trim()))) {
            return;
        }
        const match = candidates.map((c) => keys.find((k) => k.toLowerCase() === c)).find((k) => k);
        if (match && input.value !== match) {
            input.value = match;
            filled.push(field);
        }
    });
    return filled;
};

/**
 * Start.
 */
export const init = () => {
    const button = document.querySelector('[data-action="lpai-preview"]');
    const region = document.querySelector('[data-region="lpai-result"]');
    if (!button || !region) {
        return;
    }
    button.addEventListener('click', async() => {
        const pending = new Pending('local_privateai/connections:preview');
        button.disabled = true;
        region.className = 'local-privateai-result';
        region.textContent = await getString('setup:checking', 'local_privateai');
        try {
            const result = await Promise.resolve(Ajax.call([{methodname: 'local_privateai_admin_check',
                args: {action: 'preview', connectionid: parseInt(button.dataset.connectionid, 10), value: ''}}])[0]);
            region.className = 'local-privateai-result alert ' + (result.ok ? 'alert-success' : 'alert-danger');
            region.replaceChildren();
            const summary = document.createElement('p');
            summary.textContent = result.message;
            region.appendChild(summary);
            if (result.ok) {
                const data = JSON.parse(result.data);
                const filled = suggest((data.records || [])[0]);
                if (filled.length) {
                    const note = document.createElement('p');
                    note.textContent = await getString('conn:suggested', 'local_privateai', filled.join(', ').replace(/map_/g, ''));
                    region.appendChild(note);
                }
                ['records', 'documents'].forEach((key) => {
                    const heading = document.createElement('strong');
                    heading.textContent = key;
                    const pre = document.createElement('pre');
                    pre.textContent = JSON.stringify(data[key], null, 2);
                    region.append(heading, pre);
                });
            }
        } catch (error) {
            region.className = 'local-privateai-result alert alert-danger';
            region.textContent = error.message || String(error);
        } finally {
            button.disabled = false;
            pending.resolve();
        }
    });
};
