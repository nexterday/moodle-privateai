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
 * Event: rubric or marking guide drafted.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grading_form_drafted extends base {
    /** @var string Table of the object. */
    protected const TABLE = 'grading_definitions';

    /**
     * Create the event for a grading form.
     *
     * @param \assign $assign Assignment.
     * @param int $definitionid Definition.
     * @param string $method rubric or guide.
     * @param int $userid Who asked.
     * @return static
     */
    public static function create_from_definition(\assign $assign, int $definitionid, string $method, int $userid): static {
        return static::build($assign, $definitionid, $userid, 0, ['method' => $method]);
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:gradingformdrafted', 'assignfeedback_privateai');
    }

    #[\Override]
    public function get_description() {
        return $this->actor_text() . " had the grading form with id '{$this->objectid}' drafted.";
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'grading_definitions', 'restore' => 'grading_definition'];
    }
}
