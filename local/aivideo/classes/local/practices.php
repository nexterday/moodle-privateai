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

namespace local_aivideo\local;

use local_aivideo\event\practice_created;
use local_aivideo\event\practice_deleted;
use local_aivideo\event\practice_updated;
use local_privateai\api;

/**
 * Speaking exercises of a course. A teacher describes who the learner talks to and about what; every learner then has their own
 * dialogues, see dialogues.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class practices {
    /** @var string Table. */
    public const TABLE = 'local_aivideo_practices';

    /** @var string[] Levels of the Common European Framework of Reference for Languages. */
    public const LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    /** @var int[] How often the learner speaks. */
    public const TURNS = [4, 6, 8, 12, 16, 20];

    /** @var int[] Characters of the texts of a teacher. */
    public const MAX = ['title' => 255, 'role' => 500, 'situation' => 1000, 'goals' => 500];

    /**
     * Whether a user may write exercises in a course.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    public static function can_manage(\context_course $context, int $userid): bool {
        return (int)$context->instanceid !== (int)SITEID && has_capability('local/aivideo:generate', $context, $userid);
    }

    /**
     * Whether a user may practise in a course.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    public static function can_practise(\context_course $context, int $userid): bool {
        return (int)$context->instanceid !== (int)SITEID && !isguestuser($userid)
            && has_capability('local/aivideo:voicelab', $context, $userid);
    }

    /**
     * Whether speaking practice belongs into the menu of a course: learners see it once there is something to practise.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    public static function is_offered(\context_course $context, int $userid): bool {
        global $DB;
        if (!api::is_enabled_for($context) || !api::is_client_enabled('local_aivideo')) {
            return false;
        }
        return self::can_manage($context, $userid) || (self::can_practise($context, $userid)
            && $DB->record_exists(self::TABLE, ['courseid' => $context->instanceid, 'visible' => 1]));
    }

    /**
     * Why nobody can talk right now.
     *
     * @param \context_course $context Course.
     * @return string Message for the user, empty when everything is ready.
     */
    public static function obstacle(\context_course $context): string {
        $engine = api::get_engine_state(partner::TASK);
        $policy = api::get_policy_state($context);
        return match (true) {
            !api::is_enabled_for($context), !api::is_client_enabled('local_aivideo') => get_string('notice:off', 'local_aivideo'),
            !$engine['ready'] => $engine['message'],
            $policy['resting'] => $policy['message'],
            api::has_open_quiz_attempt($context) => get_string('notice:quiz', 'local_aivideo'),
            $policy['groundedonly'] => get_string('practice:grounded', 'local_aivideo'),
            default => '',
        };
    }

    /**
     * One exercise.
     *
     * @param int $id Id.
     * @return \stdClass|null
     */
    public static function get(int $id): ?\stdClass {
        global $DB;
        $record = $DB->get_record(self::TABLE, ['id' => $id]);
        return $record ? self::cast($record) : null;
    }

    /**
     * Exercises of a course.
     *
     * @param int $courseid Course.
     * @param bool $withhidden Also those learners do not see.
     * @return \stdClass[]
     */
    public static function in_course(int $courseid, bool $withhidden): array {
        global $DB;
        $conditions = ['courseid' => $courseid] + ($withhidden ? [] : ['visible' => 1]);
        return array_map(self::cast(...), $DB->get_records(self::TABLE, $conditions, 'title ASC, id ASC'));
    }

    /**
     * Store an exercise.
     *
     * @param int $courseid Course.
     * @param \stdClass $data Fields title, language, level, role, situation, goals, maxturns and visible.
     * @param int $userid Who does it.
     * @param int $id Exercise to change, 0 for a new one.
     * @return int Id.
     */
    public static function save(int $courseid, \stdClass $data, int $userid, int $id = 0): int {
        global $DB;
        $record = (object)['visible' => (int)!empty($data->visible), 'timemodified' => jobs::now()];
        foreach (self::MAX as $name => $length) {
            $record->$name = \core_text::substr(trim(fix_utf8((string)($data->$name ?? ''))), 0, $length);
        }
        $record->language = captions::language_code((string)$data->language);
        $record->level = in_array($data->level, self::LEVELS, true) ? $data->level : 'A2';
        $record->maxturns = in_array((int)$data->maxturns, self::TURNS, true) ? (int)$data->maxturns : 8;
        if ($record->title === '' || $record->role === '' || $record->language === '') {
            throw new \moodle_exception('error:practiceincomplete', 'local_aivideo');
        }
        if ($id) {
            $record->id = $DB->get_field(self::TABLE, 'id', ['id' => $id, 'courseid' => $courseid], MUST_EXIST);
            $DB->update_record(self::TABLE, $record);
        } else {
            $record->courseid = $courseid;
            $record->userid = $userid;
            $record->timecreated = $record->timemodified;
            $id = (int)$DB->insert_record(self::TABLE, $record);
        }
        $practice = self::get($id);
        $event = isset($record->courseid) ? practice_created::class : practice_updated::class;
        $event::create_for($practice->id, $practice)->trigger();
        return $id;
    }

    /**
     * Remove an exercise with the dialogues of all learners.
     *
     * @param \stdClass $practice Exercise.
     */
    public static function delete(\stdClass $practice): void {
        global $DB;
        dialogues::delete_where('practiceid = :practiceid', ['practiceid' => $practice->id]);
        $DB->delete_records(self::TABLE, ['id' => $practice->id]);
        practice_deleted::create_for($practice->id, $practice)->trigger();
    }

    /**
     * Remove everything of a course that is gone.
     *
     * @param int $courseid Course.
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $where = 'practiceid IN (SELECT id FROM {' . self::TABLE . '} WHERE courseid = :courseid)';
        dialogues::delete_where($where, ['courseid' => $courseid]);
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * How many learners used each exercise of a course. Teachers see this number, not the dialogues.
     *
     * With separate groups, a teacher who may not see all groups gets the number for their own groups, and 0 without a group.
     *
     * @param \context_course $context Course.
     * @param int $teacherid Teacher.
     * @return int[] Numbers by id of the exercise.
     */
    public static function learners(\context_course $context, int $teacherid): array {
        global $DB;
        $courseid = (int)$context->instanceid;
        $where = '';
        $params = ['courseid' => $courseid];
        if (
            groups_get_course_groupmode(get_course($courseid)) == SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $context, $teacherid)
        ) {
            // Groups that are only for messages or lists do not count, as in Moodle itself.
            $groups = array_keys(groups_get_all_groups($courseid, $teacherid, 0, 'g.id', false, true));
            if (!$groups) {
                return [];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED);
            $where = "AND d.userid IN (SELECT gm.userid FROM {groups_members} gm WHERE gm.groupid $insql)";
            $params += $inparams;
        }
        return array_map('intval', $DB->get_records_sql_menu(
            'SELECT d.practiceid, COUNT(DISTINCT d.userid)
               FROM {' . dialogues::TABLE . '} d
               JOIN {' . self::TABLE . '} p ON p.id = d.practiceid
              WHERE p.courseid = :courseid ' . $where . '
           GROUP BY d.practiceid',
            $params
        ));
    }

    /**
     * A record with numbers as numbers.
     *
     * @param \stdClass $record Record.
     * @return \stdClass
     */
    private static function cast(\stdClass $record): \stdClass {
        foreach (['id', 'courseid', 'userid', 'maxturns', 'visible', 'timecreated', 'timemodified'] as $name) {
            $record->$name = (int)$record->$name;
        }
        return $record;
    }
}
