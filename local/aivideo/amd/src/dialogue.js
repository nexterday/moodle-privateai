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
 * A spoken conversation: records or takes typed words, shows the answer of the partner and reads it aloud.
 *
 * @module     local_aivideo/dialogue
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Pending from 'core/pending';
import {getStrings} from 'core/str';
import Templates from 'core/templates';
import {requireSession} from 'local_privateai/session';

const SELECTORS = {
    page: '[data-region="local_aivideo/dialogue"]',
    turns: '[data-region="lav-turns"]',
    turn: '[data-region="lav-turn"]',
    controls: '[data-region="lav-controls"]',
    microphone: '[data-region="lav-microphone"]',
    noMicrophone: '[data-region="lav-nomicrophone"]',
    recordLabel: '[data-region="lav-record-label"]',
    form: '[data-region="lav-form"]',
    aloud: '[data-region="lav-aloud"]',
    status: '[data-region="lav-status"]',
    error: '[data-region="lav-error"]',
    record: '[data-action="record"]',
    discard: '[data-action="discard"]',
    listen: '[data-action="listen"]',
    finish: '[data-action="finish"]',
};

/** @type {String[]} Formats the server knows, the best first. Safari records MP4. */
const FORMATS = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];

/** @type {Number} Bits per second. Speech needs no more. */
const BITRATE = 32000;

const STRINGS = ['record', 'stop', 'recording', 'thinking', 'yourturn', 'finishing', 'over', 'microphonerefused'];

/**
 * Call a web service without the usual dialogue box for errors.
 *
 * @param {String} name Name after local_aivideo_.
 * @param {Object} args Arguments.
 * @returns {Promise<Object>}
 */
const fetchOne = (name, args) => Promise.resolve(fetchMany([{methodname: `local_aivideo_${name}`, args}])[0]);

/**
 * A recording as base64.
 *
 * @param {Blob} blob Recording.
 * @returns {Promise<String>}
 */
const toBase64 = (blob) => new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.addEventListener('load', () => resolve(reader.result.slice(reader.result.indexOf(',') + 1)));
    reader.addEventListener('error', () => reject(reader.error));
    reader.readAsDataURL(blob);
});

/**
 * A conversation on the page.
 */
class Dialogue {
    /**
     * Constructor.
     *
     * @param {HTMLElement} page Page.
     * @param {Object} strings Texts by name.
     */
    constructor(page, strings) {
        this.page = page;
        this.strings = strings;
        this.id = Number(page.dataset.id);
        this.left = Number(page.dataset.left);
        this.canListen = page.dataset.canListen === '1';
        this.player = new Audio();
        this.sounds = new Map();
        this.recorder = null;
        this.busy = false;
    }

    /**
     * Element of the page.
     *
     * @param {String} name Key of SELECTORS.
     * @returns {HTMLElement|null}
     */
    get(name) {
        return this.page.querySelector(SELECTORS[name]);
    }

    /**
     * Start.
     */
    start() {
        const microphone = this.get('microphone');
        if (microphone) {
            // Browsers only offer the microphone on secure pages.
            const canRecord = Boolean(navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
            microphone.hidden = !canRecord;
            this.get('noMicrophone').hidden = canRecord;
        }
        this.get('record')?.addEventListener('click', () => this.toggleRecording());
        this.get('discard')?.addEventListener('click', () => this.stopRecording(false));
        this.get('finish').addEventListener('click', () => this.finish());
        this.get('form').addEventListener('submit', (e) => {
            e.preventDefault();
            this.sendText();
        });
        this.get('form').querySelector('textarea').addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                this.sendText();
            }
        });
        this.get('turns').addEventListener('click', (e) => {
            const button = e.target.closest(SELECTORS.listen);
            if (button) {
                this.showError('');
                this.play(Number(button.closest(SELECTORS.turn).dataset.id)).catch((error) => this.showError(error.message));
            }
        });
        window.addEventListener('pagehide', () => this.stopRecording(false));
        if (!this.get('turn')) {
            this.send({});
        } else {
            this.showTurn();
        }
    }

    /**
     * Say whose turn it is.
     */
    showTurn() {
        const isOver = this.left <= 0;
        this.get('status').textContent = isOver ? this.strings.over : this.strings.yourturn.replace('{left}', this.left);
        this.get('controls').hidden = isOver;
    }

    /**
     * Show what went wrong.
     *
     * @param {String} message Message, empty to hide it.
     */
    showError(message) {
        const box = this.get('error');
        box.hidden = message === '';
        box.textContent = message;
    }

    /**
     * Do something that takes a while. Nothing else can be sent meanwhile.
     *
     * @param {String} status What happens.
     * @param {Function} work Returns a promise.
     * @returns {Promise<Boolean>} Whether it worked.
     */
    async wait(status, work) {
        if (this.busy) {
            return false;
        }
        const pending = new Pending('local_aivideo/dialogue:wait');
        const buttons = [...this.page.querySelectorAll('button')];
        this.busy = true;
        this.showError('');
        this.get('status').textContent = status;
        buttons.forEach((button) => button.setAttribute('aria-disabled', 'true'));
        try {
            await work();
            return true;
        } catch (error) {
            this.showError(error.message);
            return false;
        } finally {
            this.busy = false;
            buttons.forEach((button) => button.removeAttribute('aria-disabled'));
            this.showTurn();
            pending.resolve();
        }
    }

    /**
     * Send words or a recording and show the answer.
     *
     * @param {Object} what Key text or audio, neither to let the partner begin.
     * @returns {Promise<Boolean>} Whether it worked.
     */
    async send(what) {
        this.player.pause();
        let answer = null;
        const worked = await this.wait(this.strings.thinking, async() => {
            await requireSession();
            answer = await fetchOne('send_turn', {dialogueid: this.id, ...what});
            this.left = answer.left;
            for (const turn of answer.turns) {
                const islearner = turn.speaker === 'learner';
                const {html, js} = await Templates.renderForPromise('local_aivideo/dialogue_turn', {id: turn.id, text: turn.text,
                    lang: this.page.dataset.lang, islearner, canlisten: this.canListen && !islearner});
                Templates.appendNodeContents(this.get('turns'), html, js);
                if (islearner) {
                    this.get('finish').hidden = false;
                }
            }
            this.get('turns').lastElementChild.scrollIntoView({block: 'nearest'});
        });
        if (worked && this.get('aloud')?.checked) {
            // The words are on the page, so a missing voice must not get in the way.
            this.play(answer.turns[answer.turns.length - 1].id).catch(() => null);
        }
        return worked;
    }

    /**
     * Send what was typed. It stays in the field when it could not be sent.
     */
    async sendText() {
        const field = this.get('form').querySelector('textarea');
        const text = field.value.trim();
        if (text !== '' && !this.recorder && await this.send({text})) {
            // Who already typed the next words meanwhile keeps them.
            field.value = field.value.trim() === text ? '' : field.value;
            field.focus();
        }
    }

    /**
     * Read a turn aloud.
     *
     * @param {Number} turnid Turn.
     */
    async play(turnid) {
        const pending = new Pending('local_aivideo/dialogue:play');
        try {
            if (!this.sounds.has(turnid)) {
                const {audio} = await fetchOne('speak_turn', {dialogueid: this.id, turnid});
                this.sounds.set(turnid, `data:audio/mpeg;base64,${audio}`);
            }
            if (this.recorder) {
                // The learner speaks already.
                return;
            }
            this.player.src = this.sounds.get(turnid);
            // The browser may refuse to play before the first click. The button below the words works then.
            this.player.play()?.catch(() => null);
        } finally {
            pending.resolve();
        }
    }

    /**
     * Start to record, or send what was recorded.
     */
    toggleRecording() {
        if (this.recorder) {
            this.stopRecording(true);
        } else if (!this.busy) {
            this.startRecording();
        }
    }

    /**
     * Record until the learner stops or the time is over.
     */
    async startRecording() {
        const pending = new Pending('local_aivideo/dialogue:record');
        this.player.pause();
        this.showError('');
        this.busy = true;
        try {
            const stream = await navigator.mediaDevices.getUserMedia({audio: true});
            const mimeType = FORMATS.find((format) => MediaRecorder.isTypeSupported(format));
            const recorder = new MediaRecorder(stream, {mimeType, audioBitsPerSecond: BITRATE});
            const chunks = [];
            recorder.addEventListener('dataavailable', ({data}) => chunks.push(data));
            recorder.addEventListener('stop', () => {
                stream.getTracks().forEach((track) => track.stop());
                clearTimeout(this.timer);
                this.recorder = null;
                this.showRecording(false);
                if (this.keep) {
                    this.sendRecording(new Blob(chunks, {type: recorder.mimeType}));
                }
            });
            this.recorder = recorder;
            this.keep = true;
            recorder.start();
            this.timer = setTimeout(() => this.stopRecording(true), Number(this.page.dataset.maxSeconds) * 1000);
            this.showRecording(true);
        } catch (error) {
            this.showError(this.strings.microphonerefused);
        } finally {
            this.busy = false;
            pending.resolve();
        }
    }

    /**
     * Stop to record.
     *
     * @param {Boolean} keep Whether to send the recording.
     */
    stopRecording(keep) {
        if (this.recorder?.state === 'recording') {
            this.keep = keep;
            this.recorder.stop();
        }
    }

    /**
     * Send a recording.
     *
     * @param {Blob} blob Recording.
     */
    async sendRecording(blob) {
        const pending = new Pending('local_aivideo/dialogue:send');
        try {
            await this.send({audio: await toBase64(blob)});
        } finally {
            pending.resolve();
        }
    }

    /**
     * Show whether the microphone is on.
     *
     * @param {Boolean} isOn Whether it records.
     */
    showRecording(isOn) {
        const button = this.get('record');
        button.classList.toggle('btn-primary', !isOn);
        button.classList.toggle('btn-danger', isOn);
        this.get('recordLabel').textContent = isOn ? this.strings.stop : this.strings.record;
        this.get('discard').hidden = !isOn;
        if (isOn) {
            this.get('status').textContent = this.strings.recording;
        } else {
            this.showTurn();
        }
    }

    /**
     * End the conversation. The page shows the feedback when it is loaded again.
     */
    async finish() {
        this.stopRecording(false);
        this.player.pause();
        const worked = await this.wait(this.strings.finishing, () => fetchOne('finish_dialogue', {dialogueid: this.id}));
        if (worked) {
            window.location.reload();
        }
    }
}

/**
 * Start.
 */
export const init = async() => {
    const page = document.querySelector(SELECTORS.page);
    if (!page) {
        return;
    }
    const pending = new Pending('local_aivideo/dialogue:init');
    const texts = await getStrings(STRINGS.map((key) => ({key: `dialogue:${key}`, component: 'local_aivideo',
        param: key === 'yourturn' ? '{left}' : null})));
    new Dialogue(page, Object.fromEntries(STRINGS.map((key, i) => [key, texts[i]]))).start();
    pending.resolve();
};
