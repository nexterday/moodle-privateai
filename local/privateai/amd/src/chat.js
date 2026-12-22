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
import Config from 'core/config';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getStrings} from 'core/str';
import {open, readEvents} from 'local_privateai/sse';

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
    const keys = ['thinking', 'error:generic', 'usingtool', 'cleared', 'study:correct', 'study:incorrect', 'study:working',
        'coach:question', 'sourceslabel'];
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
            } else if (action === 'clear') {
                this.clear();
            } else if (action === 'study') {
                this.study(target.dataset.tool);
            } else if (action === 'coach') {
                this.coach();
            } else if (action === 'flip') {
                const back = target.querySelector('.local-privateai-card-back');
                const front = target.querySelector('.local-privateai-card-front');
                const flipped = target.getAttribute('aria-pressed') === 'true';
                target.setAttribute('aria-pressed', flipped ? 'false' : 'true');
                back.hidden = flipped;
                front.hidden = !flipped;
            } else if (action === 'check') {
                this.checkPractice(target.closest('[data-region="practice-question"]'));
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
     * Show the sources under an answer.
     *
     * @param {HTMLElement} wrapper Message wrapper.
     * @param {Array} sources Sources.
     */
    showSources(wrapper, sources) {
        wrapper.querySelectorAll('.local-privateai-sources').forEach((el) => el.remove());
        if (!sources || !sources.length) {
            return;
        }
        const list = document.createElement('ol');
        list.className = 'local-privateai-sources';
        list.setAttribute('aria-label', strings.sourceslabel);
        sources.forEach((source) => {
            const item = document.createElement('li');
            item.value = source.index;
            if (source.url) {
                const link = document.createElement('a');
                link.href = source.url;
                link.textContent = source.label;
                item.appendChild(link);
            } else {
                item.textContent = source.label;
            }
            list.appendChild(item);
        });
        wrapper.appendChild(list);
    }

    /**
     * Keep the newest message in view.
     */
    scrollDown() {
        this.messages.scrollTop = this.messages.scrollHeight;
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
        await loadStrings();
        this.busy = true;
        this.input.value = '';
        this.addMessage('user', question);
        const {wrapper, bubble} = this.addMessage('assistant', '');
        bubble.classList.add('local-privateai-thinking');
        bubble.setAttribute('aria-busy', 'true');
        bubble.textContent = strings.thinking;
        const pending = new Pending('local_privateai/chat:ask');
        const params = Object.assign(this.scope(), extra, {question});
        try {
            if (this.root.dataset.streaming === 'live') {
                await this.stream(params, wrapper, bubble);
            } else if (this.root.dataset.streaming === 'poll') {
                await this.poll(params, wrapper, bubble);
            } else {
                const result = await call('local_privateai_ask', params);
                bubble.innerHTML = result.answerhtml;
                this.showSources(wrapper, result.sources);
            }
        } catch (error) {
            bubble.textContent = error.message || strings['error:generic'];
            wrapper.classList.add('local-privateai-msg-error');
            if (!error.message) {
                Notification.exception(error);
            }
        } finally {
            bubble.classList.remove('local-privateai-thinking', 'local-privateai-streaming');
            bubble.removeAttribute('aria-busy');
            this.busy = false;
            this.scrollDown();
            this.input.focus();
            pending.resolve();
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
        const body = await open(params);
        if (!body) {
            throw new Error(strings['error:generic']);
        }
        let started = false;
        let failure = null;
        await readEvents(body, (type, data) => {
            if (type === 'sources') {
                this.showSources(wrapper, data);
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
                bubble.innerHTML = data.html;
            } else if (type === 'error') {
                failure = data.message;
            }
        });
        if (failure) {
            throw new Error(failure);
        }
    }

    /**
     * Replace "Thinking" when the first words arrive.
     *
     * @param {HTMLElement} bubble Bubble.
     */
    startWriting(bubble) {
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
        const request = open({...params, pollid}).then((body) => body && readEvents(body, (type, data) => {
            if (type === 'done') {
                last = {state: 'done', html: data.html};
            } else if (type === 'error') {
                last = {state: 'failed', message: data.message};
            }
        })).catch(() => null).then(() => {
            closed = true;
            return null;
        });
        let failures = 0;
        for (;;) {
            await (closed ? sleep(1000) : Promise.race([request, sleep(1000)]));
            // Also after the request brought the end: this shows the sources and removes the text from the server.
            const part = await call('local_privateai_stream_poll', {pollid}).catch(() => null);
            failures = part ? 0 : failures + 1;
            if (part && part.sources.length) {
                this.showSources(wrapper, part.sources);
            }
            const end = last || (part && ['done', 'failed'].includes(part.state) ? part : null);
            if (end && end.state === 'done') {
                bubble.innerHTML = end.html;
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
        await loadStrings();
        const pending = new Pending('local_privateai/chat:clear');
        try {
            await call('local_privateai_clear_conversation', {courseid: this.scope().courseid});
            this.messages.querySelectorAll('.local-privateai-msg:not(.local-privateai-welcome)').forEach((el) => el.remove());
            this.addMessage('assistant', strings.cleared);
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
        await loadStrings();
        this.busy = true;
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
     * Check a practice answer.
     *
     * @param {HTMLElement} item Question element.
     */
    checkPractice(item) {
        const chosen = item.querySelector('input:checked');
        if (!chosen) {
            return;
        }
        const correct = chosen.dataset.correct === '1';
        const feedback = item.querySelector('[data-region="feedback"]');
        const verdict = feedback.querySelector('[data-region="verdict"]');
        verdict.textContent = correct ? strings['study:correct'] : strings['study:incorrect'];
        feedback.hidden = false;
        item.querySelectorAll('input').forEach((input) => {
            input.disabled = true;
        });
    }

    /**
     * Explain the missed questions of the reviewed quiz attempt.
     */
    async coach() {
        if (this.busy) {
            return;
        }
        await loadStrings();
        this.busy = true;
        this.addMessage('user', strings['coach:question']);
        const {wrapper, bubble} = this.addMessage('assistant', strings.thinking);
        bubble.classList.add('local-privateai-thinking');
        const pending = new Pending('local_privateai/chat:coach');
        try {
            const result = await call('local_privateai_explain_attempt', {attemptid: parseInt(this.root.dataset.attemptid, 10)});
            bubble.innerHTML = result.answerhtml;
            this.showSources(wrapper, result.sources);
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
    return new Chat(root);
};
