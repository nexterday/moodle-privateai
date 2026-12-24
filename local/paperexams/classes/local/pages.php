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
 * Scanned pages of an exam and where they belong.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages {
    /** @var string Table. */
    public const TABLE = 'local_paperexams_page';

    /** @var string Table of uploaded files. */
    public const STACKS = 'local_paperexams_stack';

    /** @var string File area of the pages. */
    public const AREA = 'page';

    /** @var string File area of uploaded files until they are taken apart. */
    public const UPLOADS = 'stack';

    /** @var string[] Files that can be uploaded. */
    public const TYPES = ['.pdf', '.jpg', '.jpeg', '.png'];

    /** @var int Most pages of an exam. */
    public const MOST = 5000;

    /** @var int The place is not known. */
    public const NOWHERE = 0;

    /** @var int The place is a guess. */
    public const GUESS = 1;

    /** @var int The place stands on the page. */
    public const CODE = 2;

    /** @var int A person has said where it belongs. */
    public const PERSON = 3;

    /** @var int Nobody asked for the page to be read. */
    public const UNREAD = 0;

    /** @var int The page waits for a model. */
    public const WAITING = 1;

    /** @var int The page was read. */
    public const READ = 2;

    /** @var int The page could not be read. */
    public const FAILED = 3;

    /**
     * A page of an exam.
     *
     * @param int $id Page.
     * @param exam $exam Exam.
     * @return \stdClass|null
     */
    public static function get(int $id, exam $exam): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'cmid' => $exam->cm->id]) ?: null;
    }

    /**
     * Whether somebody may see a page.
     *
     * @param exam $exam Exam.
     * @param \stdClass $page Page.
     * @param int $userid User.
     * @return bool
     */
    public static function may_see(exam $exam, \stdClass $page, int $userid): bool {
        if ($exam->may_manage($userid)) {
            return true;
        }
        if ((int)$page->placed < self::CODE) {
            return false;
        }
        if ($exam->may_mark($userid)) {
            return isset(booklets::all($exam, $userid)[$page->booklet]);
        }
        return booklets::number_of($exam, $userid) === (int)$page->booklet && reviews::is_visible($exam, $userid)
            && isset(self::of($exam, (int)$page->booklet, true)[$page->id]);
    }

    /**
     * Picture of a page.
     *
     * @param exam $exam Exam.
     * @param int $id Page.
     * @return \stored_file|null
     */
    public static function file(exam $exam, int $id): ?\stored_file {
        $files = get_file_storage()->get_area_files($exam->context->id, exam::COMPONENT, self::AREA, $id, 'id', false);
        return reset($files) ?: null;
    }

    /**
     * Pages of a booklet whose place is certain, in order.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @param bool $single Leave out pages that are there twice. One of them is the work of somebody else.
     * @return \stdClass[] By id. The field double tells whether another page has the same place.
     */
    public static function of(exam $exam, int $booklet, bool $single = false): array {
        global $DB;
        $rows = $booklet ? $DB->get_records_select(
            self::TABLE,
            'cmid = :cmid AND booklet = :booklet AND placed >= :placed',
            ['cmid' => $exam->cm->id, 'booklet' => $booklet, 'placed' => self::CODE],
            'page, id'
        ) : [];
        $times = array_count_values(array_column($rows, 'page'));
        foreach ($rows as $row) {
            $row->double = $times[$row->page] > 1;
        }
        return $single ? array_filter($rows, static fn(\stdClass $row): bool => !$row->double) : $rows;
    }

    /**
     * How far the pages are: what is there for each booklet, and what needs a person.
     *
     * @param exam $exam Exam.
     * @return array Keys: booklets (pages that are there, by number), loose (pages without a certain place or there twice),
     *               waiting and failed (numbers of pages to be read), unread and total.
     */
    public static function overview(exam $exam): array {
        global $DB;
        $found = ['booklets' => [], 'loose' => [], 'waiting' => 0, 'failed' => 0, 'unread' => 0, 'total' => 0];
        $rows = $DB->get_records(
            self::TABLE,
            ['cmid' => $exam->cm->id],
            'stackid, position',
            'id, stackid, position, booklet, page, placed, state'
        );
        $times = [];
        foreach ($rows as $row) {
            $found['total']++;
            $found['waiting'] += (int)$row->state === self::WAITING ? 1 : 0;
            $found['failed'] += (int)$row->state === self::FAILED ? 1 : 0;
            $found['unread'] += (int)$row->state === self::UNREAD ? 1 : 0;
            if ((int)$row->placed >= self::CODE) {
                $times[$row->booklet][$row->page][] = (int)$row->id;
            }
        }
        foreach ($rows as $row) {
            $row->double = (int)$row->placed >= self::CODE && count($times[$row->booklet][$row->page]) > 1;
            // As long as a model may still find the code, nobody has to look for the place.
            if ($row->double || ((int)$row->placed < self::CODE && (int)$row->state !== self::WAITING)) {
                $found['loose'][] = $row;
            }
        }
        foreach ($times as $booklet => $pages) {
            ksort($pages);
            $found['booklets'][$booklet] = array_keys($pages);
        }
        return $found;
    }

    /**
     * Put a page into a booklet.
     *
     * @param exam $exam Exam.
     * @param int $id Page.
     * @param int $booklet Number.
     * @param int $page Page of the booklet.
     * @return bool False when there is no such place.
     */
    public static function place(exam $exam, int $id, int $booklet, int $page): bool {
        global $DB;
        $known = $DB->record_exists(booklets::TABLE, ['cmid' => $exam->cm->id, 'number' => $booklet]);
        if (!$known || $page < 1 || $page > (int)$exam->record->length || !($row = self::get($id, $exam))) {
            return false;
        }
        suggestions::forget($exam, [(int)$row->booklet, $booklet]);
        $DB->update_record(self::TABLE, (object)['id' => $id, 'booklet' => $booklet, 'page' => $page, 'placed' => self::PERSON]);
        return true;
    }

    /**
     * Put the loose pages of a scan into booklets one after the other. For stacks that are complete and in order.
     *
     * @param exam $exam Exam.
     * @param int $stackid Scan.
     * @param int $booklet Number of the first booklet.
     * @return int Pages that got a place.
     */
    public static function place_in_order(exam $exam, int $stackid, int $booklet): int {
        global $DB;
        $select = 'cmid = :cmid AND stackid = :stackid AND placed < :placed';
        $ids = $DB->get_fieldset_select(self::TABLE, 'id', $select . ' ORDER BY position', ['cmid' => $exam->cm->id,
            'stackid' => $stackid, 'placed' => self::CODE]);
        $numbers = $DB->get_fieldset_select(booklets::TABLE, 'number', 'cmid = :cmid AND number >= :first ORDER BY number', [
            'cmid' => $exam->cm->id, 'first' => $booklet]);
        $length = (int)$exam->record->length;
        $count = 0;
        foreach ($ids as $i => $id) {
            $number = (int)($numbers[intdiv($i, $length)] ?? 0);
            $count += $number && self::place($exam, (int)$id, $number, $i % $length + 1) ? 1 : 0;
        }
        return $count;
    }

    /**
     * Delete pages.
     *
     * @param exam $exam Exam.
     * @param int[] $ids Pages.
     */
    public static function delete(exam $exam, array $ids): void {
        global $DB;
        foreach ($ids as $id) {
            $page = self::get((int)$id, $exam);
            if ($page) {
                suggestions::forget($exam, [(int)$page->booklet]);
                get_file_storage()->delete_area_files($exam->context->id, exam::COMPONENT, self::AREA, (int)$id);
                $DB->delete_records(self::TABLE, ['id' => $id]);
            }
        }
    }

    /**
     * Delete a scan with all of its pages.
     *
     * @param exam $exam Exam.
     * @param int $stackid Scan.
     */
    public static function delete_stack(exam $exam, int $stackid): void {
        global $DB;
        self::delete($exam, $DB->get_fieldset_select(self::TABLE, 'id', 'cmid = :cmid AND stackid = :stackid', [
            'cmid' => $exam->cm->id, 'stackid' => $stackid]));
        get_file_storage()->delete_area_files($exam->context->id, exam::COMPONENT, self::UPLOADS, $stackid);
        $DB->delete_records(self::STACKS, ['cmid' => $exam->cm->id, 'id' => $stackid]);
    }
}
