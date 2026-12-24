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

namespace assignfeedback_privateai\local;

use assignfeedback_privateai\event\log_entry_created;
use assignfeedback_privateai\event\log_entry_deleted;

/**
 * What learners say about their own use of AI for an assignment.
 *
 * Learners write it themselves. Nothing is taken from their conversations with the assistant.
 *
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_log {
    /** @var string Table. */
    public const TABLE = 'assignfeedback_privateai_log';

    /** @var string[] What AI was used for, language strings purpose:... */
    public const PURPOSES = ['ideas', 'explain', 'sources', 'language', 'feedback', 'code', 'text', 'other'];

    /** @var int Entries one learner can write per assignment. */
    public const MAX_ENTRIES = 50;

    /**
     * Whether an assignment asks its learners.
     *
     * @param \assign $assign Assignment.
     * @return bool
     */
    public static function is_on(\assign $assign): bool {
        $plugin = gate::plugin($assign);
        return $plugin && $plugin->get_config('transparency');
    }

    /**
     * Whether a learner can change their entries: as long as they can change their work.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @return bool
     */
    public static function is_open(\assign $assign, int $userid): bool {
        return self::is_on($assign) && has_capability('mod/assign:submit', $assign->get_context(), $userid, false)
            && $assign->submissions_open($userid);
    }

    /**
     * Entries of learners, the oldest first.
     *
     * @param int $assignmentid Assignment.
     * @param int[] $userids Learners.
     * @return \stdClass[]
     */
    public static function entries(int $assignmentid, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        return $DB->get_records_select(
            self::TABLE,
            "assignment = :assignment AND userid $insql",
            $params + ['assignment' => $assignmentid],
            'timecreated, id'
        );
    }

    /**
     * Add an entry.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @param string $tool Name of the tool.
     * @param string $purpose One of PURPOSES.
     * @param string $note What the learner did with it, plain text.
     * @return int Entry id.
     */
    public static function add(\assign $assign, int $userid, string $tool, string $purpose, string $note): int {
        global $DB;
        $assignmentid = (int)$assign->get_instance()->id;
        if (!self::is_open($assign, $userid)) {
            throw new \moodle_exception('error:logclosed', gate::COMPONENT);
        }
        if ($DB->count_records(self::TABLE, ['assignment' => $assignmentid, 'userid' => $userid]) >= self::MAX_ENTRIES) {
            throw new \moodle_exception('error:logfull', gate::COMPONENT);
        }
        $entry = (object)['assignment' => $assignmentid, 'userid' => $userid,
            'tool' => \core_text::substr(trim($tool), 0, 255),
            'purpose' => in_array($purpose, self::PURPOSES, true) ? $purpose : 'other',
            'note' => trim($note), 'timecreated' => time()];
        $entry->id = (int)$DB->insert_record(self::TABLE, $entry);
        log_entry_created::create_from_entry($assign, $entry)->trigger();
        return $entry->id;
    }

    /**
     * Remove an entry of a learner.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Learner.
     * @param int $id Entry.
     */
    public static function delete(\assign $assign, int $userid, int $id): void {
        global $DB;
        if (!self::is_open($assign, $userid)) {
            throw new \moodle_exception('error:logclosed', gate::COMPONENT);
        }
        $key = ['id' => $id, 'userid' => $userid, 'assignment' => $assign->get_instance()->id];
        $entry = $DB->get_record(self::TABLE, $key);
        if ($entry) {
            $DB->delete_records(self::TABLE, $key);
            log_entry_deleted::create_from_entry($assign, $entry)->trigger();
        }
    }

    /**
     * Entries for a template.
     *
     * @param \stdClass[] $entries Entries.
     * @return array[]
     */
    public static function export(array $entries): array {
        return array_values(array_map(static fn(\stdClass $entry): array => [
            'id' => (int)$entry->id,
            'tool' => $entry->tool,
            'purpose' => get_string(
                'purpose:' . (in_array($entry->purpose, self::PURPOSES, true) ? $entry->purpose : 'other'),
                gate::COMPONENT
            ),
            'note' => $entry->note,
            'time' => userdate((int)$entry->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        ], $entries));
    }
}
