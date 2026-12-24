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
 * The assistant in the Moodle App. The app runs this file with the page as "this".
 *
 * @package    local_privateai_mobile
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const page = this;
const site = page.CoreSitesProvider.getCurrentSite();
const given = page.CONTENT_OTHERDATA;
const read = (value) => typeof value === 'string' ? JSON.parse(value) : value;
const texts = read(given.texts);
const options = {getFromCache: false, saveToCache: false, emergencyCache: false, skipQueue: true};
const pause = (time) => new Promise((resolve) => setTimeout(resolve, time));

// Milliseconds between two looks at the answer, and looks without a sign of life before the page gives up.
const INTERVAL = 1200;
const PATIENCE = 25;

let current = '';
let stopping = false;

page.name = given.name;
page.resting = given.resting;
page.turns = read(given.turns);
page.socratic = Number(given.socratic) === 1;
page.question = '';
page.busy = false;

const randomId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');

/**
 * Collect an answer until it is complete.
 *
 * @param {Object} turn Turn that shows it.
 * @param {string} id Id of the request.
 * @param {Object} started Holds the error of the request that writes the answer.
 */
const collect = async(turn, id, started) => {
    let silent = 0;
    while (silent < PATIENCE) {
        await pause(INTERVAL);
        let answer = null;
        try {
            answer = await site.write('local_privateai_mobile_poll', {requestid: id, stop: stopping}, options);
            stopping = false;
        } catch (error) {
            // Phones lose the network for a moment. The answer waits on the server.
        }
        if (!answer || answer.state === 'waiting') {
            if (started.error) {
                throw started.error;
            }
            silent++;
            continue;
        }
        silent = 0;
        Object.assign(turn, {text: answer.text, html: answer.html, sources: answer.sources, nosource: answer.nosource,
            cards: answer.cards, items: answer.items, message: answer.message});
        if (answer.state !== 'writing') {
            turn.state = 'done';
            return;
        }
    }
    throw new Error(texts.offline);
};

// The answer stands above the buttons. On a phone it would be out of sight.
const showLast = () => {
    setTimeout(() => {
        const cards = document.querySelectorAll('.local-privateai-mobile ion-card[data-mine]');
        cards[cards.length - 1]?.scrollIntoView({block: 'center'});
    }, 200);
};

page.send = async(kind) => {
    const text = page.question.trim();
    if (page.busy || (kind === 'ask' && !text)) {
        return;
    }
    page.busy = true;
    stopping = false;
    current = randomId();
    if (text) {
        page.turns.push({mine: true, text: text, html: '', sources: [], cards: [], items: [], state: 'done'});
    }
    page.turns.push({mine: false, text: '', html: '', sources: [], cards: [], items: [], state: 'waiting'});
    // Read it back: the page watches the object in the list.
    const turn = page.turns[page.turns.length - 1];
    page.question = '';
    showLast();
    const started = {error: null};
    site.write('local_privateai_mobile_start', {requestid: current, kind: kind, courseid: Number(given.courseid), text: text,
        socratic: page.socratic}, options).catch((error) => {
        // Without a code the app stopped listening, which is usual for long answers. The server goes on.
        started.error = error && error.errorcode ? error : null;
    });
    try {
        await collect(turn, current, started);
    } catch (error) {
        turn.message = (error && error.message) || texts.failed;
        turn.state = 'done';
    }
    page.busy = false;
    showLast();
};

page.stop = () => {
    stopping = true;
};

page.clear = async() => {
    if (!window.confirm(texts.confirm)) {
        return;
    }
    try {
        await site.write('local_privateai_clear_conversation', {courseid: Number(given.courseid)}, options);
        page.turns = [];
    } catch (error) {
        page.turns.push({mine: false, text: '', html: '', sources: [], cards: [], items: [], state: 'done',
            message: (error && error.message) || texts.failed});
    }
};
