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
 * Base class for the events of the grading plugin.
 *
 * Events from background work carry userid 0 and other['automatic'] = true, so the log never names the administrator.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends \core\event\base {
    /** @var string One of c, r, u and d. */
    protected const CRUD = 'c';

    /** @var string Table of the object. */
    protected const TABLE = \assignfeedback_privateai\local\drafts::TABLE;

    /** @var int Educational level. */
    protected const LEVEL = self::LEVEL_TEACHING;

    #[\Override]
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = static::LEVEL;
        $this->data['objecttable'] = static::TABLE;
    }

    /**
     * Create the event for a record that belongs to a learner.
     *
     * @param \assign $assign Assignment.
     * @param int $objectid Record.
     * @param int $userid Who did it, 0 for background work.
     * @param int $learnerid Learner, 0 for a group.
     * @param array $other Further details, never texts.
     * @return static
     */
    protected static function build(\assign $assign, int $objectid, int $userid, int $learnerid, array $other = []): static {
        return static::create([
            'context' => $assign->get_context(),
            'objectid' => $objectid,
            'userid' => $userid,
            'relateduserid' => $learnerid ?: null,
            // Logs must not reveal who is graded while that is hidden from the graders.
            'anonymous' => (int)$assign->is_blind_marking(),
            'other' => $other + ($userid ? [] : ['automatic' => true]),
        ]);
    }

    /**
     * Who did it, for descriptions.
     *
     * @return string
     */
    protected function actor_text(): string {
        return empty($this->userid) ? 'An automatic process' : "The user with id '{$this->userid}'";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/assign/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => static::TABLE, 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
