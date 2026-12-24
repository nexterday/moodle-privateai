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

namespace assignfeedback_privateai\event;

/**
 * Base class for the events about what learners say about their use of AI.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class log_entry_base extends base {
    /** @var string Table of the object. */
    protected const TABLE = \assignfeedback_privateai\local\ai_log::TABLE;

    /** @var int Educational level. */
    protected const LEVEL = self::LEVEL_PARTICIPATING;

    /**
     * Create the event for an entry. Learners write and remove their own entries only.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $entry Entry.
     * @return static
     */
    public static function create_from_entry(\assign $assign, \stdClass $entry): static {
        return static::build($assign, (int)$entry->id, (int)$entry->userid, (int)$entry->userid);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => static::TABLE, 'restore' => 'assignfeedback_privateai_log'];
    }
}
