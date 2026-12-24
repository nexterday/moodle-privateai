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
 * Puts the player for the audio version above the text, and follows the work on a new one.
 *
 * @module     local_aivideo/listen
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {follow} from 'local_aivideo/recordings';

/** @type {String} The text of a chapter or a page. */
const TEXT = '#mod_book-chapter, #region-main .generalbox';

/**
 * Start.
 */
export const init = () => {
    const bar = document.querySelector('[data-region="lav-listen"]');
    if (bar) {
        // Activities offer no place above their text. Without this the bar stays below it.
        document.querySelector(TEXT)?.before(bar);
        follow(bar);
    }
};
