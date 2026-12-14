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
 * Indexes Book chapters. Registered through the extension hook, the same way a third-party provider would be.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class book_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'book_chapter';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('books') && \core_component::get_component_directory('mod_book') !== null;
    }

    #[\Override]
    public function get_modnames(): array {
        return ['book'];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        global $DB;
        $chapters = $DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum', 'id, title, content, hidden');
        $bookname = $cm->get_formatted_name();
        foreach ($chapters as $chapter) {
            // Hidden chapters are only visible to editors, so treat them like hidden activities.
            $hidden = !empty($chapter->hidden);
            if ($hidden && !config::source_enabled('hidden')) {
                continue;
            }
            $title = format_string($chapter->title, true, ['context' => $cm->context]);
            $text = trim($title . "\n" . helper::plain_text((string)$chapter->content));
            yield new document(
                'book_chapter',
                (int)$chapter->id,
                (int)$cm->course,
                (int)$cm->id,
                $bookname . ': ' . $title,
                $text,
                '/mod/book/view.php?id=' . $cm->id . '&chapterid=' . $chapter->id,
                0,
                0,
                $isprivate || $hidden
            );
        }
    }
}
