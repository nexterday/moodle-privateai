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
 * Compares the points a model suggests with those of the teacher. Only points given without seeing the suggestions count, because
 * people tend to follow what they are shown.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class comparison {
    /** @var int Below this number of booklets, chance can decide the result. */
    private const FEW = 20;

    /** @var int Most differences listed. */
    private const LISTED = 200;

    /**
     * Keep the points a teacher has given, once for each suggestion and before the comparison shows it to anybody.
     *
     * @param exam $exam Exam.
     * @param int|null $booklet Number, null for all.
     */
    public static function capture(exam $exam, ?int $booklet = null): void {
        global $DB;
        $key = ['cmid' => $exam->cm->id, 'state' => suggestions::DONE] + ($booklet === null ? [] : ['booklet' => $booklet]);
        $drafts = array_filter($DB->get_records(suggestions::TABLE, $key), static fn(\stdClass $row): bool => $row->given === null);
        $basis = $drafts ? suggestions::basis($exam, suggestions::criteria($exam)) : '';
        $writers = $drafts ? $DB->get_records(booklets::TABLE, ['cmid' => $exam->cm->id], '', 'number, userid, suggested') : [];
        foreach ($drafts as $draft) {
            $writer = $writers[$draft->booklet] ?? null;
            $fits = $writer && $writer->userid && $draft->basis === $basis;
            $given = $fits ? marking::by_criterion($exam, (int)$writer->userid) : [];
            if ($given) {
                $DB->update_record(suggestions::TABLE, (object)['id' => $draft->id, 'given' => json_encode($given),
                    'seen' => (int)($draft->seen || (int)$writer->suggested === suggestions::SHOWN)]);
            }
        }
    }

    /**
     * Data of the page.
     *
     * @param exam $exam Exam.
     * @param int $userid Teacher.
     * @return array
     */
    public static function export(exam $exam, int $userid): array {
        global $DB;
        self::capture($exam);
        $criteria = suggestions::criteria($exam);
        $basis = suggestions::basis($exam, $criteria);
        $model = suggestions::model($exam);
        $mine = array_filter(booklets::all($exam, $userid), static fn(\stdClass $row): bool => (bool)$row->userid);
        $left = ['outdated' => 0, 'other' => 0, 'unmarked' => 0, 'seen' => 0];
        $pairs = [];
        $key = ['cmid' => $exam->cm->id, 'state' => suggestions::DONE];
        foreach ($DB->get_records(suggestions::TABLE, $key, 'booklet, id') as $draft) {
            if (!isset($mine[$draft->booklet])) {
                continue;
            }
            $why = match (true) {
                $draft->basis !== $basis => 'outdated',
                $draft->model !== $model => 'other',
                $draft->given === null => 'unmarked',
                (bool)$draft->seen => 'seen',
                default => '',
            };
            if ($why !== '') {
                $left[$why]++;
                continue;
            }
            $pairs[(int)$draft->booklet] = [json_decode($draft->given, true), json_decode((string)$draft->content, true) ?: []];
        }
        return self::figures($exam, $criteria, $pairs) + $left + ['model' => $model, 'few' => count($pairs) < self::FEW,
            'left' => array_sum($left) > 0, 'booklets' => count($pairs), 'has' => (bool)$pairs,
            'comparing' => suggestions::is_on($exam) && !suggestions::is_shown($exam),
            'backurl' => view::url($exam, 'index')->out(false)];
    }

    /**
     * Count how often both gave the same points.
     *
     * @param exam $exam Exam.
     * @param array[] $criteria Criteria by id.
     * @param array[] $pairs By booklet: points of the teacher and suggestions, both by criterion.
     * @return array
     */
    private static function figures(exam $exam, array $criteria, array $pairs): array {
        $rows = [];
        $sum = ['count' => 0, 'same' => 0, 'more' => 0, 'fewer' => 0, 'none' => 0, 'full' => 0, 'doubtful' => 0];
        $differences = [];
        foreach ($criteria as $id => $criterion) {
            $row = array_fill_keys(array_keys($sum), 0);
            $max = suggestions::highest($criterion);
            foreach ($pairs as $booklet => [$given, $found]) {
                if (!isset($given[$id])) {
                    continue;
                }
                $points = $found[$id]['points'] ?? null;
                $result = self::judge((float)$given[$id], $points === null ? null : (float)$points);
                $row['count']++;
                $row[$result]++;
                $row['full'] += (int)(self::judge((float)$given[$id], $max) === 'same');
                if ($result !== 'same') {
                    $row['doubtful'] += (int)!empty($found[$id]['doubtful']);
                    $differences[] = ['booklet' => $booklet, 'criterion' => $criterion['name'],
                        'url' => view::url($exam, 'mark', ['booklet' => $booklet])->out(false),
                        'given' => view::points((float)$given[$id]), 'none' => $points === null,
                        'suggested' => $points === null ? '' : view::points((float)$points),
                        'reason' => (string)($found[$id]['reason'] ?? '')];
                }
            }
            foreach ($row as $key => $value) {
                $sum[$key] += $value;
            }
            $rows[] = ['name' => $criterion['name'], 'percent' => self::percent($row)] + $row;
        }
        usort($differences, static fn(array $a, array $b): int => $a['booklet'] <=> $b['booklet']);
        $totals = array_filter($pairs, static fn(array $pair): bool => self::judge(
            (float)array_sum($pair[0]),
            (float)array_sum(array_column($pair[1], 'points'))
        ) === 'same');
        $sum += ['percent' => self::percent($sum), 'different' => $sum['count'] - $sum['same']];
        return ['criteria' => $rows, 'sum' => $sum,
            'totals' => count($totals), 'differences' => array_slice($differences, 0, self::LISTED),
            'hasdifferences' => (bool)$differences, 'cut' => count($differences) > self::LISTED ? self::LISTED : 0];
    }

    /**
     * How a suggestion relates to the points of the teacher.
     *
     * @param float $given Points of the teacher.
     * @param float|null $suggested Suggested points.
     * @return string same, more, fewer or none.
     */
    private static function judge(float $given, ?float $suggested): string {
        if ($suggested === null) {
            return 'none';
        }
        if (abs($given - $suggested) < 0.005) {
            return 'same';
        }
        return $suggested > $given ? 'more' : 'fewer';
    }

    /**
     * Share of the same points.
     *
     * @param array $row Keys count and same.
     * @return int Per cent, rounded down so that 100 means every one.
     */
    private static function percent(array $row): int {
        return $row['count'] ? intdiv(100 * $row['same'], $row['count']) : 0;
    }
}
