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
 * Pages.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page implements source {
    #[\Override]
    public function materials(\cm_info $cm): array {
        global $DB;
        $page = $DB->get_record('page', ['id' => $cm->instance], 'id, name, content, contentformat, revision', MUST_EXIST);
        return [new material(
            $cm,
            0,
            $page->name,
            (string)$page->content,
            (int)$page->contentformat,
            ['mod_page', 'content', (int)$page->revision],
            new \moodle_url('/mod/page/view.php', ['id' => $cm->id])
        )];
    }

    #[\Override]
    public function can_read(material $material): bool {
        return has_capability('mod/page:view', $material->cm->context);
    }
}
