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
 * Editor options of the Private AI editor plugin.
 *
 * @module     tiny_privateai/options
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


import {getPluginOptionName} from 'editor_tiny/options';
import {pluginName} from 'tiny_privateai/common';

const contextIdName = getPluginOptionName(pluginName, 'contextid');
const visionName = getPluginOptionName(pluginName, 'vision');
const conceptMapName = getPluginOptionName(pluginName, 'conceptmap');
const languagesName = getPluginOptionName(pluginName, 'languages');

/**
 * Register the options.
 *
 * @param {TinyMCE} editor Editor.
 */
export const register = (editor) => {
    const registerOption = editor.options.register;
    registerOption(contextIdName, {processor: 'number', "default": 0});
    registerOption(visionName, {processor: 'boolean', "default": false});
    registerOption(conceptMapName, {processor: 'boolean', "default": false});
    registerOption(languagesName, {processor: 'array', "default": []});
};

/**
 * Context id of the editor.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Number}
 */
export const getContextId = (editor) => editor.options.get(contextIdName);

/**
 * Whether an image model is configured.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Boolean}
 */
export const hasVision = (editor) => editor.options.get(visionName);

/**
 * Whether concept maps are drawn in the texts of this context.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Boolean}
 */
export const hasConceptMaps = (editor) => editor.options.get(conceptMapName);

/**
 * Languages for translation.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Array}
 */
export const getLanguages = (editor) => editor.options.get(languagesName);
