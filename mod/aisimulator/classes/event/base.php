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

use mod_aisimulator\local\attempts;
use mod_aisimulator\local\simulation;

/**
 * Base class for the events of attempts. They never hold what was said or written.
 *
 * What happens in the background carries userid 0 and other['automatic'] = true.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /** @var string Kind of change: c, r, u or d. */
    protected const CRUD = 'u';

    /** @var int Who it matters to. */
    protected const LEVEL = self::LEVEL_PARTICIPATING;

    #[\Override]
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = static::LEVEL;
        $this->data['objecttable'] = attempts::TABLE;
    }

    /**
     * Create the event for an attempt.
     *
     * @param \stdClass $attempt Attempt.
     * @param simulation $simulation Simulation.
     * @param bool $automatic Whether it happens in the background.
     * @return static
     */
    public static function create_for(\stdClass $attempt, simulation $simulation, bool $automatic = false): static {
        return static::create([
            'context' => $simulation->context,
            'objectid' => $attempt->id,
            'relateduserid' => $attempt->userid,
            'other' => ['aisimulatorid' => $simulation->record->id, 'automatic' => $automatic],
        ] + ($automatic ? ['userid' => 0] : []));
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/aisimulator/attempt.php', ['id' => $this->objectid]);
    }

    /**
     * Description of what somebody did with an attempt.
     *
     * @param string $did What was done, for example "started".
     * @return string
     */
    protected function describe(string $did): string {
        $who = $this->other['automatic'] ? 'An automatic process' : "The user with id '$this->userid'";
        return "$who $did the attempt with id '$this->objectid' of the user with id '$this->relateduserid' in the simulation with "
            . "course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['aisimulatorid'], $this->other['automatic'])) {
            throw new \coding_exception('The values aisimulatorid and automatic must be set in other.');
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => attempts::TABLE, 'restore' => 'aisimulator_attempt'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['aisimulatorid' => ['db' => simulation::TABLE, 'restore' => 'aisimulator']];
    }
}
