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
 * Adds captions and a link to the transcript to the audio and video players of a course page.
 *
 * @module     local_aivideo/captions
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {eventTypes} from 'core_filters/events';

/** @type {Number} Most players looked up in one request, as in the web service. */
const MAX_URLS = 50;

/** @type {WeakSet} Players that were looked up already. */
const seen = new WeakSet();

/**
 * Address of the Moodle file a player uses.
 *
 * @param {HTMLMediaElement} media Audio or video element.
 * @returns {String} Empty when it plays something else.
 */
const urlOf = (media) => {
    const urls = [media.src, media.currentSrc, ...[...media.querySelectorAll('source')].map((source) => source.src)];
    return urls.find((url) => url && url.includes('/pluginfile.php')) || '';
};

/**
 * The Video.js player around an element. Video.js keeps it on the box it puts around the element.
 *
 * @param {HTMLMediaElement} media Audio or video element.
 * @returns {Object|null} Null when Video.js is not used or has not started yet.
 */
const videoJsOf = (media) => media.closest('.video-js')?.player || null;

/**
 * Whether the teacher added captions to the player.
 *
 * @param {HTMLMediaElement} media Video element.
 * @returns {Boolean}
 */
const hasCaptions = (media) => media.querySelector('track') !== null || media.textTracks.length > 0
    || Boolean(videoJsOf(media)?.textTracks().length);

/**
 * Give captions to a video. Captions the teacher added stay the only ones.
 *
 * @param {HTMLMediaElement} media Audio or video element.
 * @param {Object} item Captions from the server.
 * @returns {Boolean} Whether the player shows captions now.
 */
const addTrack = (media, item) => {
    if (hasCaptions(media)) {
        return true;
    }
    if (!item.captionsurl || media.tagName !== 'VIDEO') {
        return false;
    }
    const details = {kind: 'captions', src: item.captionsurl, srclang: item.language, label: item.label};
    const player = videoJsOf(media);
    if (player) {
        // Video.js is running already and would not notice a new element.
        player.addRemoteTextTrack(details, false);
    } else {
        media.append(Object.assign(document.createElement('track'), details));
    }
    return true;
};

/**
 * Add captions and the link to one player.
 *
 * @param {HTMLMediaElement} media Audio or video element.
 * @param {Object} item Captions from the server.
 */
const attach = async(media, item) => {
    const hascaptions = addTrack(media, item);
    if (window.location.href.split(/[&#]/)[0] === item.transcripturl) {
        return;
    }
    const {html} = await Templates.renderForPromise('local_aivideo/captions_note',
        {hascaptions, transcripturl: item.transcripturl});
    (media.closest('.mediaplugin') || media).insertAdjacentHTML('afterend', html);
};

/**
 * Look up the players that were not looked up yet.
 *
 * @param {Number} courseid Course id.
 */
const scan = async(courseid) => {
    const players = [...document.querySelectorAll('video, audio')]
        .filter((media) => !seen.has(media) && urlOf(media) !== '')
        .slice(0, MAX_URLS);
    if (!players.length) {
        return;
    }
    players.forEach((media) => seen.add(media));
    const ids = players.map((media) => media.id);
    const pending = new Pending('local_aivideo/captions:scan');
    try {
        const items = await Promise.resolve(Ajax.call([{
            methodname: 'local_aivideo_get_captions',
            args: {courseid, urls: players.map(urlOf)},
        }])[0]);
        await Promise.all(items.map((item) => {
            // Video.js may have put another element in the place of the first one meanwhile.
            const media = players[item.index].isConnected ? players[item.index]
                : document.getElementById(ids[item.index])?.querySelector('video, audio');
            return media ? attach(media, item) : null;
        }));
    } catch (error) {
        // The players work without captions, so nobody is interrupted.
        window.console.warn(error);
    } finally {
        pending.resolve();
    }
};

/**
 * Start.
 *
 * @param {Number} courseid Course id.
 */
export const init = (courseid) => {
    scan(courseid);
    document.addEventListener(eventTypes.filterContentUpdated, () => scan(courseid));
};
