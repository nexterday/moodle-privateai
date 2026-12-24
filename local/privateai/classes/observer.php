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

namespace local_privateai;

use local_privateai\local\context_settings;
use local_privateai\local\course_plan;
use local_privateai\local\evaluation;
use local_privateai\local\teacher_questions;
use local_privateai\task\reindex_item;

/**
 * Keeps the index in step with course changes. Deletions happen at once; re-indexing is queued as ad hoc tasks.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A course module was created or updated.
     *
     * @param \core\event\base $event Event.
     */
    public static function course_module_changed(\core\event\base $event): void {
        reindex_item::queue((int)$event->courseid, (int)$event->objectid);
    }

    /**
     * A course module was deleted.
     *
     * @param \core\event\base $event Event.
     */
    public static function course_module_deleted(\core\event\base $event): void {
        global $DB;
        self::safe(fn() => db_manager::get_store()->delete_where(['cmid' => (int)$event->objectid]));
        $DB->set_field('local_privateai_evalq', 'cmid', 0, ['cmid' => (int)$event->objectid]);
        context_settings::delete_for_context((int)$event->contextid);
    }

    /**
     * Course settings, sections or groups changed.
     *
     * @param \core\event\base $event Event.
     */
    public static function course_changed(\core\event\base $event): void {
        reindex_item::queue((int)$event->courseid, 0);
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\base $event Event.
     */
    public static function course_deleted(\core\event\base $event): void {
        global $DB;
        $courseid = (int)$event->objectid;
        self::safe(fn() => db_manager::get_store()->delete_where(['courseid' => $courseid]));
        $DB->delete_records('local_privateai_messages', ['courseid' => $courseid]);
        $DB->delete_records('local_privateai_evalq', ['courseid' => $courseid]);
        $DB->delete_records('local_privateai_paperuse', ['courseid' => $courseid]);
        $DB->delete_records('local_privateai_fixes', ['courseid' => $courseid]);
        evaluation::delete_where('courseid = :courseid', ['courseid' => $courseid]);
        course_plan::delete_where(['courseid' => $courseid]);
        $DB->delete_records(teacher_questions::TABLE, ['courseid' => $courseid]);
        $DB->delete_records(teacher_questions::ANSWERS, ['courseid' => $courseid]);
        context_settings::delete_for_context((int)$event->contextid);
    }

    /**
     * Course content was deleted (reset or delete in progress).
     *
     * @param \core\event\base $event Event.
     */
    public static function course_content_deleted(\core\event\base $event): void {
        self::safe(fn() => db_manager::get_store()->delete_where(['courseid' => (int)$event->courseid]));
    }

    /**
     * A course was restored: index it soon.
     *
     * @param \core\event\base $event Event.
     */
    public static function course_restored(\core\event\base $event): void {
        if (!config::is_enabled()) {
            return;
        }
        $courseid = (int)$event->courseid;
        foreach (array_keys(get_fast_modinfo($courseid, -1)->get_cms()) as $cmid) {
            reindex_item::queue($courseid, (int)$cmid);
        }
        reindex_item::queue($courseid, 0);
    }

    /**
     * A user was deleted: remove their conversations, course plans, jobs, usage and private chunks.
     *
     * @param \core\event\base $event Event.
     */
    public static function user_deleted(\core\event\base $event): void {
        global $DB;
        $userid = (int)$event->objectid;
        $DB->delete_records('local_privateai_messages', ['userid' => $userid]);
        $DB->delete_records('local_privateai_jobs', ['userid' => $userid]);
        $DB->delete_records('local_privateai_usage', ['userid' => $userid]);
        $DB->delete_records('local_privateai_traces', ['userid' => $userid]);
        $DB->set_field('local_privateai_modelops', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('local_privateai_evalruns', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('local_privateai_evalq', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_privateai_paperuse', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field('local_privateai_fixes', 'usermodified', 0, ['usermodified' => $userid]);
        $DB->set_field(teacher_questions::ANSWERS, 'usermodified', 0, ['usermodified' => $userid]);
        course_plan::delete_where(['userid' => $userid]);
        teacher_questions::delete_questions('userid = ?', [$userid]);
        self::safe(fn() => db_manager::get_store()->delete_where(['userid' => $userid]));
    }

    /**
     * Forum content changed.
     *
     * @param \core\event\base $event Event.
     */
    public static function forum_changed(\core\event\base $event): void {
        if ($event->contextlevel == CONTEXT_MODULE) {
            reindex_item::queue((int)$event->courseid, (int)$event->contextinstanceid);
        }
    }

    /**
     * Content inside a module changed (for example a book chapter).
     *
     * @param \core\event\base $event Event.
     */
    public static function module_content_changed(\core\event\base $event): void {
        if ($event->contextlevel == CONTEXT_MODULE) {
            reindex_item::queue((int)$event->courseid, (int)$event->contextinstanceid);
        }
    }

    /**
     * Work or grades of a learner changed: read the desk again.
     *
     * @param \core\event\base $event Event.
     */
    public static function desk_changed(\core\event\base $event): void {
        local\desk::forget((int)($event->relateduserid ?: $event->userid));
    }

    /**
     * Run a store operation without letting an unreachable vector database break the event that triggered it.
     *
     * @param callable $operation Operation.
     */
    private static function safe(callable $operation): void {
        try {
            $operation();
        } catch (\Throwable $e) {
            debugging('local_privateai: index cleanup failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
