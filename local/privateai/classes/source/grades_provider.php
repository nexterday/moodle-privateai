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

namespace local_privateai\source;

use local_privateai\config;

/**
 * Indexes a private grade summary per student and course (opt-in).
 *
 * Each summary belongs to its student and is only retrieved for that student (or by users with
 * local/privateai:readprivate). Hidden grade items and hidden grades are left out.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grades_provider implements provider_interface {
    /** @var int Maximum students summarised per course and run. */
    private const MAX_USERS = 5000;

    #[\Override]
    public function get_sourcetype(): string {
        return 'grades';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('grades');
    }

    #[\Override]
    public function get_modnames(): array {
        return [];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        $courseitem = $DB->get_record('grade_items', ['courseid' => $course->id, 'itemtype' => 'course'], 'id');
        if (!$courseitem || !$course->showgrades) {
            return;
        }
        $context = \context_course::instance((int)$course->id);
        // One query for every grade of the course; summaries are built per user in PHP.
        $sql = "SELECT gg.id, gg.userid, gg.itemid, gg.finalgrade, gi.itemname, gi.itemtype, gi.grademax,
                       CASE WHEN gi.hidden = 0 AND gg.hidden = 0 THEN 0 ELSE 1 END AS concealed
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gi.id = gg.itemid
                 WHERE gi.courseid = :courseid AND gg.finalgrade IS NOT NULL
              ORDER BY gg.userid, gi.sortorder";
        $rs = $DB->get_recordset_sql($sql, ['courseid' => $course->id]);
        $current = null;
        $lines = [];
        $totalid = 0;
        $total = '';
        $conceals = false;
        $users = 0;
        $coursename = format_string($course->fullname, true, ['context' => $context]);
        foreach ($rs as $row) {
            if ($current !== null && (int)$row->userid !== $current) {
                if ($totalid) {
                    yield $this->summary($course, $coursename, $current, $totalid, $conceals ? $lines : [...$lines, $total]);
                }
                $lines = [];
                $totalid = 0;
                $total = '';
                $conceals = false;
                if (++$users >= self::MAX_USERS) {
                    break;
                }
            }
            $current = (int)$row->userid;
            if ($row->itemtype === 'course') {
                $totalid = (int)$row->id;
            }
            if ((int)$row->concealed) {
                // The total would give the hidden part away.
                $conceals = true;
                continue;
            }
            if ($row->itemtype === 'category') {
                // Subtotals have no name, and they would give a hidden grade away as the total does.
                continue;
            }
            $line = ($row->itemtype === 'course' ? get_string('coursetotal', 'grades')
                : format_string((string)$row->itemname, true, ['context' => $context]))
                . ': ' . format_float((float)$row->finalgrade, 2) . ' / ' . format_float((float)$row->grademax, 2);
            if ($row->itemtype === 'course') {
                $total = $line;
            } else {
                $lines[] = $line;
            }
        }
        $rs->close();
        if ($current !== null && $totalid && $users < self::MAX_USERS) {
            yield $this->summary($course, $coursename, $current, $totalid, $conceals ? $lines : [...$lines, $total]);
        }
    }

    /**
     * Build one student's summary.
     *
     * @param \stdClass $course Course.
     * @param string $coursename Formatted course name.
     * @param int $userid Student.
     * @param int $gradeid Id of the course total grade, used as a stable source id.
     * @param string[] $lines Grade lines.
     * @return document
     */
    private function summary(\stdClass $course, string $coursename, int $userid, int $gradeid, array $lines): document {
        $label = get_string('index:gradesummary', 'local_privateai', $coursename);
        return new document(
            'grades',
            $gradeid,
            (int)$course->id,
            0,
            $label,
            $label . "\n" . implode("\n", $lines),
            '/grade/report/user/index.php?id=' . (int)$course->id,
            $userid,
            0,
            true
        );
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        return [];
    }
}
