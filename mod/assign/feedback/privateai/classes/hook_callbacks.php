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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\form_drafter;
use assignfeedback_privateai\local\gate;
use core\hook\output\before_footer_html_generation;
use local_privateai\hook\register_extensions;

/**
 * Hook callbacks.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /** @var string[] Grading method by the page of its editor. */
    private const EDITORS = [
        'grade-grading-form-rubric-edit' => criterion::RUBRIC,
        'grade-grading-form-guide-edit' => criterion::GUIDE,
    ];

    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route it and limit it there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(gate::COMPONENT, get_string('client:about', gate::COMPONENT));
    }

    /**
     * Offer a draft where a teacher starts an empty rubric or marking guide for an assignment.
     *
     * @param before_footer_html_generation $hook Hook.
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE, $USER;
        $method = self::EDITORS[$PAGE->pagetype] ?? null;
        // Hooks run before the tables exist while the plugin is being installed.
        if (!$method || !get_config(gate::COMPONENT, 'version') || $PAGE->context->contextlevel !== CONTEXT_MODULE) {
            return;
        }
        $context = $PAGE->context;
        $cm = get_coursemodule_from_id('assign', $context->instanceid);
        if (
            !$cm || !form_drafter::is_allowed($context, (int)$USER->id)
                || gate::obstacle($context, (int)$USER->id, form_drafter::TASK)['message'] !== ''
                || !form_drafter::free_controller($context, $method)
        ) {
            return;
        }
        $url = new \moodle_url('/mod/assign/feedback/privateai/gradingform.php', ['id' => $cm->id, 'method' => $method]);
        $hook->add_html($hook->renderer->render_from_template('assignfeedback_privateai/form_offer', [
            'text' => get_string('form:offer_' . $method, gate::COMPONENT),
            'url' => $url->out(false),
        ]));
        $PAGE->requires->js_call_amd('assignfeedback_privateai/form_offer', 'init');
    }
}
