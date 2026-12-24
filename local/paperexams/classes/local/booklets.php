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

namespace local_paperexams\local;

/**
 * The numbers that stand on the answer sheets in place of names.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class booklets {
    /** @var string Table. */
    public const TABLE = 'local_paperexams_booklet';

    /** @var int Highest number. */
    private const HIGHEST = 9999;

    /**
     * Give a number to everybody who has none, and keep some spare ones. Numbers that exist stay, because they may be printed.
     *
     * @param exam $exam Exam.
     * @param int $spare Spare booklets there should be.
     * @return int How many numbers are new.
     */
    public static function prepare(exam $exam, int $spare): int {
        global $DB;
        $rows = $DB->get_records(self::TABLE, ['cmid' => $exam->cm->id]);
        $new = array_values(array_diff(array_keys($exam->learners()), array_column($rows, 'userid')));
        // The order must not tell who has which number.
        shuffle($new);
        $free = count(array_filter($rows, static fn(\stdClass $row): bool => !$row->userid));
        $new = array_merge($new, array_fill(0, max(0, min(50, $spare) - $free), 0));
        $number = $rows ? max(array_map('intval', array_column($rows, 'number'))) : 0;
        if ($number + count($new) > self::HIGHEST) {
            throw new \moodle_exception('booklets:toomany', exam::COMPONENT);
        }
        $DB->insert_records(self::TABLE, array_map(static function (int $userid) use ($exam, &$number): \stdClass {
            return (object)['cmid' => $exam->cm->id, 'number' => ++$number, 'userid' => $userid];
        }, $new));
        return count($new);
    }

    /**
     * Booklets somebody may see.
     *
     * @param exam $exam Exam.
     * @param int $userid Who asks.
     * @return \stdClass[] Rows by number.
     */
    public static function all(exam $exam, int $userid): array {
        global $DB;
        $rows = $DB->get_records(self::TABLE, ['cmid' => $exam->cm->id], 'number', 'number, id, userid');
        if ($exam->may_manage($userid)) {
            return $rows;
        }
        $learners = $exam->learners($userid);
        return array_filter($rows, static fn(\stdClass $row): bool => isset($learners[$row->userid]));
    }

    /**
     * Send the list of numbers and names, to hand out the sheets.
     *
     * @param exam $exam Exam.
     * @param int $userid Who asks.
     */
    public static function send_list(exam $exam, int $userid): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $names = $exam->learners($userid);
        $csv = new \csv_export_writer();
        $csv->set_filename(clean_filename($exam->cm->get_name()));
        $csv->add_data([get_string('booklets:number', exam::COMPONENT), get_string('fullname')]);
        foreach (self::all($exam, $userid) as $number => $booklet) {
            $name = isset($names[$booklet->userid]) ? fullname($names[$booklet->userid]) : '';
            // A name must not become a formula in a spreadsheet.
            $csv->add_data([$number, preg_replace('/^(?=[=+\-@\t\r])/', "'", $name)]);
        }
        $csv->download_file();
    }

    /**
     * Number of a learner.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return int 0 when there is none.
     */
    public static function number_of(exam $exam, int $userid): int {
        global $DB;
        $key = ['cmid' => $exam->cm->id, 'userid' => $userid];
        return $userid ? (int)$DB->get_field(self::TABLE, 'number', $key, IGNORE_MULTIPLE) : 0;
    }

    /**
     * Who wrote a booklet.
     *
     * @param exam $exam Exam.
     * @param int $number Number.
     * @return int Learner, 0 when nobody knows.
     */
    public static function writer_of(exam $exam, int $number): int {
        global $DB;
        return (int)$DB->get_field(self::TABLE, 'userid', ['cmid' => $exam->cm->id, 'number' => $number]);
    }

    /**
     * Say who wrote a spare booklet.
     *
     * @param exam $exam Exam.
     * @param int $number Number.
     * @param int $userid Learner. The number the learner had becomes a spare one, when it has no pages.
     */
    public static function assign(exam $exam, int $number, int $userid): void {
        global $DB;
        $booklet = $DB->get_record(self::TABLE, ['cmid' => $exam->cm->id, 'number' => $number], '*', MUST_EXIST);
        if ($booklet->userid || !isset($exam->learners()[$userid])) {
            throw new \moodle_exception('booklets:notfree', exam::COMPONENT);
        }
        $old = self::number_of($exam, $userid);
        if ($old && $DB->record_exists(pages::TABLE, ['cmid' => $exam->cm->id, 'booklet' => $old])) {
            throw new \moodle_exception('booklets:hasone', exam::COMPONENT, '', $old);
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field(self::TABLE, 'userid', 0, ['cmid' => $exam->cm->id, 'userid' => $userid]);
        $DB->set_field(self::TABLE, 'userid', $userid, ['id' => $booklet->id]);
        $transaction->allow_commit();
    }
}
