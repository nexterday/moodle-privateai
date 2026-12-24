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

namespace aiplacement_privateai;

use aiplacement_privateai\local\gate;
use core\hook\output\after_http_headers;
use local_privateai\api;
use local_privateai\hook\register_extensions;

/**
 * Answers to hooks of Moodle and the hub.
 *
 * @package    aiplacement_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Add the study buttons above the content of a reading activity.
     *
     * @param after_http_headers $hook Hook.
     */
    public static function after_http_headers(after_http_headers $hook): void {
        global $PAGE, $USER;
        if (during_initial_install() || !get_config(gate::COMPONENT, 'version') || !isloggedin()) {
            return;
        }
        $data = self::bar_data($PAGE, (int)$USER->id);
        if ($data) {
            $hook->add_html($hook->renderer->render_from_template('aiplacement_privateai/bar', $data));
        }
    }

    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route and limit it there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(gate::COMPONENT, get_string('client:about', gate::COMPONENT));
    }

    /**
     * What the template needs on a page, or null when no buttons belong there.
     *
     * @param \moodle_page $page Page.
     * @param int $userid User.
     * @return array|null
     */
    public static function bar_data(\moodle_page $page, int $userid): ?array {
        if (
            !preg_match('/^mod-[a-z0-9]+-view$/', (string)$page->pagetype)
                || !in_array($page->pagelayout, ['incourse', 'standard'], true)
        ) {
            return null;
        }
        // Moodle 5.2 and later: a page can ask for no AI on it.
        if (method_exists($page, 'get_ai_visibility_hint') && !$page->get_ai_visibility_hint()) {
            return null;
        }
        $context = $page->context;
        $tools = gate::tools($context, $userid);
        if (!$tools) {
            return null;
        }
        $state = api::get_policy_state($context, $userid);
        return [
            'uniqid' => \html_writer::random_id('aippai'),
            'contextid' => (int)$context->id,
            'userid' => $userid,
            'resting' => $state['resting'] ? $state['message'] : '',
            'tools' => array_map(fn(string $tool): array => [
                'tool' => $tool,
                'name' => get_string('tool:' . $tool, gate::COMPONENT),
                'help' => get_string('tool:' . $tool . '_help', gate::COMPONENT),
            ], $tools),
        ];
    }
}
