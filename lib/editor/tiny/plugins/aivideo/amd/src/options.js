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
 * Editor options of the video button.
 *
 * @module     tiny_aivideo/options
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getPluginOptionName} from 'editor_tiny/options';
import {pluginName} from 'tiny_aivideo/common';

const maxBytesName = getPluginOptionName(pluginName, 'maxbytes');

/**
 * Register the options.
 *
 * @param {TinyMCE} editor Editor.
 */
export const register = (editor) => {
    editor.options.register(maxBytesName, {processor: 'number', "default": 0});
};

/**
 * Largest file the text can hold.
 *
 * @param {TinyMCE} editor Editor.
 * @returns {Number} Bytes, 0 for no limit.
 */
export const getMaxBytes = (editor) => editor.options.get(maxBytesName);
