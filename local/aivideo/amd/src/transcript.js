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
 * Connects a transcript with its player: opens the recording at a time, plays from a sentence, marks what is said, and stops
 * for the question at the end of a chapter.
 *
 * Without JavaScript the times are links to the same page, which then marks the sentence.
 *
 * @module     local_aivideo/transcript
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTORS = {
    page: '[data-region="local_aivideo/transcript"]',
    player: '[data-region="player"]',
    segments: '[data-region="segments"]',
    segment: '[data-seconds]',
    current: '[aria-current]',
    play: '[data-action="play"]',
    question: '[data-region="question"]',
    pause: '[data-action="pause"]',
};

/** @type {Number} HTMLMediaElement.HAVE_METADATA: the length is known, so the position can be changed. */
const HAVE_METADATA = 1;

/** @type {Number} Seconds between two reports of the player. A longer way means that somebody moved the position. */
const MAX_STEP = 2;

/**
 * Scroll the transcript, not the page, so the player stays where it is.
 *
 * @param {HTMLElement} list Transcript.
 * @param {HTMLElement} segment Sentence.
 */
const show = (list, segment) => {
    list.scrollTop = segment.offsetTop - (list.clientHeight - segment.offsetHeight) / 2;
};

/**
 * Mark the sentence that is said and bring it into view, unless somebody is reading elsewhere in the transcript.
 *
 * @param {HTMLElement} list Transcript.
 * @param {HTMLElement|null} segment Sentence.
 */
const mark = (list, segment) => {
    const current = list.querySelector(SELECTORS.current);
    if (!segment || segment === current) {
        return;
    }
    current?.removeAttribute('aria-current');
    segment.setAttribute('aria-current', 'true');
    if (!list.matches(':hover, :focus-within')) {
        show(list, segment);
    }
};

/**
 * Stop for a question and bring it into view.
 *
 * @param {HTMLMediaElement} media Player.
 * @param {HTMLElement} list Transcript.
 * @param {HTMLElement} question Question.
 */
const ask = (media, list, question) => {
    media.pause();
    if (document.fullscreenElement) {
        document.exitFullscreen().catch(() => null);
    }
    show(list, question);
    question.focus({preventScroll: true});
    question.scrollIntoView({block: 'nearest'});
};

/**
 * Connect the transcript with its player.
 *
 * @param {HTMLElement} page Page.
 * @param {HTMLElement} box Place of the player.
 * @param {HTMLElement} list Transcript.
 */
const connect = (page, box, list) => {
    const segments = [...list.querySelectorAll(SELECTORS.segment)];
    const questions = [...list.querySelectorAll(SELECTORS.question)];
    const pause = page.querySelector(SELECTORS.pause);
    const segmentAt = (seconds) => segments.filter((segment) => Number(segment.dataset.seconds) <= seconds).pop();
    // Video.js may put another element in the place of the first one, so it is looked up every time.
    const getMedia = () => box.querySelector('video, audio');
    // Where to start. Kept until the recording plays, because Video.js loads it a second time.
    let target = page.dataset.start === undefined ? null : Number(page.dataset.start);
    // Where the player was at its last report.
    let last = null;

    const seek = () => {
        const media = getMedia();
        if (target !== null && media && media.readyState >= HAVE_METADATA) {
            media.currentTime = target;
        }
    };

    // Ask what comes up between the last report and a time.
    const askUntil = (media, seconds) => {
        const question = last === null || !pause?.checked ? null
            : questions.find(({dataset}) => Number(dataset.askAt) > last && Number(dataset.askAt) <= seconds);
        last = media.currentTime;
        if (question) {
            ask(media, list, question);
        }
    };

    // Events of media elements do not bubble, but they can be captured.
    box.addEventListener('loadedmetadata', seek, true);
    box.addEventListener('playing', (e) => {
        target = null;
        last = e.target.currentTime;
    }, true);
    box.addEventListener('timeupdate', (e) => {
        if (target !== null) {
            return;
        }
        const now = e.target.currentTime;
        mark(list, segmentAt(now));
        if (last !== null && now >= last && now - last < MAX_STEP) {
            askUntil(e.target, now);
        } else {
            last = now;
        }
    }, true);
    // The last sentence can end a moment after the recording.
    box.addEventListener('ended', (e) => askUntil(e.target, Infinity), true);

    page.addEventListener('click', (e) => {
        const link = e.target.closest(SELECTORS.play);
        const media = getMedia();
        if (!link || !media || e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }
        e.preventDefault();
        target = Number(link.closest(SELECTORS.segment).dataset.seconds);
        const segment = segmentAt(target);
        mark(list, segment);
        show(list, segment);
        seek();
        // The browser may refuse to play. The recording is at the right place then, and the player shows its button.
        media.play()?.catch(() => null);
    });

    seek();
};

/**
 * Start.
 */
export const init = () => {
    const page = document.querySelector(SELECTORS.page);
    const box = page?.querySelector(SELECTORS.player);
    const list = page?.querySelector(SELECTORS.segments);
    if (!list) {
        return;
    }
    const current = list.querySelector(SELECTORS.current);
    if (current) {
        show(list, current);
    }
    if (box) {
        connect(page, box, list);
    }
};
