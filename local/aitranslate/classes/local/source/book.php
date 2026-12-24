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

namespace local_aitranslate\local\source;

use local_aitranslate\local\material;

/**
 * Books, one text for each chapter.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class book implements source {
    #[\Override]
    public function materials(\cm_info $cm): array {
        global $DB;
        $chapters = $DB->get_records('book_chapters', ['bookid' => $cm->instance], 'pagenum');
        return array_values(array_map(static fn(\stdClass $chapter): material => new material(
            $cm,
            (int)$chapter->id,
            $chapter->title,
            (string)$chapter->content,
            (int)$chapter->contentformat,
            ['mod_book', 'chapter', (int)$chapter->id],
            new \moodle_url('/mod/book/view.php', ['id' => $cm->id, 'chapterid' => $chapter->id]),
            (bool)$chapter->hidden
        ), $chapters));
    }

    #[\Override]
    public function can_read(material $material): bool {
        $context = $material->cm->context;
        return has_capability('mod/book:read', $context)
            && (!$material->hidden || has_capability('mod/book:viewhiddenchapters', $context));
    }
}
