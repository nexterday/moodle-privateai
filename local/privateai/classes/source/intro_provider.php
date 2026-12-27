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

namespace local_privateai\source;

use local_privateai\config;
use local_privateai\helper;

/**
 * Indexes the description of activities that have no dedicated provider (quiz, lesson, URL, label and others).
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class intro_provider implements provider_interface {
    /** @var string[] Modules handled by other providers. */
    private const SKIP = ['page', 'assign', 'forum', 'book', 'resource', 'folder'];

    #[\Override]
    public function get_sourcetype(): string {
        return 'intro';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('courses');
    }

    #[\Override]
    public function get_modnames(): array {
        // Every installed module, except those other providers cover.
        $names = array_keys(\core_component::get_plugin_list('mod'));
        return array_values(array_diff($names, self::SKIP));
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        global $DB;
        if (!plugin_supports('mod', $cm->modname, FEATURE_MOD_INTRO, true)) {
            return;
        }
        $dbman = $DB->get_manager();
        if (!$dbman->field_exists($cm->modname, 'intro')) {
            return;
        }
        $intro = (string)$DB->get_field($cm->modname, 'intro', ['id' => $cm->instance]);
        $text = helper::plain_text($intro);
        if ($text === '') {
            return;
        }
        $name = $cm->get_formatted_name(['escape' => false]);
        yield new document(
            'intro',
            (int)$cm->id,
            (int)$cm->course,
            (int)$cm->id,
            $name,
            $name . "\n" . $text,
            '/mod/' . $cm->modname . '/view.php?id=' . $cm->id,
            0,
            0,
            $isprivate
        );
    }
}
