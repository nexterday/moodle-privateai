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

namespace tool_privateai_workflows\local\trigger;

use tool_privateai_workflows\local\audience;
use tool_privateai_workflows\local\occurrence;

/**
 * The grade of a learner in a quiz is below a limit. The grade is the one Moodle works out from all attempts.
 *
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class low_quiz_grade implements trigger {
    #[\Override]
    public function find(int $courseid, array $settings, int $teacherid, int $from, int $to): array {
        global $DB;
        $quiz = (int)$settings['quiz'];
        $grades = $DB->get_records_sql(
            "SELECT g.id, g.quiz, g.userid, g.timemodified, q.name, cm.id AS cmid
               FROM {quiz_grades} g
               JOIN {quiz} q ON q.id = g.quiz
               JOIN {course_modules} cm ON cm.instance = q.id
               JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
              WHERE q.course = :courseid AND q.grade > 0 AND g.grade * 100 < q.grade * :percent
                    AND g.timemodified > :fromtime AND g.timemodified <= :totime" . ($quiz ? ' AND q.id = :quiz' : '') . "
           ORDER BY g.timemodified, g.id",
            ['courseid' => $courseid, 'percent' => (int)$settings['percent'], 'fromtime' => $from, 'totime' => $to]
                + ($quiz ? ['quiz' => $quiz] : [])
        );
        $context = \context_course::instance($courseid);
        $found = [];
        foreach ($grades as $grade) {
            if (
                is_enrolled($context, $grade->userid, '', true)
                && audience::allows((int)$grade->cmid, $teacherid, (int)$grade->userid, 'mod/quiz:viewreports')
            ) {
                $found[] = new occurrence(
                    'q' . $grade->quiz . 'u' . $grade->userid,
                    (int)$grade->timemodified,
                    format_string($grade->name, true, ['context' => $context, 'escape' => false]),
                    (int)$grade->quiz,
                    (int)$grade->cmid,
                    (int)$grade->userid
                );
            }
        }
        return $found;
    }

    #[\Override]
    public function still_holds(\stdClass $item, array $settings): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1 FROM {quiz_grades} g JOIN {quiz} q ON q.id = g.quiz
              WHERE q.id = :quiz AND g.userid = :userid AND g.grade * 100 < q.grade * :percent",
            ['quiz' => $item->objectid, 'userid' => $item->userid, 'percent' => (int)$settings['percent']]
        );
    }

    #[\Override]
    public function may_see(\stdClass $item, int $teacherid): bool {
        return audience::allows((int)$item->cmid, $teacherid, (int)$item->userid, 'mod/quiz:viewreports');
    }
}
