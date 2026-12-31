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
 * Finds out that somebody is signed out before what they wrote is sent. Otherwise Moodle opens the sign-in page, and the words
 * are lost.
 *
 * @module     local_privateai/session
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getString} from 'core/str';

/** @type {Number} Milliseconds to wait for the check. A slow site is no reason not to send. */
const PATIENCE = 3000;

/** @type {String[]} Errors that mean that the session is over. */
const SIGNED_OUT = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/**
 * Whether the session has ended. The fourth parameter keeps Moodle from opening the sign-in page.
 *
 * @returns {Promise<Boolean>}
 */
export const isSignedOut = () => Promise.race([
    Promise.resolve(Ajax.call([{methodname: 'local_privateai_waiting', args: {}}], true, true, true)[0]),
    new Promise((resolve) => window.setTimeout(resolve, PATIENCE)),
]).then(() => false).catch((error) => SIGNED_OUT.includes(error.errorcode));

/**
 * Stop before something is sent when the session has ended. The text stays in its field.
 *
 * @returns {Promise<void>}
 */
export const requireSession = async() => {
    if (await isSignedOut()) {
        throw new Error(await getString('error:signedouttext', 'local_privateai'));
    }
};
