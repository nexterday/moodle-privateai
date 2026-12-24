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

namespace mod_aisimulator\event;

/**
 * Event: attempt deleted.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_deleted extends base {
    /** @var string Kind of change. */
    protected const CRUD = 'd';

    /** @var int Who it matters to. */
    protected const LEVEL = self::LEVEL_TEACHING;

    #[\Override]
    public static function get_name() {
        return get_string('event:attempt_deleted', 'mod_aisimulator');
    }

    #[\Override]
    public function get_description() {
        return $this->describe('deleted');
    }
}
