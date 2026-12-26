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
 * Indexes assignment descriptions, instructions and dates.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'assign';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('assignments');
    }

    #[\Override]
    public function get_modnames(): array {
        return ['assign'];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        global $DB;
        $assign = $DB->get_record('assign', ['id' => $cm->instance]);
        if (!$assign) {
            return;
        }
        $name = $cm->get_formatted_name(['escape' => false]);
        $parts = [$name, helper::plain_text((string)$assign->intro)];
        // With a time limit, these instructions appear when the learner starts.
        if (!empty($assign->activity) && empty($assign->timelimit)) {
            $parts[] = helper::plain_text((string)$assign->activity);
        }
        if (!empty($assign->duedate)) {
            $parts[] = get_string('index:duedate', 'local_privateai', userdate((int)$assign->duedate));
        }
        if (!empty($assign->cutoffdate)) {
            $parts[] = get_string('index:cutoffdate', 'local_privateai', userdate((int)$assign->cutoffdate));
        }
        yield new document(
            'assign',
            (int)$cm->id,
            (int)$cm->course,
            (int)$cm->id,
            $name,
            implode("\n\n", array_filter($parts)),
            '/mod/assign/view.php?id=' . $cm->id,
            0,
            0,
            $isprivate
        );
    }
}
