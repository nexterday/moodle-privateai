<?php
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

declare(strict_types=1);

namespace tiny_privateai;

use context;
use editor_tiny\editor;
use editor_tiny\plugin;
use editor_tiny\plugin_with_buttons;
use editor_tiny\plugin_with_configuration;
use editor_tiny\plugin_with_menuitems;

/**
 * Private AI writing tools for the TinyMCE editor.
 *
 * @package    tiny_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugininfo extends plugin implements plugin_with_buttons, plugin_with_configuration, plugin_with_menuitems {
    /**
     * Shown only where Private AI and the editor tools are available to the user and no breaker is on.
     *
     * @param context $context Context.
     * @param array $options Editor options.
     * @param array $fpoptions File picker options.
     * @param editor|null $editor Editor.
     * @return bool
     */
    public static function is_enabled(context $context, array $options, array $fpoptions, ?editor $editor = null): bool {
        if (!\local_privateai\api::is_available() || !has_capability('tiny/privateai:use', $context)) {
            return false;
        }
        if (\local_privateai\api::get_policy_state($context)['resting']) {
            return false;
        }
        if ($context->get_course_context(false)) {
            return \local_privateai\local\context_settings::is_available($context, 'editortools');
        }
        return \local_privateai\local\context_settings::site_feature('editortools');
    }

    /**
     * Buttons.
     *
     * @return string[]
     */
    public static function get_available_buttons(): array {
        return ['tiny_privateai/privateai'];
    }

    /**
     * Menu items.
     *
     * @return string[]
     */
    public static function get_available_menuitems(): array {
        return ['tiny_privateai/privateai'];
    }

    /**
     * Configuration passed to the editor.
     *
     * @param context $context Context.
     * @param array $options Editor options.
     * @param array $fpoptions File picker options.
     * @param editor|null $editor Editor.
     * @return array
     */
    public static function get_plugin_configuration_for_context(
        context $context,
        array $options,
        array $fpoptions,
        ?editor $editor = null
    ): array {
        global $CFG;
        require_once($CFG->libdir . '/filterlib.php');
        $languages = [];
        foreach (get_string_manager()->get_list_of_languages() as $code => $name) {
            $languages[] = ['code' => $code, 'name' => $name];
        }
        return [
            'contextid' => (int)$context->id,
            'vision' => \local_privateai\config::vision_model() !== '',
            // Without the filter, learners would see the code of a map instead of the map. The engine finds the links.
            'conceptmap' => isset(filter_get_active_in_context($context)['privateai'])
                && \local_privateai\api::get_engine_state(\local_privateai\local\concept_map::TASK)['ready'],
            'languages' => $languages,
        ];
    }
}
