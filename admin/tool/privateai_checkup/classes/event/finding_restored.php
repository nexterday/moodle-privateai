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

namespace tool_privateai_checkup\event;

use tool_privateai_checkup\local\checkup;

/**
 * Somebody took back that a finding was dismissed.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class finding_restored extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = checkup::FINDINGS;
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:finding_restored', checkup::COMPONENT);
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' restored the finding with id '$this->objectid' in the course with "
            . "id '$this->courseid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/admin/tool/privateai_checkup/index.php', ['courseid' => $this->courseid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => checkup::FINDINGS, 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
