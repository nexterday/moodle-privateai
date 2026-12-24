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
 * Base class for the events about drafts.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class draft_base extends base {
    /**
     * Create the event for a draft.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $draft Draft.
     * @param int $userid Who did it, 0 for background work.
     * @return static
     */
    public static function create_from_draft(\assign $assign, \stdClass $draft, int $userid): static {
        return static::build($assign, (int)$draft->id, $userid, (int)$draft->userid, [
            'submissionid' => (int)$draft->submission,
            'method' => $draft->method,
            'criterionid' => (int)$draft->criterionid,
        ]);
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['submissionid'])) {
            throw new \coding_exception("The 'submissionid' value must be set in other.");
        }
    }
}
