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
 * Event: question asked.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_asked extends base {
    /** @var string[] Keys required in other. */
    protected const REQUIRED_OTHER = ['mode'];

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'local_privateai_messages';
    }

    #[\Override]
    public function get_description() {
        return $this->actor_text() . " asked the Private AI assistant a question in mode '{$this->other['mode']}' and received "
            . (int)($this->other['sources'] ?? 0) . ' sources.';
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/privateai/index.php', $this->courseid ? ['courseid' => $this->courseid] : []);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['cmid' => ['db' => 'course_modules', 'restore' => 'course_module']];
    }
}
