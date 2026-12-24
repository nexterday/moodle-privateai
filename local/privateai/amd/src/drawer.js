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
 * Floating assistant drawer on course pages.
 *
 * @module     local_privateai/drawer
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {init as initChat} from 'local_privateai/chat';
import {loadInto as loadDesk} from 'local_privateai/desk';

/**
 * Start the drawer.
 */
export const init = () => {
    const drawer = document.querySelector('[data-region="local-privateai-drawer"]');
    if (!drawer || drawer.dataset.lpaiReady) {
        return;
    }
    drawer.dataset.lpaiReady = '1';
    const button = drawer.querySelector('[data-action="lpai-toggle-drawer"]');
    const panel = drawer.querySelector('[data-region="panel"]');
    const chatroot = panel.querySelector('[data-region="local-privateai-chat"]');
    let started = false;

    const setOpen = (open) => {
        panel.hidden = !open;
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            if (!started) {
                initChat(chatroot);
                loadDesk(chatroot);
                started = true;
            }
            panel.querySelector('[data-region="input"]').focus();
        } else {
            button.focus();
        }
    };

    button.addEventListener('click', () => setOpen(panel.hidden));
    panel.addEventListener('click', (e) => {
        if (e.target.closest('[data-action="close"]')) {
            setOpen(false);
        }
    });
    drawer.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !panel.hidden) {
            setOpen(false);
        }
    });
    // Open straight away on a quiz review page so the coach button is seen.
    if (parseInt(chatroot.dataset.attemptid, 10) > 0 && window.sessionStorage
            && !window.sessionStorage.getItem('lpai-coach-' + chatroot.dataset.attemptid)) {
        window.sessionStorage.setItem('lpai-coach-' + chatroot.dataset.attemptid, '1');
        setOpen(true);
    }
};
