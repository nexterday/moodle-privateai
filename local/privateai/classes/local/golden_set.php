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

namespace local_privateai\local;

use local_privateai\event\evaluation_question_changed;
use local_privateai\helper;

/**
 * Test questions of a course, written by its teachers. Test runs ask them to compare AI models.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class golden_set {
    /** @var string Table. */
    public const TABLE = 'local_privateai_evalq';

    /** @var int Most questions per course. More would block the AI server for too long. */
    public const MAX = 50;

    /**
     * Questions of a course.
     *
     * @param int $courseid Course.
     * @return \stdClass[] Records by id.
     */
    public static function get_all(int $courseid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['courseid' => $courseid], 'id');
    }

    /**
     * A question.
     *
     * @param int $id Question id.
     * @param int $courseid Course it has to belong to.
     * @return \stdClass
     */
    public static function get(int $id, int $courseid): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'courseid' => $courseid], '*', MUST_EXIST);
    }

    /**
     * Add or change a question.
     *
     * @param int $courseid Course.
     * @param string $question Question.
     * @param int $cmid Activity an answer has to cite, 0 for any.
     * @param int $id Question to change, 0 to add one.
     * @return int Question id.
     */
    public static function save(int $courseid, string $question, int $cmid = 0, int $id = 0): int {
        global $DB;
        $question = trim($question);
        if ($question === '') {
            throw new \invalid_parameter_exception('Empty question.');
        }
        if ($cmid && !isset(get_fast_modinfo($courseid)->get_cms()[$cmid])) {
            throw new \invalid_parameter_exception('The activity is not in this course.');
        }
        $record = (object)['courseid' => $courseid, 'question' => $question, 'cmid' => $cmid,
            'usermodified' => helper::actor(), 'timemodified' => time()];
        if ($id) {
            $record->id = self::get($id, $courseid)->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            if ($DB->count_records(self::TABLE, ['courseid' => $courseid]) >= self::MAX) {
                throw new \moodle_exception('error:goldenmax', 'local_privateai', '', self::MAX);
            }
            $record->timecreated = $record->timemodified;
            $record->id = $DB->insert_record(self::TABLE, $record);
        }
        self::log((int)$record->id, $courseid, $id ? 'updated' : 'created');
        return (int)$record->id;
    }

    /**
     * Delete a question. Results of earlier runs keep their copy.
     *
     * @param int $id Question id.
     * @param int $courseid Course.
     */
    public static function delete(int $id, int $courseid): void {
        global $DB;
        self::get($id, $courseid);
        $DB->delete_records(self::TABLE, ['id' => $id]);
        self::log($id, $courseid, 'deleted');
    }

    /**
     * Identifies the questions of a course. Results are only comparable between runs with the same value.
     *
     * @param \stdClass[] $questions Questions.
     * @return string
     */
    public static function hash(array $questions): string {
        return sha1(json_encode(array_map(fn($q): array => [$q->question, (int)$q->cmid], array_values($questions))));
    }

    /**
     * Courses with test questions.
     *
     * @return \stdClass[] Records with id, fullname and questions (count), by course id.
     */
    public static function courses(): array {
        global $DB;
        return $DB->get_records_sql('SELECT c.id, c.fullname, COUNT(q.id) AS questions
                                       FROM {course} c
                                       JOIN {' . self::TABLE . '} q ON q.courseid = c.id
                                   GROUP BY c.id, c.fullname
                                   ORDER BY c.fullname, c.id');
    }

    /**
     * Log a change.
     *
     * @param int $id Question id.
     * @param int $courseid Course.
     * @param string $action created, updated or deleted.
     */
    private static function log(int $id, int $courseid, string $action): void {
        evaluation_question_changed::create(['objectid' => $id, 'context' => \context_course::instance($courseid),
            'userid' => helper::actor(), 'other' => ['action' => $action]])->trigger();
    }
}
