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

namespace block_privateai\event;

use block_privateai\local\tickets;

/**
 * An exit ticket was answered. What was answered is not part of the event.
 *
 * @package    block_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ticket_answered extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = tickets::TABLE;
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('event:ticket_answered', 'block_privateai');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '$this->userid' answered the exit ticket with id '$this->objectid'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/blocks/privateai/ticket.php', ['courseid' => $this->courseid, 'id' => $this->objectid]);
    }

    /**
     * Tickets are not part of course backups.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => tickets::TABLE, 'restore' => self::NOT_MAPPED];
    }
}
