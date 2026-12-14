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
 * Private AI writing tools for TinyMCE.
 *
 * @module     tiny_privateai/plugin
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


import {getTinyMCE} from 'editor_tiny/loader';
import {getPluginMetadata} from 'editor_tiny/utils';
import {component, pluginName} from 'tiny_privateai/common';
import * as Commands from 'tiny_privateai/commands';
import * as Configuration from 'tiny_privateai/configuration';
import * as Options from 'tiny_privateai/options';

/**
 * Load the editor, the commands and the plugin metadata, then register the plugin.
 *
 * @returns {Promise<Array>}
 */
const register = async() => {
    const [tinyMCE, setupCommands, pluginMetadata] = await Promise.all([
        getTinyMCE(),
        Commands.getSetup(),
        getPluginMetadata(component, pluginName),
    ]);
    tinyMCE.PluginManager.add(`${component}/plugin`, (editor) => {
        Options.register(editor);
        setupCommands(editor);
        return pluginMetadata;
    });
    return [`${component}/plugin`, Configuration];
};

export default register();
