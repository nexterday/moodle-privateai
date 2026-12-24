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

namespace local_aivideo;

use core\hook\output\before_footer_html_generation;
use local_aivideo\local\recordings;
use local_aivideo\output\listen_bar;
use local_aivideo\source\transcript_provider;
use local_privateai\hook\register_extensions;

/**
 * Hook callbacks.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route it and limit it there, and let the
     * assistant answer from transcripts.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client('local_aivideo', get_string('client:about', 'local_aivideo'));
        $hook->add_source_provider(new transcript_provider());
    }

    /**
     * Give the players on a course page their captions, and Pages and chapters their audio version. Pages of courses
     * without a transcript load nothing for captions.
     *
     * @param before_footer_html_generation $hook Hook.
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE;
        // Hooks run before the tables exist while the plugin is being installed.
        if (during_initial_install() || !isloggedin() || !get_config('local_aivideo', 'version')) {
            return;
        }
        $context = $PAGE->context->get_course_context(false);
        if ($context && recordings::has_transcripts((int)$context->instanceid)) {
            $PAGE->requires->js_call_amd('local_aivideo/captions', 'init', [(int)$context->instanceid]);
        }
        self::add_listen_bar($hook);
    }

    /**
     * Offer to listen to the Page or chapter that is shown.
     *
     * @param before_footer_html_generation $hook Hook.
     */
    private static function add_listen_bar(before_footer_html_generation $hook): void {
        global $PAGE, $USER;
        if (!$PAGE->cm || !in_array($PAGE->pagetype, ['mod-page-view', 'mod-book-view'], true)) {
            return;
        }
        $chapterid = $PAGE->pagetype === 'mod-book-view' ? (int)$PAGE->url->get_param('chapterid') : 0;
        if ($PAGE->pagetype === 'mod-book-view' && !$chapterid) {
            // A book without chapters.
            return;
        }
        $bar = new listen_bar($PAGE->context, $chapterid, (int)$USER->id);
        if ($bar->is_needed()) {
            $data = $bar->export_for_template($hook->renderer);
            $hook->add_html($hook->renderer->render_from_template('local_aivideo/listen', $data));
            $PAGE->requires->js_call_amd('local_aivideo/listen', 'init');
        }
    }
}
