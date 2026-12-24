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

namespace local_aivideo\event;

use local_aivideo\local\jobs;

/**
 * Automatic transcripts of online classes were switched on or off for a course.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class automatic_changed extends \core\event\base {
    /**
     * Create the event.
     *
     * @param int $courseid Course id.
     * @param bool $on New state.
     * @return self
     */
    public static function create_for_course(int $courseid, bool $on): self {
        return self::create(['context' => \context_course::instance($courseid), 'userid' => jobs::actor(),
            'other' => ['on' => $on]]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:automaticchanged', 'local_aivideo');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' switched automatic transcripts of online classes "
            . ($this->other['on'] ? 'on' : 'off') . " in the course with id '{$this->courseid}'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/aivideo/recordings.php', ['courseid' => $this->courseid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['on'])) {
            throw new \coding_exception("The 'on' value must be set in other.");
        }
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
