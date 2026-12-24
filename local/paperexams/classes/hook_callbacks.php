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

namespace local_paperexams;

use core\hook\output\before_http_headers;
use local_paperexams\local\exam;
use local_privateai\hook\register_extensions;

/**
 * Answers to hooks.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route and limit it there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(exam::COMPONENT, get_string('client:about', exam::COMPONENT));
    }

    /**
     * Lead learners from the assignment to their scans, once their points are released.
     *
     * @param before_http_headers $hook Hook.
     */
    public static function before_http_headers(before_http_headers $hook): void {
        global $PAGE, $USER;
        // Hooks run before the tables exist while the plugin is being installed.
        if (
            during_initial_install() || !get_config(exam::COMPONENT, 'version') || $PAGE->pagetype !== 'mod-assign-view'
                || !$PAGE->context instanceof \context_module || !$PAGE->has_set_url() || $PAGE->url->get_param('action')
        ) {
            return;
        }
        if (exam::page_for($PAGE->context, (int)$USER->id) === 'reviews') {
            \core\notification::info(\html_writer::link(
                new \moodle_url('/local/paperexams/reviews.php', ['id' => $PAGE->context->instanceid]),
                get_string('reviews:offer', exam::COMPONENT)
            ));
        }
    }
}
