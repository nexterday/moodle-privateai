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

namespace aiprovider_privateai;

use core_ai\form\action_settings_form;

/**
 * Moodle AI subsystem provider that runs every request through Private AI, on the institution's own server.
 *
 * Core features such as the course assistance in the editor, summarise and explain use this provider like any other.
 * Model choice, routing, quotas, logging and the local-only network guard all come from local_privateai.
 *
 * @package    aiprovider_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider extends \core_ai\provider {
    /** @var string[] Text actions this provider handles. */
    public const TEXT_ACTIONS = ['generate_text', 'summarise_text', 'explain_text'];

    /**
     * Supported actions.
     *
     * @return array
     */
    public static function get_action_list(): array {
        return [
            \core_ai\aiactions\generate_text::class,
            \core_ai\aiactions\summarise_text::class,
            \core_ai\aiactions\explain_text::class,
        ];
    }

    /**
     * Settings form of an action.
     *
     * @param string $action Action class.
     * @param array $customdata Custom data.
     * @return action_settings_form|bool
     */
    public static function get_action_settings(string $action, array $customdata = []): action_settings_form|bool {
        $actionname = substr($action, strrpos($action, '\\') + 1);
        if (!in_array($actionname, self::TEXT_ACTIONS, true)) {
            return false;
        }
        $customdata['actionname'] = $actionname;
        $customdata['action'] = $action;
        $customdata['providername'] = 'aiprovider_privateai';
        return new form\action_form(customdata: $customdata);
    }

    /**
     * Default action settings.
     *
     * @param string $action Action class.
     * @return array
     */
    public static function get_action_setting_defaults(string $action): array {
        $actionname = substr($action, strrpos($action, '\\') + 1);
        if (!in_array($actionname, self::TEXT_ACTIONS, true)) {
            return [];
        }
        return ['systeminstruction' => $action::get_system_instruction()];
    }

    /**
     * Configured when Private AI is installed and switched on.
     *
     * @return bool
     */
    public function is_provider_configured(): bool {
        return \local_privateai\api::is_available();
    }
}
