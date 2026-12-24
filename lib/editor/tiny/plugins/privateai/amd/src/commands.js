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
 * Button and menu of the Private AI editor plugin.
 *
 * @module     tiny_privateai/commands
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


import {getButtonImage} from 'editor_tiny/utils';
import {getStrings} from 'core/str';
import {component, buttonName, icon} from 'tiny_privateai/common';
import {ADAPTATIONS, runAction} from 'tiny_privateai/ui';
import {hasConceptMaps, hasVision} from 'tiny_privateai/options';

/** @type {String[]} Text actions in menu order. */
const ACTIONS = ['improve', 'simplify', 'shorten', 'translate', 'rubric'];

/**
 * Prepare the setup function.
 *
 * @returns {Promise<Function>}
 */
export const getSetup = async() => {
    const keys = ['buttontitle', 'adapt', ...[...ACTIONS, ...ADAPTATIONS, 'conceptmap', 'alttext'].map((a) => `action_${a}`)];
    const [strings, buttonImage] = await Promise.all([
        getStrings(keys.map((key) => ({key, component}))),
        getButtonImage('icon', component),
    ]);
    const label = Object.fromEntries(keys.map((key, i) => [key, strings[i]]));

    return (editor) => {
        editor.ui.registry.addIcon(icon, buttonImage.html);
        const items = () => {
            const item = (action) => ({
                type: 'menuitem',
                text: label[`action_${action}`],
                onAction: () => runAction(editor, action),
            });
            const list = ACTIONS.map(item);
            list.push({
                type: 'nestedmenuitem',
                text: label.adapt,
                getSubmenuItems: () => ADAPTATIONS.map(item),
            });
            if (hasConceptMaps(editor)) {
                list.push(item('conceptmap'));
            }
            if (hasVision(editor)) {
                list.push({type: 'separator'});
                list.push(item('alttext'));
            }
            return list;
        };
        editor.ui.registry.addMenuButton(buttonName, {
            icon,
            tooltip: label.buttontitle,
            fetch: (callback) => callback(items()),
        });
        editor.ui.registry.addNestedMenuItem(buttonName, {
            icon,
            text: label.buttontitle,
            getSubmenuItems: items,
        });
    };
};
