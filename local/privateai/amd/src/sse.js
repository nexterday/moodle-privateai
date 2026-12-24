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
 * Requests to stream.php and the server-sent events they return.
 *
 * @module     local_privateai/sse
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';

/**
 * Send a request to the streaming endpoint.
 *
 * @param {Object} params Parameters.
 * @param {AbortSignal|undefined} signal Ends the request early.
 * @returns {Promise<ReadableStream|null>} Body, or null when the request was refused.
 */
export const open = async(params, signal = undefined) => {
    const body = new FormData();
    body.append('sesskey', Config.sesskey);
    Object.keys(params).forEach((key) => body.append(key, params[key]));
    const response = await fetch(Config.wwwroot + '/local/privateai/stream.php', {
        method: 'POST',
        body,
        credentials: 'same-origin',
        signal,
        headers: {Accept: 'text/event-stream'},
    });
    return response.ok ? response.body : null;
};

/**
 * Parse server-sent events from a response body.
 *
 * @param {ReadableStream} body Body.
 * @param {Function} onEvent Called with (type, data).
 */
export const readEvents = async(body, onEvent) => {
    const reader = body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    for (;;) {
        const {value, done} = await reader.read();
        if (done) {
            break;
        }
        buffer += decoder.decode(value, {stream: true});
        let boundary = buffer.indexOf('\n\n');
        while (boundary !== -1) {
            const block = buffer.slice(0, boundary);
            buffer = buffer.slice(boundary + 2);
            let type = 'message';
            let data = '';
            block.split('\n').forEach((line) => {
                if (line.startsWith('event:')) {
                    type = line.slice(6).trim();
                } else if (line.startsWith('data:')) {
                    data += line.slice(5).trim();
                }
            });
            if (data !== '') {
                onEvent(type, JSON.parse(data));
            }
            boundary = buffer.indexOf('\n\n');
        }
    }
};

/**
 * Test whether events arrive one by one. The server sends five, 0.3 seconds apart; a web server that holds them back
 * delivers all of them together.
 *
 * @returns {Promise<Boolean>} True when streaming works.
 */
export const arrivesLive = async() => {
    const body = await open({probe: 1});
    if (!body) {
        return false;
    }
    const times = [];
    await readEvents(body, (type) => {
        if (type === 'probe') {
            times.push(performance.now());
        }
    });
    return times.length === 5 && times[4] - times[0] > 600;
};
