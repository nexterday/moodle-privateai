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

namespace local_privateai\event;

/**
 * Event: a teacher answered questions of learners, or changed an answer.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class teacher_answered extends base {
    /** @var string[] Keys required in other. */
    protected const REQUIRED_OTHER = ['questions', 'shared'];

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_privateai_answers';
    }

    #[\Override]
    public function get_description() {
        return $this->actor_text() . " saved the answer with id '{$this->objectid}' for {$this->other['questions']} questions."
            . (empty($this->other['shared']) ? '' : ' It is shared with others in the course.');
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/privateai/questions.php', ['courseid' => $this->courseid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'local_privateai_answers', 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
