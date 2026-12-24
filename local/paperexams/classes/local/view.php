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
 * Data for the templates.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class view {
    /** @var int Most loose pages shown at a time. */
    private const LOOSE = 50;

    /**
     * Address of a page of this plugin.
     *
     * @param exam $exam Exam.
     * @param string $script Name of the script.
     * @param array $params More parameters.
     * @return \moodle_url
     */
    public static function url(exam $exam, string $script, array $params = []): \moodle_url {
        return new \moodle_url("/local/paperexams/$script.php", ['id' => $exam->cm->id] + $params);
    }

    /**
     * Address of the picture of a page.
     *
     * @param exam $exam Exam.
     * @param int $id Page.
     * @return string
     */
    private static function picture(exam $exam, int $id): string {
        return \moodle_url::make_pluginfile_url($exam->context->id, exam::COMPONENT, pages::AREA, $id, '/', 'page.jpg')->out(false);
    }

    /**
     * The start page for teachers.
     *
     * @param exam $exam Exam.
     * @param int $userid Teacher.
     * @return array
     */
    public static function index(exam $exam, int $userid): array {
        global $DB;
        $manage = $exam->may_manage($userid);
        $found = pages::overview($exam);
        $names = $exam->shows_names($userid) ? $exam->learners($userid) : [];
        $length = (int)$exam->record->length;
        $suggest = suggestions::is_on($exam);
        $shown = suggestions::is_shown($exam);
        $problem = $suggest ? suggestions::obstacle($exam) : '';
        $drafts = $suggest ? $DB->get_records_menu(suggestions::TABLE, ['cmid' => $exam->cm->id], '', 'booklet, state') : [];
        $rows = [];
        foreach (booklets::all($exam, $userid) as $number => $booklet) {
            $there = $found['booklets'][$number] ?? [];
            $user = $names[$booklet->userid] ?? null;
            $grade = $booklet->userid ? marking::current($exam, (int)$booklet->userid) : null;
            $markable = $there && $booklet->userid && $exam->may_mark($userid);
            $draft = (int)($drafts[$number] ?? -1);
            $rows[] = ['number' => $number, 'name' => $user ? fullname($user) : '', 'spare' => !$booklet->userid,
                'there' => count($there), 'missing' => implode(', ', $there ? array_diff(range(1, $length), $there) : []),
                'marked' => (bool)$grade, 'empty' => !$there,
                'markurl' => $markable ? self::url($exam, 'mark', ['booklet' => $number])->out(false) : null,
                'checkurl' => $suggest && $problem === '' && $markable && (!$grade || !$shown)
                    && !in_array($draft, [suggestions::WAITING, suggestions::DONE], true)
                    ? self::url($exam, 'check', ['booklet' => $number])->out(false) : null,
                'suggested' => $markable && $draft === suggestions::DONE,
                'suggesting' => $markable && $draft === suggestions::WAITING,
                'unknown' => $there && !$booklet->userid];
        }
        $states = ['waiting', 'done', 'failed'];
        $stacks = $manage ? array_values(array_map(static fn(\stdClass $stack): array => ['id' => $stack->id,
            'filename' => $stack->filename, 'date' => userdate((int)$stack->timecreated),
            'state' => get_string('stack:' . $states[$stack->state], exam::COMPONENT), 'done' => (int)$stack->state === 1,
        ], $DB->get_records(pages::STACKS, ['cmid' => $exam->cm->id], 'id'))) : [];
        $loose = array_map(static fn(\stdClass $page): array => ['id' => $page->id, 'position' => $page->position,
            'stackid' => $page->stackid, 'url' => self::picture($exam, (int)$page->id), 'booklet' => $page->booklet ?: '',
            'page' => $page->page ?: '', 'guess' => (int)$page->placed === pages::GUESS, 'double' => $page->double,
        ], array_slice($manage ? $found['loose'] : [], 0, self::LOOSE));
        $reviews = array_map(static fn(\stdClass $review): array => ['part' => $review->part,
            'number' => booklets::number_of($exam, (int)$review->userid), 'date' => userdate((int)$review->timecreated),
            'state' => get_string('review:state' . $review->state, exam::COMPONENT),
            'url' => self::url($exam, 'review', ['review' => $review->id])->out(false)], reviews::all($exam, $userid));
        $obstacle = reader::obstacle($exam);
        return ['manage' => $manage, 'actionurl' => self::url($exam, 'index')->out(false), 'sesskey' => sesskey(),
            'suggestproblem' => $problem,
            'compareurl' => $suggest && $exam->may_mark($userid) ? self::url($exam, 'compare')->out(false) : null,
            'length' => $length, 'rows' => $rows, 'hasrows' => (bool)$rows, 'names' => (bool)$names, 'stacks' => $stacks,
            'hasstacks' => (bool)$stacks, 'loose' => $loose, 'hasloose' => (bool)$loose, 'loosecount' => count($found['loose']),
            'more' => count($found['loose']) > count($loose), 'reviews' => array_values($reviews), 'hasreviews' => (bool)$reviews,
            'waiting' => $found['waiting'], 'failed' => $found['failed'], 'unread' => $found['unread'],
            'canread' => $manage && $found['unread'] + $found['failed'] > 0 && $obstacle['message'] === '',
            'outside' => reader::sends_outside(), 'uploadurl' => self::url($exam, 'upload')->out(false),
            'settingsurl' => self::url($exam, 'prepare')->out(false),
            'learners' => $manage && $names ? self::without_pages($exam, $names, $found['booklets']) : []];
    }

    /**
     * The next booklet with pages that has no suggestions. When teachers see them, booklets with points need none.
     *
     * @param exam $exam Exam.
     * @param int[] $numbers Booklets the teacher may mark, in order.
     * @param int $after Number of the booklet before.
     * @return int 0 when there is none.
     */
    public static function next_to_check(exam $exam, array $numbers, int $after): int {
        $shown = suggestions::is_shown($exam);
        foreach ($numbers as $number) {
            if (
                $number > $after && pages::of($exam, $number) && !suggestions::get($exam, $number)
                    && !($shown && marking::current($exam, booklets::writer_of($exam, $number)))
            ) {
                return $number;
            }
        }
        return 0;
    }

    /**
     * Learners who could have written a spare booklet.
     *
     * @param exam $exam Exam.
     * @param \stdClass[] $names Learners.
     * @param array $booklets Pages that are there by number.
     * @return array[]
     */
    private static function without_pages(exam $exam, array $names, array $booklets): array {
        $free = array_filter($names, static fn(\stdClass $user): bool
            => !isset($booklets[booklets::number_of($exam, (int)$user->id)]));
        return array_values(array_map(
            static fn(\stdClass $user): array => ['userid' => $user->id, 'name' => fullname($user)],
            $free
        ));
    }

    /**
     * Pages of a booklet with what a model read.
     *
     * @param exam $exam Exam.
     * @param int $booklet Number.
     * @param bool $lines Whether to show what a model read.
     * @param bool $single Whether to leave out pages that are there twice, as for the learner.
     * @return array
     */
    public static function booklet(exam $exam, int $booklet, bool $lines, bool $single = false): array {
        $pages = array_values(pages::of($exam, $booklet, $single));
        $missing = array_diff(range(1, (int)$exam->record->length), array_map('intval', array_column($pages, 'page')));
        return ['number' => $booklet, 'missing' => implode(', ', $missing), 'haspages' => (bool)$pages,
            'pages' => array_map(static function (\stdClass $page) use ($exam, $lines): array {
                $found = $lines && $page->content ? json_decode($page->content, true) : null;
                return ['page' => $page->page, 'double' => $page->double, 'url' => self::picture($exam, (int)$page->id),
                    'read' => is_array($found) && $found, 'nothing' => $found === [],
                    'lines' => array_map([self::class, 'line'], $found ?: [])];
            }, $pages)];
    }

    /**
     * A line in parts, so that doubtful places can be marked.
     *
     * @param array $line Line from the reader.
     * @return array Keys crossed and parts.
     */
    public static function line(array $line): array {
        $parts = [];
        $at = 0;
        foreach ($line['doubtful'] as [$start, $end]) {
            if ($start < $at) {
                continue;
            }
            $parts[] = ['text' => \core_text::substr($line['text'], $at, $start - $at), 'doubtful' => false];
            $parts[] = ['text' => \core_text::substr($line['text'], $start, $end - $start), 'doubtful' => true];
            $at = $end;
        }
        $parts[] = ['text' => \core_text::substr($line['text'], $at), 'doubtful' => false];
        return ['crossed' => $line['crossed'],
            'parts' => array_values(array_filter($parts, static fn(array $part): bool => $part['text'] !== ''))];
    }

    /**
     * Requests of a learner.
     *
     * @param exam $exam Exam.
     * @param int $userid Learner.
     * @return array[]
     */
    public static function requests(exam $exam, int $userid): array {
        global $DB;
        $rows = $DB->get_records(reviews::TABLE, ['cmid' => $exam->cm->id, 'userid' => $userid], 'timecreated DESC, id DESC');
        return array_values(array_map(static fn(\stdClass $review): array => ['part' => $review->part,
            'reason' => $review->reason, 'date' => userdate((int)$review->timecreated),
            // What the second look found is not shown before a teacher has decided.
            'answer' => (int)$review->state === reviews::FINISHED ? $review->answer : ''], $rows));
    }

    /**
     * Points in the way of the site.
     *
     * @param float $points Points.
     * @return string
     */
    public static function points(float $points): string {
        return format_float($points, 2, true, true);
    }
}
