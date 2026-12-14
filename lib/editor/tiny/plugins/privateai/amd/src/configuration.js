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
 * Toolbar and menu placement of the Private AI editor plugin.
 *
 * @module     tiny_privateai/configuration
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


import {buttonName} from 'tiny_privateai/common';
import {addMenubarItem, addToolbarButton, addToolbarSection} from 'editor_tiny/utils';

/**
 * Add the button in its own toolbar group after the formatting buttons, and the menu item to the Tools menu.
 *
 * @param {Object} instanceConfig Editor configuration.
 * @returns {Object}
 */
export const configure = (instanceConfig) => {
    const toolbar = addToolbarSection(instanceConfig.toolbar, 'privateai', 'formatting', true);
    return {
        menu: addMenubarItem(instanceConfig.menu, 'tools', buttonName),
        toolbar: addToolbarButton(toolbar, 'privateai', buttonName),
    };
};
