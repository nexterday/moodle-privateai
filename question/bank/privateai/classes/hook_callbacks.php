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

namespace qbank_privateai;

use core\hook\output\before_http_headers;
use local_privateai\hook\register_extensions;
use qbank_privateai\local\gate;

/**
 * Hook callbacks of the question bank plugin.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route it and limit it there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(gate::COMPONENT, get_string('client:about', gate::COMPONENT));
    }

    /**
     * Offer the check in the menu of a quiz. Moodle has no hook for the menus of activities, only for those of courses.
     *
     * @param before_http_headers $hook Hook.
     */
    public static function before_http_headers(before_http_headers $hook): void {
        global $PAGE, $USER;
        // Hooks run before the tables exist while the plugin is being installed.
        if (!get_config(gate::COMPONENT, 'version') || $PAGE->cm?->modname !== 'quiz' || !$PAGE->has_secondary_navigation()) {
            return;
        }
        $context = $PAGE->cm->context;
        if (!gate::can_check($context, (int)$USER->id) || !gate::is_on($context)) {
            return;
        }
        $url = new \moodle_url('/question/bank/privateai/check.php', ['cmid' => $PAGE->cm->id]);
        $node = $PAGE->secondarynav->add(
            get_string('check', gate::COMPONENT),
            $url,
            \navigation_node::TYPE_SETTING,
            null,
            'qbank_privateai_check'
        );
        $node->set_force_into_more_menu(true);
        if ($PAGE->has_set_url() && $url->compare($PAGE->url, URL_MATCH_BASE)) {
            $node->make_active();
        }
    }
}
