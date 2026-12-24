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
 * Runs Private AI actions and shows the suggestion for review.
 *
 * @module     tiny_privateai/ui
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


import Ajax from 'core/ajax';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getString} from 'core/str';
import {component} from 'tiny_privateai/common';
import {getContextId, getLanguages} from 'tiny_privateai/options';

/** @type {String[]} Versions of a text for learners with different needs. */
export const ADAPTATIONS = ['checklist', 'literal', 'easyread', 'plainread'];

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Method.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Escape text for HTML.
 *
 * @param {String} text Text.
 * @returns {String}
 */
const escape = (text) => {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
};

/**
 * Ask for the target language.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Promise<String|null>} Language code, or null when cancelled.
 */
const chooseLanguage = async(editor) => {
    const current = (document.documentElement.lang || 'en').split('-')[0];
    const options = getLanguages(editor).map((l) =>
        `<option value="${escape(l.code)}"${l.code === current ? ' selected' : ''}>${escape(l.name)}</option>`).join('');
    const label = await getString('language', component);
    const modal = await ModalSaveCancel.create({
        title: await getString('action_translate', component),
        body: `<label for="tiny-privateai-lang" class="mb-2">${escape(label)}</label>`
            + `<select id="tiny-privateai-lang" class="form-select">${options}</select>`,
        buttons: {save: await getString('translate', component)},
        removeOnClose: true,
        show: true,
    });
    return new Promise((resolve) => {
        let chosen = null;
        modal.getRoot().on(ModalEvents.save, () => {
            chosen = modal.getRoot()[0].querySelector('#tiny-privateai-lang').value;
        });
        modal.getRoot().on(ModalEvents.hidden, () => resolve(chosen));
    });
};

/**
 * Add something below the selected text and leave the text as it is.
 *
 * @param {TinyMCE} editor Editor.
 * @param {String} html HTML.
 */
const insertBelow = (editor, html) => {
    const body = editor.getBody();
    let block = editor.selection.getEnd();
    while (block !== body && block.parentNode !== body) {
        block = block.parentNode;
    }
    const added = editor.dom.createFragment(html);
    body.insertBefore(added, block === body ? null : block.nextSibling);
};

/**
 * Show the suggestion and apply it when the user agrees.
 *
 * @param {TinyMCE} editor Editor.
 * @param {Object} suggestion What to show and insert.
 * @param {String} suggestion.html Suggested HTML.
 * @param {String} suggestion.content What goes into the text, when that is not the HTML.
 * @param {Boolean} suggestion.below Whether the selected text stays and the suggestion goes below it.
 * @param {Boolean} suggestion.canReplace Whether the user can choose to replace the text all the same.
 * @param {Boolean} hasSelection Whether text was selected.
 * @param {Object} bookmark Selection bookmark.
 */
const preview = async(editor, {html, content = html, below = false, canReplace = false}, hasSelection, bookmark) => {
    const [title, note, save, keep] = await Promise.all([
        getString('preview', component),
        getString('previewnote', component),
        getString(hasSelection && !below ? 'replace' : 'insert', component),
        getString('keeporiginal', component),
    ]);
    const choice = canReplace ? '<div class="form-check mt-3">'
        + '<input type="checkbox" class="form-check-input" id="tiny-privateai-keep" checked>'
        + `<label class="form-check-label" for="tiny-privateai-keep">${escape(keep)}</label></div>` : '';
    const modal = await ModalSaveCancel.create({
        title,
        // The HTML was cleaned on the server with format_text().
        body: `<p class="small">${escape(note)}</p><div class="tiny-privateai-preview">${html}</div>${choice}`,
        buttons: {save},
        large: true,
        removeOnClose: true,
        show: true,
    });
    modal.getRoot().on(ModalEvents.save, () => {
        editor.focus();
        editor.selection.moveToBookmark(bookmark);
        const box = modal.getRoot()[0].querySelector('#tiny-privateai-keep');
        const keepOriginal = box ? box.checked : below;
        editor.undoManager.transact(() => {
            if (keepOriginal) {
                insertBelow(editor, content);
            } else {
                editor.selection.setContent(content);
            }
        });
    });
};

/**
 * Describe the selected image.
 *
 * @param {TinyMCE} editor Editor.
 */
const altText = async(editor) => {
    const node = editor.selection.getNode();
    if (!node || node.nodeName !== 'IMG' || !node.src.includes('/draftfile.php/')) {
        addToast(await getString('noimage', component), {type: 'warning'});
        return;
    }
    const pending = new Pending('tiny_privateai:alttext');
    addToast(await getString('working', component));
    try {
        const result = await call('tiny_privateai_transform', {
            contextid: getContextId(editor), action: 'alttext', imageurl: node.src,
        });
        editor.undoManager.transact(() => editor.dom.setAttrib(node, 'alt', result.text));
        addToast(await getString('alttextdone', component, result.text), {type: 'success'});
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Run an action on the selection.
 *
 * @param {TinyMCE} editor Editor.
 * @param {String} action Action.
 */
export const runAction = async(editor, action) => {
    if (action === 'alttext') {
        await altText(editor);
        return;
    }
    const bookmark = editor.selection.getBookmark(2, true);
    const text = editor.selection.getContent({format: 'html'});
    const hasSelection = editor.selection.getContent({format: 'text'}).trim() !== '';
    if (!hasSelection && action !== 'rubric') {
        addToast(await getString('emptyselection', component), {type: 'warning'});
        return;
    }
    let language = '';
    if (action === 'translate') {
        language = await chooseLanguage(editor);
        if (!language) {
            return;
        }
    }
    const pending = new Pending('tiny_privateai:transform');
    addToast(await getString('working', component));
    try {
        const result = await call('tiny_privateai_transform', {
            contextid: getContextId(editor), action, text, language,
        });
        const isAdaptation = ADAPTATIONS.includes(action);
        await preview(editor, {
            html: result.html,
            content: action === 'conceptmap' ? `<p>${escape(result.text)}</p>` : result.html,
            below: isAdaptation || action === 'conceptmap',
            canReplace: isAdaptation,
        }, hasSelection, bookmark);
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};
