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

namespace local_paperexams\event;

/**
 * Somebody uploaded scans of an exam.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scan_uploaded extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_paperexams_stack';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event:scan_uploaded', 'local_paperexams');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' uploaded the scan with id '$this->objectid' for the " .
            "course module with id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/local/paperexams/index.php', ['id' => $this->contextinstanceid]);
    }
}
