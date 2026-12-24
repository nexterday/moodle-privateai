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
 * Indexes the course summary and the section names and summaries.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'course';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('courses');
    }

    #[\Override]
    public function get_modnames(): array {
        return [];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $context = \context_course::instance((int)$course->id);
        $parts = [format_string($course->fullname, true, ['context' => $context])];
        $parts[] = helper::plain_text(file_rewrite_pluginfile_urls(
            (string)$course->summary,
            'pluginfile.php',
            $context->id,
            'course',
            'summary',
            null
        ));
        $modinfo = get_fast_modinfo($course, -1);
        foreach ($modinfo->get_section_info_all() as $section) {
            // This text is for everybody in the course.
            if (!$section->visible || !(new \core_availability\info_section($section))->is_available_for_all()) {
                continue;
            }
            if (!empty($section->component)) {
                // Delegated sections (for example subsections) are described by their own module.
                continue;
            }
            $name = get_section_name($course, $section);
            $summary = helper::plain_text((string)$section->summary);
            $parts[] = trim($name . "\n" . $summary);
        }
        $text = trim(implode("\n\n", array_filter($parts)));
        if ($text !== '') {
            yield new document(
                'course',
                (int)$course->id,
                (int)$course->id,
                0,
                format_string($course->fullname, true, ['context' => $context]),
                $text,
                '/course/view.php?id=' . (int)$course->id
            );
        }
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        return [];
    }
}
