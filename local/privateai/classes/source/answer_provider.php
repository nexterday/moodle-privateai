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

use local_privateai\local\teacher_questions;

/**
 * Indexes the answers teachers shared with their course.
 *
 * They hold no name of a learner. Whether an answer still counts, and for which group, is checked again when it is found.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return teacher_questions::SOURCE;
    }

    #[\Override]
    public function is_enabled(): bool {
        return true;
    }

    #[\Override]
    public function get_modnames(): array {
        return [];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        $url = '/local/privateai/questions.php?courseid=' . (int)$course->id;
        foreach (teacher_questions::current((int)$course->id) as $answer) {
            yield new document(
                teacher_questions::SOURCE,
                (int)$answer->id,
                (int)$course->id,
                0,
                get_string('asked:sourcelabel', 'local_privateai', \local_privateai\helper::shorten($answer->question, 120)),
                $answer->question . "\n" . html_to_text(markdown_to_html($answer->answer), 0, false),
                $url . '#answer-' . (int)$answer->id,
                0,
                (int)$answer->groupid
            );
        }
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        return [];
    }
}
