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
 * Dialogue that lets authors choose a finished video and puts it into the text.
 *
 * @module     tiny_aivideo/ui
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {getContextId, getDraftItemId} from 'editor_tiny/options';
import {component} from 'tiny_aivideo/common';
import {getMaxBytes} from 'tiny_aivideo/options';

/**
 * Call a web service and return a native promise.
 *
 * @param {String} methodname Method.
 * @param {Object} args Arguments.
 * @returns {Promise}
 */
const call = (methodname, args) => Promise.resolve(Ajax.call([{methodname, args}])[0]);

/**
 * Player for a video.
 *
 * @param {Object} data Result of tiny_aivideo_insert_video.
 * @returns {String} HTML.
 */
const player = (data) => {
    const {video, captions, language, label, title} = data;
    const element = document.createElement('video');
    element.setAttribute('controls', 'true');
    element.setAttribute('title', title);
    const source = document.createElement('source');
    source.setAttribute('src', video);
    element.append(source);
    if (captions) {
        const track = document.createElement('track');
        track.setAttribute('kind', 'captions');
        track.setAttribute('src', captions);
        if (language) {
            track.setAttribute('srclang', language);
        }
        track.setAttribute('label', label);
        track.setAttribute('default', 'default');
        element.append(track);
    }
    // Programs that cannot play videos show this link.
    element.append(video);
    return `<p>${element.outerHTML}</p>`;
};

/**
 * Copy the chosen video to the files of the text and insert a player.
 *
 * @param {TinyMCE} editor Editor.
 * @param {ModalSaveCancel} modal Dialogue.
 * @param {Number} id Video.
 */
const insert = async(editor, modal, id) => {
    const pending = new Pending('tiny_aivideo:insert');
    modal.setButtonDisabled('save', true);
    try {
        const data = await call('tiny_aivideo_insert_video', {
            contextid: getContextId(editor), id, draftitemid: getDraftItemId(editor),
        });
        modal.destroy();
        editor.focus();
        editor.undoManager.transact(() => editor.insertContent(player(data)));
    } catch (error) {
        modal.setButtonDisabled('save', false);
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Open the dialogue.
 *
 * @param {TinyMCE} editor Editor.
 */
export const open = async(editor) => {
    const pending = new Pending('tiny_aivideo:open');
    try {
        const data = await call('tiny_aivideo_get_videos', {contextid: getContextId(editor), maxbytes: getMaxBytes(editor)});
        const [title, save, body] = await Promise.all([
            getString('buttontitle', component),
            getString('insert', component),
            Templates.render('tiny_aivideo/videos', {...data, hasvideos: data.videos.length > 0}),
        ]);
        const modal = await ModalSaveCancel.create({title, body, buttons: {save}, removeOnClose: true, show: true});
        const root = modal.getRoot()[0];
        const chosen = () => root.querySelector('input[name="tav-video"]:checked');
        modal.setButtonDisabled('save', true);
        root.addEventListener('change', () => modal.setButtonDisabled('save', !chosen()));
        modal.getRoot().on(ModalEvents.save, (event) => {
            // The dialogue stays open until the video is in the text.
            event.preventDefault();
            if (chosen()) {
                insert(editor, modal, Number(chosen().value));
            }
        });
    } catch (error) {
        Notification.exception(error);
    } finally {
        pending.resolve();
    }
};
