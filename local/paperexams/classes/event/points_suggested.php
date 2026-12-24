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

namespace local_paperexams\event;

/**
 * A model suggested points for a booklet.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class points_suggested extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'local_paperexams_draft';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event:points_suggested', 'local_paperexams');
    }

    #[\Override]
    public function get_description(): string {
        return "The model '{$this->other['model']}' suggested points for booklet {$this->other['booklet']} of the course module " .
            "with id '$this->contextinstanceid', after the user with id '$this->userid' had checked the text.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/local/paperexams/mark.php', ['id' => $this->contextinstanceid,
            'booklet' => $this->other['booklet']]);
    }

    #[\Override]
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['booklet'], $this->other['model'])) {
            throw new \coding_exception('The values booklet and model must be set in other.');
        }
    }
}
