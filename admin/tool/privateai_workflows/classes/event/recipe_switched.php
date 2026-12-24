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

namespace tool_privateai_workflows\event;

/**
 * A recipe was switched on or paused.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class recipe_switched extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'tool_privateai_workflows_rule';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event:recipe_switched', 'tool_privateai_workflows');
    }

    #[\Override]
    public function get_description(): string {
        return "The recipe '{$this->other['recipe']}' was switched " . ($this->other['on'] ? 'on' : 'off')
            . " by the user with id '$this->userid' in the course with id '$this->courseid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/admin/tool/privateai_workflows/index.php', ['courseid' => $this->courseid]);
    }

    /**
     * Recipes are not part of backups.
     *
     * @return array|int
     */
    public static function get_objectid_mapping(): array|int {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Nothing to map.
     *
     * @return array|bool
     */
    public static function get_other_mapping(): array|bool {
        return false;
    }
}
