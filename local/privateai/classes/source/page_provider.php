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
 * Indexes Page activities.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'page';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('pages');
    }

    #[\Override]
    public function get_modnames(): array {
        return ['page'];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        global $DB;
        $page = $DB->get_record('page', ['id' => $cm->instance], 'id, intro, content');
        if (!$page) {
            return;
        }
        $name = $cm->get_formatted_name(['escape' => false]);
        $text = trim($name . "\n" . helper::plain_text((string)$page->intro) . "\n\n" . helper::plain_text((string)$page->content));
        yield new document(
            'page',
            (int)$cm->id,
            (int)$cm->course,
            (int)$cm->id,
            $name,
            $text,
            '/mod/page/view.php?id=' . $cm->id,
            0,
            0,
            $isprivate
        );
    }
}
