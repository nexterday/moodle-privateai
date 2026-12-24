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
 * Drafts in the grading panel: asks for them and puts them into the grading form.
 *
 * Nothing is saved here. A draft becomes feedback when the grader saves the form.
 *
 * @module     assignfeedback_privateai/grading
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';

const COMPONENT = 'assignfeedback_privateai';

const SELECTORS = {
    PANEL: '[data-region="apai-panel"]',
    CARD: '[data-region="apai-card"]',
    STATUS: '[data-region="apai-status"]',
    TEXT: '[data-region="apai-text"]',
    TITLE: '[data-region="apai-title"]',
    BUTTONS: 'button[data-action]',
    USED: 'input[name="assignfeedbackprivateai_used"]',
    COMMENTS: 'textarea[name="assignfeedbackcomments_editor[text]"]',
    COMMENTSFORMAT: '[name="assignfeedbackcomments_editor[format]"]',
};

/** @type {WeakMap<HTMLElement, Object>} Texts put into the form so far, by panel and criterion. */
const inserted = new WeakMap();

/**
 * Show what happens.
 *
 * @param {HTMLElement} panel Panel.
 * @param {String} text Text.
 */
const say = (panel, text) => {
    panel.querySelector(SELECTORS.STATUS).textContent = text;
};

/**
 * Tell the form and its scripts that a field changed.
 *
 * @param {HTMLElement} field Field.
 */
const changed = (field) => {
    field.dispatchEvent(new Event('input', {bubbles: true}));
    field.dispatchEvent(new Event('change', {bubbles: true}));
};

/**
 * Add a text to what the grader wrote. A text that came from an earlier draft is replaced.
 *
 * @param {String} current What is there.
 * @param {String} text New text.
 * @param {String} earlier Text of the earlier draft.
 * @param {String} separator What stands between two texts.
 * @returns {String}
 */
const merge = (current, text, earlier, separator) => {
    if (current.includes(text)) {
        return current;
    }
    if (earlier && current.includes(earlier)) {
        return current.replace(earlier, () => text);
    }
    return current.trim() === '' ? text : current + separator + text;
};

/**
 * Plain text as HTML paragraphs.
 *
 * @param {String} text Text.
 * @returns {String}
 */
const toHtml = (text) => text.split(/\n+/).filter((line) => line.trim() !== '').map((line) => {
    const paragraph = document.createElement('p');
    paragraph.textContent = line;
    return paragraph.outerHTML;
}).join('');

/**
 * Put a text into the feedback comments.
 *
 * @param {HTMLFormElement} form Grading form.
 * @param {String} text Text.
 * @param {String} earlier Text of the earlier draft.
 * @returns {Boolean} False when the assignment has no feedback comments.
 */
const fillComments = (form, text, earlier) => {
    const field = form.querySelector(SELECTORS.COMMENTS);
    if (!field) {
        return false;
    }
    const format = form.querySelector(SELECTORS.COMMENTSFORMAT);
    // Format 1 is HTML, the format of all visual editors.
    const isHtml = !format || format.value === '1';
    const add = (current) => isHtml ? merge(current, toHtml(text), earlier ? toHtml(earlier) : '', '')
        : merge(current, text, earlier, '\n\n');
    const editor = window.tinyMCE?.get(field.id);
    if (editor) {
        editor.setContent(add(editor.getContent()));
        editor.save();
    } else {
        field.value = add(field.value);
        const atto = document.getElementById(field.id + 'editable');
        if (atto) {
            atto.innerHTML = field.value;
        }
    }
    changed(field);
    return true;
};

/**
 * Put the suggested level or points into the rubric or marking guide.
 *
 * @param {HTMLFormElement} form Grading form.
 * @param {String} prefix Start of the names of the fields of the criterion.
 * @param {DOMStringMap} data Data of the card.
 */
const fillResult = (form, prefix, data) => {
    if (Number(data.level)) {
        const radio = form.querySelector(`input[type="radio"][name="${prefix}[levelid]"][value="${data.level}"]`);
        // A click on the chosen level would take it back.
        if (radio && !radio.checked) {
            (radio.closest('.level') ?? radio).click();
        }
    }
    const score = form.querySelector(`input[name="${prefix}[score]"]`);
    if (score && data.points !== '') {
        score.value = data.points;
        changed(score);
    }
};

/**
 * Put a draft into the grading form.
 *
 * @param {HTMLElement} panel Panel.
 * @param {HTMLElement} card Card.
 */
const use = async(panel, card) => {
    const form = panel.closest('form');
    const criterion = Number(card.dataset.criterion);
    const title = card.querySelector(SELECTORS.TITLE).textContent;
    const text = card.querySelector(SELECTORS.TEXT).textContent.trim();
    const texts = inserted.get(panel) ?? {};
    const prefix = `advancedgrading[criteria][${criterion}]`;
    const remark = criterion ? form.querySelector(`textarea[name="${prefix}[remark]"]`) : null;
    let entry = text;
    if (criterion) {
        fillResult(form, prefix, card.dataset);
    }
    if (remark) {
        remark.value = merge(remark.value, text, texts[criterion], '\n');
        changed(remark);
    } else {
        // Rubrics can be set up without remarks. Then the comments say which criterion is meant.
        entry = criterion ? `${title}: ${text}` : text;
        if (!fillComments(form, entry, texts[criterion])) {
            say(panel, await getString('fill:nofield', COMPONENT));
            return;
        }
    }
    texts[criterion] = entry;
    inserted.set(panel, texts);
    const used = form.querySelector(SELECTORS.USED);
    const ids = new Set(used.value.split(',').filter(Boolean));
    used.value = [...ids.add(card.dataset.draft)].join(',');
    say(panel, await getString('fill:done', COMPONENT, title));
};

/**
 * Have one criterion drafted and show the result.
 *
 * @param {HTMLElement} panel Panel.
 * @param {HTMLElement} card Card.
 * @returns {Promise<HTMLElement>} The new card.
 */
const draft = async(panel, card) => {
    const {cmid, userid, attempt} = panel.dataset;
    const data = await Ajax.call([{
        methodname: 'assignfeedback_privateai_draft_criterion',
        args: {cmid, userid, attempt, criterionid: card.dataset.criterion},
    }])[0];
    const {html} = await Templates.renderForPromise(`${COMPONENT}/card`, {...data, canask: true});
    const holder = document.createElement('div');
    holder.innerHTML = html;
    const fresh = holder.querySelector(SELECTORS.CARD);
    card.replaceWith(fresh);
    return fresh;
};

/**
 * Have criteria drafted, one after the other.
 *
 * @param {HTMLElement} panel Panel.
 * @param {HTMLElement[]} cards Cards.
 */
const draftAll = async(panel, cards) => {
    const pending = new Pending(`${COMPONENT}/draft`);
    const setBusy = (busy) => panel.querySelectorAll(SELECTORS.BUTTONS).forEach((button) => {
        button.disabled = busy;
    });
    try {
        let last = null;
        for (const [i, card] of cards.entries()) {
            setBusy(true);
            // One request at a time: the server of a school has one graphics card, not ten.
            say(panel, await getString('panel:working', COMPONENT, {number: i + 1, total: cards.length}));
            last = await draft(panel, card);
            if (!panel.isConnected) {
                // The grader went on to the next learner.
                return;
            }
        }
        say(panel, await getString('panel:done', COMPONENT));
        setBusy(false);
        if (cards.length === 1) {
            last.querySelector('[data-action="apai-use"]')?.focus();
        }
    } catch (error) {
        say(panel, error.message ?? String(error));
    } finally {
        setBusy(false);
        pending.resolve();
    }
};

/**
 * Listen to the panel.
 */
export const init = () => {
    document.querySelectorAll(SELECTORS.PANEL).forEach((panel) => {
        if (panel.dataset.ready) {
            return;
        }
        panel.dataset.ready = '1';
        panel.addEventListener('click', (e) => {
            const button = e.target.closest(SELECTORS.BUTTONS);
            const card = e.target.closest(SELECTORS.CARD);
            if (button?.dataset.action === 'apai-use') {
                use(panel, card);
            } else if (button?.dataset.action === 'apai-draft') {
                draftAll(panel, [card]);
            } else if (button?.dataset.action === 'apai-draft-all') {
                draftAll(panel, [...panel.querySelectorAll(SELECTORS.CARD)]);
            }
        });
    });
};
