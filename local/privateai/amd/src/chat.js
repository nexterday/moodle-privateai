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
 * Chat controller shared by the full page assistant and the course drawer.
 *
 * Answers stream over a POST request (server-sent events). When the web server holds streamed text back, the browser asks
 * for the text so far once per second instead. With streaming off, the local_privateai_ask web service is used.
 * Streamed text is shown as plain text and replaced by the server's cleaned HTML when the answer is complete.
 *
 * @module     local_privateai/chat
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {isSignedOut} from 'local_privateai/session';
import Config from 'core/config';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getStrings} from 'core/str';
import {init as listenToMaps} from 'local_privateai/concept_map';
import {addButton as addTeacherButton} from 'local_privateai/ask_teacher';
import {addButton as addReportButton} from 'local_privateai/report_answer';
import {flip} from 'local_privateai/flashcards';
import {init as showEarlierSources, show as showSources} from 'local_privateai/passages';
import {open, readEvents} from 'local_privateai/sse';
import {check as checkPractice} from 'local_privateai/study_result';

/**
 * Call a web service and return a native promise (core/ajax returns jQuery promises without finally()).
 *
 * @param {String} methodname Function name.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Render a template and return a native promise.
 *
 * @param {String} name Template.
 * @param {Object} context Context.
 * @returns {Promise}
 */
const render = (name, context) => Promise.resolve(Templates.renderForPromise(name, context));

/** @type {Number} Milliseconds without a word before people read that it takes longer. */
const SLOW_AFTER = 6000;

/** @type {Object} Language strings, loaded once. */
let strings = null;

/**
 * Load the strings the chat needs.
 *
 * @returns {Promise<Object>}
 */
const loadStrings = async() => {
    if (strings) {
        return strings;
    }
    const keys = ['thinking', 'error:generic', 'error:signedout', 'usingtool', 'cleared', 'study:working',
        'coach:question', 'chat:slow', 'chat:slowmany', 'chat:stop', 'chat:stopped', 'chat:stoppedlater'];
    const values = await getStrings(keys.map((key) => ({key, component: 'local_privateai'})));
    strings = {};
    keys.forEach((key, i) => {
        strings[key] = values[i];
    });
    return strings;
};

/**
 * Random id for an answer the browser polls.
 *
 * @returns {String}
 */
const randomId = () => Array.from(window.crypto.getRandomValues(new Uint8Array(16)),
    (byte) => byte.toString(16).padStart(2, '0')).join('');

/**
 * Wait.
 *
 * @param {Number} ms Milliseconds.
 * @returns {Promise}
 */
const sleep = (ms) => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
});

/**
 * One chat panel.
 */
class Chat {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Panel root.
     */
    constructor(root) {
        this.root = root;
        this.messages = root.querySelector('[data-region="messages"]');
        this.input = root.querySelector('[data-region="input"]');
        this.form = root.querySelector('[data-region="form"]');
        this.busy = false;
        this.register();
        // The messages have to be there when the connection is not.
        loadStrings().catch(() => null);
    }

    /**
     * Current scope and mode.
     *
     * @returns {Object}
     */
    scope() {
        return {
            courseid: parseInt(this.root.dataset.courseid, 10) || 0,
            cmid: parseInt(this.root.dataset.cmid, 10) || 0,
            mode: this.root.dataset.mode || '',
        };
    }

    /**
     * Event listeners.
     */
    register() {
        this.form.addEventListener('submit', (e) => {
            e.preventDefault();
            this.ask(this.input.value);
        });
        this.input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                this.ask(this.input.value);
            }
        });
        this.root.addEventListener('click', (e) => {
            const target = e.target.closest('[data-action]');
            if (!target || !this.root.contains(target)) {
                return;
            }
            const action = target.dataset.action;
            if (action === 'suggest') {
                this.ask(target.textContent.trim());
            } else if (action === 'stop') {
                this.stopWaiting();
            } else if (action === 'clear') {
                this.clear();
            } else if (action === 'study') {
                this.study(target.dataset.tool);
            } else if (action === 'coach') {
                this.coach();
            } else if (action === 'flip') {
                flip(target);
            } else if (action === 'check') {
                checkPractice(target.closest('[data-region="practice-question"]')).catch(Notification.exception);
            }
        });
        this.root.addEventListener('change', (e) => {
            if (e.target.dataset.action === 'socratic') {
                this.root.dataset.mode = e.target.checked ? 'socratic' : 'tutor';
            } else if (e.target.dataset.action === 'course') {
                const url = new URL(Config.wwwroot + '/local/privateai/index.php');
                if (parseInt(e.target.value, 10)) {
                    url.searchParams.set('courseid', e.target.value);
                }
                window.location.href = url.toString();
            }
        });
        this.scrollDown();
    }

    /**
     * Add a message bubble.
     *
     * @param {String} role user or assistant.
     * @param {String} text Plain text.
     * @returns {Object} Elements: wrapper and bubble.
     */
    addMessage(role, text) {
        const wrapper = document.createElement('div');
        wrapper.className = 'local-privateai-msg local-privateai-msg-' + role;
        const bubble = document.createElement('div');
        bubble.className = 'local-privateai-bubble';
        bubble.textContent = text;
        wrapper.appendChild(bubble);
        this.messages.appendChild(wrapper);
        this.scrollDown();
        return {wrapper, bubble};
    }

    /**
     * Show calculations above the words of the model.
     *
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {Array} cards All calculations of this answer so far.
     */
    async showCards(wrapper, cards) {
        const key = JSON.stringify(cards || []);
        if (!cards || !cards.length || wrapper.dataset.cards === key) {
            return;
        }
        wrapper.dataset.cards = key;
        const parts = await Promise.all(cards.map((card) => render('local_privateai/calculation', card)));
        if (wrapper.dataset.cards !== key) {
            // More was calculated meanwhile.
            return;
        }
        wrapper.querySelectorAll('.local-privateai-calcs').forEach((el) => el.remove());
        const box = document.createElement('div');
        box.className = 'local-privateai-calcs';
        box.innerHTML = parts.map((part) => part.html).join('');
        wrapper.prepend(box);
        this.scrollDown();
    }

    /**
     * Tell people who use a screen reader what happened. The conversation itself is silent, because a streamed answer would be
     * read out piece by piece.
     *
     * @param {String} text Text.
     */
    announce(text) {
        this.root.querySelector('[data-region="announce"]').textContent = text;
    }

    /**
     * Keep the newest message in view.
     */
    scrollDown() {
        this.messages.scrollTop = this.messages.scrollHeight;
    }

    /**
     * Make sure that the texts are there. Without them, the site cannot be reached: the panel is free again and says so.
     *
     * @returns {Promise<Boolean>}
     */
    async hasStrings() {
        try {
            await loadStrings();
            return true;
        } catch (error) {
            this.busy = false;
            Notification.exception(error);
            return false;
        }
    }

    /**
     * Ask a question.
     *
     * @param {String} question Question.
     * @param {Object} extra Extra parameters (mode, prompt).
     */
    async ask(question, extra = {}) {
        question = (question || '').trim();
        if (!question || this.busy) {
            return;
        }
        // Before anything is waited for, else a second press of Enter sends the question twice.
        this.busy = true;
        if (!await this.hasStrings()) {
            return;
        }
        this.input.value = '';
        this.addMessage('user', question);
        const {wrapper, bubble} = this.addMessage('assistant', '');
        bubble.classList.add('local-privateai-thinking');
        bubble.setAttribute('aria-busy', 'true');
        bubble.textContent = strings.thinking;
        this.announce(strings.thinking);
        const pending = new Pending('local_privateai/chat:ask');
        const params = Object.assign(this.scope(), extra, {question});
        this.wait(wrapper, pending);
        try {
            if (await isSignedOut()) {
                throw new Error(strings['error:signedout']);
            }
            if (this.root.dataset.streaming === 'live') {
                await this.stream(params, wrapper, bubble);
            } else if (this.root.dataset.streaming === 'poll') {
                await this.poll(params, wrapper, bubble);
            } else {
                const result = await Promise.race([call('local_privateai_ask', params), this.stopped]);
                await this.showCards(wrapper, result.cards);
                bubble.innerHTML = result.answerhtml;
                await showSources(wrapper, result.sources, result.nosource);
            }
            const actions = document.createElement('div');
            actions.className = 'local-privateai-actions';
            wrapper.append(actions);
            if (this.root.dataset.reportable) {
                await addReportButton(actions, params.courseid, question);
            }
            if (this.root.dataset.askteacher) {
                await addTeacherButton(actions, params.courseid, question);
            }
        } catch (error) {
            if (this.stop.signal.aborted) {
                bubble.textContent = strings[this.root.dataset.streaming === 'live' || this.root.dataset.streaming === 'poll'
                    ? 'chat:stopped' : 'chat:stoppedlater'];
                return;
            }
            // The browser's own words for a lost connection help nobody.
            bubble.textContent = error instanceof TypeError ? strings['error:generic'] : error.message || strings['error:generic'];
            wrapper.classList.add('local-privateai-msg-error');
            // Nobody should have to type a question twice.
            this.input.value = this.input.value || question;
            if (!error.message) {
                Notification.exception(error);
            }
        } finally {
            this.stopNotice();
            bubble.classList.remove('local-privateai-thinking', 'local-privateai-streaming');
            bubble.removeAttribute('aria-busy');
            this.announce(bubble.textContent);
            this.busy = false;
            this.scrollDown();
            this.input.focus();
            pending.resolve();
        }
    }

    /**
     * Prepare the notice for an answer that takes long, and the way to stop it.
     *
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {Pending} pending Pending task of the question.
     */
    wait(wrapper, pending) {
        this.stop = new AbortController();
        this.stopped = new Promise((resolve, reject) => {
            this.stop.signal.addEventListener('abort', () => reject(new Error('stopped')));
        });
        // Without a listener, stopping a streamed answer would count as an error nobody handled.
        this.stopped.catch(() => null);
        this.slowTimer = window.setTimeout(() => this.showNotice(wrapper, pending), SLOW_AFTER);
    }

    /**
     * Say that the answer takes longer.
     *
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {Pending} pending Pending task of the question.
     */
    async showNotice(wrapper, pending) {
        const timer = this.slowTimer;
        const state = await Promise.race([call('local_privateai_waiting', {}).catch(() => null), sleep(1000)]);
        if (timer !== this.slowTimer) {
            // The first word arrived meanwhile.
            return;
        }
        const notice = document.createElement('div');
        notice.className = 'local-privateai-slow';
        const text = document.createElement('span');
        text.textContent = strings[state && state.many ? 'chat:slowmany' : 'chat:slow'];
        this.announce(text.textContent);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-secondary btn-sm';
        button.dataset.action = 'stop';
        button.textContent = strings['chat:stop'];
        notice.append(text, button);
        wrapper.appendChild(notice);
        this.scrollDown();
        // The page can be used while the answer is on its way.
        pending.resolve();
    }

    /**
     * Take the notice away, because the first word is there or the question ended.
     */
    stopNotice() {
        window.clearTimeout(this.slowTimer);
        this.slowTimer = null;
        this.messages.querySelectorAll('.local-privateai-slow').forEach((el) => el.remove());
    }

    /**
     * Stop waiting for the answer.
     */
    stopWaiting() {
        if (this.busy && this.stop) {
            this.stop.abort();
        }
    }

    /**
     * Stream an answer.
     *
     * @param {Object} params Parameters.
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {HTMLElement} bubble Bubble.
     */
    async stream(params, wrapper, bubble) {
        const body = await open(params, this.stop.signal);
        if (!body) {
            throw new Error(strings['error:generic']);
        }
        let started = false;
        let complete = false;
        let failure = null;
        let cards = null;
        let sources = null;
        await readEvents(body, (type, data) => {
            if (type === 'cards') {
                cards = this.showCards(wrapper, data);
            } else if (type === 'tool') {
                bubble.textContent = strings.usingtool;
            } else if (type === 'token') {
                if (!started) {
                    started = true;
                    this.startWriting(bubble);
                }
                bubble.textContent += data;
                this.scrollDown();
            } else if (type === 'done') {
                complete = true;
                bubble.innerHTML = data.html;
                sources = showSources(wrapper, data.sources, data.nosource);
            } else if (type === 'error') {
                failure = data.message;
            }
        });
        await Promise.all([cards, sources]);
        if (failure || !complete) {
            // A proxy can close the connection as if the answer had ended. Half an answer must not look like a whole one.
            throw new Error(failure || strings['error:generic']);
        }
    }

    /**
     * Replace "Thinking" when the first words arrive.
     *
     * @param {HTMLElement} bubble Bubble.
     */
    startWriting(bubble) {
        this.stopNotice();
        bubble.textContent = '';
        bubble.classList.remove('local-privateai-thinking');
        bubble.classList.add('local-privateai-streaming');
    }

    /**
     * Show an answer by asking for the text so far. The request that writes the answer stays open in the background; if a
     * proxy ends it early, the answer is still collected here.
     *
     * @param {Object} params Parameters.
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {HTMLElement} bubble Bubble.
     */
    async poll(params, wrapper, bubble) {
        const pollid = randomId();
        let closed = false;
        let last = null;
        const listen = async() => {
            try {
                const body = await open({...params, pollid});
                if (body) {
                    await readEvents(body, (type, data) => {
                        if (type === 'done') {
                            last = {state: 'done', ...data};
                        } else if (type === 'error') {
                            last = {state: 'failed', message: data.message};
                        }
                    });
                }
            } catch (error) {
                // The answer is collected with its poll id below.
                closed = true;
            }
            closed = true;
        };
        const request = listen();
        let failures = 0;
        for (;;) {
            try {
                await Promise.race([sleep(1000), this.stopped, ...(closed ? [] : [request])]);
            } catch (error) {
                await call('local_privateai_stop_answer', {pollid}).catch(() => null);
                throw error;
            }
            // Also after the request brought the end: this shows calculations and removes the text from the server.
            const part = await call('local_privateai_stream_poll', {pollid}).catch(() => null);
            failures = part ? 0 : failures + 1;
            if (part) {
                await this.showCards(wrapper, part.cards);
            }
            const end = last || (part && ['done', 'failed'].includes(part.state) ? part : null);
            if (end && end.state === 'done') {
                bubble.innerHTML = end.html;
                await showSources(wrapper, end.sources, end.nosource);
                return;
            }
            if (end || failures > 3 || (closed && part && part.state === 'waiting')) {
                throw new Error((end && end.message) || strings['error:generic']);
            }
            if (part && part.text) {
                this.startWriting(bubble);
                bubble.textContent = part.text;
                this.scrollDown();
            }
        }
    }

    /**
     * Delete the conversation.
     */
    async clear() {
        if (!await this.hasStrings()) {
            return;
        }
        const pending = new Pending('local_privateai/chat:clear');
        try {
            await call('local_privateai_clear_conversation', {courseid: this.scope().courseid});
            this.messages.querySelectorAll('.local-privateai-msg:not(.local-privateai-welcome)').forEach((el) => el.remove());
            this.addMessage('assistant', strings.cleared);
            this.announce(strings.cleared);
            this.input.focus();
        } catch (error) {
            Notification.exception(error);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Run a study tool.
     *
     * @param {String} tool Tool.
     */
    async study(tool) {
        if (this.busy) {
            return;
        }
        this.busy = true;
        if (!await this.hasStrings()) {
            return;
        }
        const {wrapper, bubble} = this.addMessage('assistant', strings['study:working']);
        bubble.classList.add('local-privateai-thinking');
        const pending = new Pending('local_privateai/chat:study');
        const scope = this.scope();
        try {
            const result = await call('local_privateai_study_tool', {tool, courseid: scope.courseid, cmid: scope.cmid,
                topic: this.input.value.trim(), count: tool === 'summary' ? 1 : 6});
            const uniqid = 's' + Date.now();
            const context = {
                uniqid,
                html: result.html,
                sources: result.sources,
                flashcards: tool === 'flashcards' ? result.items.map((item, i) => ({n: i + 1, front: item.front, back: item.back}))
                    : [],
                practice: tool === 'practice' ? result.items.map((item, i) => ({
                    n: i + 1,
                    question: item.question,
                    explanation: item.explanation,
                    options: item.options.map((text, index) => ({text, index, correct: index === item.correct})),
                })) : [],
            };
            const {html, js} = await render('local_privateai/study_result', context);
            bubble.classList.remove('local-privateai-thinking');
            await Templates.replaceNodeContents(bubble, html, js);
            wrapper.classList.add('local-privateai-msg-wide');
        } catch (error) {
            bubble.classList.remove('local-privateai-thinking');
            bubble.textContent = error.message || strings['error:generic'];
        } finally {
            this.busy = false;
            this.scrollDown();
            pending.resolve();
        }
    }

    /**
     * Explain the missed questions of the reviewed quiz attempt.
     */
    async coach() {
        if (this.busy) {
            return;
        }
        this.busy = true;
        if (!await this.hasStrings()) {
            return;
        }
        this.addMessage('user', strings['coach:question']);
        const {wrapper, bubble} = this.addMessage('assistant', strings.thinking);
        bubble.classList.add('local-privateai-thinking');
        const pending = new Pending('local_privateai/chat:coach');
        try {
            const result = await call('local_privateai_explain_attempt', {attemptid: parseInt(this.root.dataset.attemptid, 10)});
            bubble.innerHTML = result.answerhtml;
            await showSources(wrapper, result.sources, result.nosource);
        } catch (error) {
            bubble.textContent = error.message || strings['error:generic'];
        } finally {
            bubble.classList.remove('local-privateai-thinking');
            this.busy = false;
            this.scrollDown();
            pending.resolve();
        }
    }
}

/**
 * Start a chat panel.
 *
 * @param {String|HTMLElement} target Selector or element.
 * @returns {Chat|null}
 */
export const init = (target) => {
    const root = typeof target === 'string' ? document.querySelector(target) : target;
    if (!root || root.dataset.lpaiReady) {
        return null;
    }
    root.dataset.lpaiReady = '1';
    listenToMaps();
    showEarlierSources(root);
    return new Chat(root);
};
