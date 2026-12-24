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

namespace tiny_aivideo;

use context;
use editor_tiny\editor;
use editor_tiny\plugin;
use editor_tiny\plugin_with_buttons;
use editor_tiny\plugin_with_configuration;
use editor_tiny\plugin_with_menuitems;

/**
 * Button that inserts videos made with Private AI.
 *
 * @package    tiny_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class plugininfo extends plugin implements plugin_with_buttons, plugin_with_configuration, plugin_with_menuitems {
    /**
     * Shown to people who see the videos of the course, in texts that can hold files.
     *
     * @param context $context Context.
     * @param array $options Editor options.
     * @param array $fpoptions File picker options.
     * @param editor|null $editor Editor.
     * @return bool
     */
    public static function is_enabled(context $context, array $options, array $fpoptions, ?editor $editor = null): bool {
        return !empty($options['maxfiles']) && isloggedin() && !isguestuser() && videos::can_use($context);
    }

    /**
     * Buttons.
     *
     * @return string[]
     */
    public static function get_available_buttons(): array {
        return ['tiny_aivideo/aivideo'];
    }

    /**
     * Menu items.
     *
     * @return string[]
     */
    public static function get_available_menuitems(): array {
        return ['tiny_aivideo/aivideo'];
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
        // Moodle drops files over these limits without a word when the text is saved.
        $limits = [(int)($options['maxbytes'] ?? 0), (int)($options['areamaxbytes'] ?? 0)];
        $limits = array_filter($limits, static fn(int $limit): bool => $limit > 0);
        return ['maxbytes' => $limits ? min($limits) : 0];
    }
}
