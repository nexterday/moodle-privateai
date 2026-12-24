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

namespace local_aitranslate;

use core\hook\output\before_http_headers;
use local_aitranslate\local\languages;
use local_aitranslate\local\materials;
use local_aitranslate\local\translations;
use local_privateai\hook\register_extensions;

/**
 * Answers to hooks.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /** @var string[] Pages where learners read the originals. */
    private const PAGES = ['mod-page-view', 'mod-book-view', 'mod-assign-view'];

    /**
     * Introduce the plugin to the hub, so administrators can switch it off, route and limit it there.
     *
     * @param register_extensions $hook Hook.
     */
    public static function register_extensions(register_extensions $hook): void {
        $hook->add_client(translations::COMPONENT, get_string('client:about', translations::COMPONENT));
    }

    /**
     * Tell people who read an original about its translations.
     *
     * @param before_http_headers $hook Hook.
     */
    public static function before_http_headers(before_http_headers $hook): void {
        global $PAGE;
        // Hooks run before the tables exist while the plugin is being installed.
        if (
            during_initial_install() || !get_config(translations::COMPONENT, 'version') || !$PAGE->has_set_url() || !$PAGE->cm
                || !in_array($PAGE->pagetype, self::PAGES, true) || $PAGE->url->get_param('action')
        ) {
            return;
        }
        $cm = \cm_info::create($PAGE->cm);
        $partid = $PAGE->pagetype === 'mod-book-view' ? (int)$PAGE->url->get_param('chapterid') : 0;
        $languages = translations::shown_languages((int)$cm->id, $partid);
        if (!$languages || !materials::can_read($cm, $partid)) {
            return;
        }
        $links = array_map(static fn(string $lang): string => \html_writer::link(
            translations::view_url((int)$cm->id, $partid, $lang),
            s(languages::own_name($lang)),
            ['lang' => languages::tag($lang)]
        ), $languages);
        \core\notification::info(get_string('offer', translations::COMPONENT) . ' ' . implode(', ', $links));
    }
}
