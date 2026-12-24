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

/**
 * Base class for the events about speaking practice. They never hold what was said.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class practice_base extends \core\event\base {
    /** @var string Table of the object. */
    protected const TABLE = 'local_aivideo_practices';

    /** @var string One of c, r, u and d. */
    protected const CRUD = 'u';

    /** @var string What happened, for the description. */
    protected const DONE = '';

    /**
     * Create the event.
     *
     * @param int $objectid Exercise or dialogue.
     * @param \stdClass $practice Exercise.
     * @param int $learnerid Learner, 0 when it is about the exercise itself.
     * @return static
     */
    public static function create_for(int $objectid, \stdClass $practice, int $learnerid = 0): static {
        return static::create([
            'objectid' => $objectid,
            'context' => \context_course::instance($practice->courseid),
            'relateduserid' => $learnerid ?: null,
            'other' => ['practiceid' => $practice->id],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = static::TABLE === 'local_aivideo_practices' ? self::LEVEL_TEACHING : self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = static::TABLE;
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' " . static::DONE . " with id '{$this->objectid}' in the course with id "
            . "'{$this->courseid}'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/aivideo/practice.php', ['courseid' => $this->courseid]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['practiceid'])) {
            throw new \coding_exception("The 'practiceid' value must be set in other.");
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        // Dialogues are personal and not part of a backup.
        return ['db' => static::TABLE, 'restore' => static::TABLE === 'local_aivideo_practices'
            ? 'local_aivideo_practice' : self::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['practiceid' => ['db' => 'local_aivideo_practices', 'restore' => 'local_aivideo_practice']];
    }
}
