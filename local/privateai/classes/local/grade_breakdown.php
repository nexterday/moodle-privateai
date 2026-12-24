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

/**
 * How a course total comes about: the parts, their weight and what each adds.
 *
 * The weights are those Moodle stored when it calculated the total. The sum must give Moodle's total, otherwise there is no
 * explanation and never a second total. Learners get none either as soon as anything in the gradebook is hidden from them. The
 * reason is not named, so it says nothing about what is hidden.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grade_breakdown {
    /** @var float Largest difference to Moodle's total that comes from rounding. */
    private const ROUNDING = 0.01;

    /** @var \grade_category[] Categories by id. */
    private array $categories = [];

    /** @var \grade_item[] Items by id. */
    private array $items = [];

    /** @var \grade_grade[] Grades of the user by item. */
    private array $grades = [];

    /** @var string[] Parts: text by name. */
    private array $rows = [];

    /** @var string Total as the user sees it. */
    private string $total = '';

    /**
     * Constructor.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @param bool $seeshidden Whether hidden grades may be named.
     */
    private function __construct(
        /** @var int Course. */
        private readonly int $courseid,
        /** @var int Learner. */
        private readonly int $userid,
        /** @var bool Whether hidden grades may be named. */
        private readonly bool $seeshidden
    ) {
    }

    /**
     * Whether a learner sees weights and shares in the own grade report of a course.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return bool
     */
    public static function is_open(int $courseid, int $userid): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $context = \context_course::instance($courseid);
        if (
            !get_course($courseid)->showgrades || !has_capability('moodle/grade:view', $context, $userid)
                || !has_capability('gradereport/user:view', $context, $userid)
        ) {
            return false;
        }
        foreach (['showgrade', 'showweight', 'showcontributiontocoursetotal'] as $column) {
            if (!grade_get_setting($courseid, 'report_user_' . $column, $CFG->{'grade_report_user_' . $column} ?? 1)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Explain a total to the learner.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return self|null Null when it cannot be explained.
     */
    public static function for_learner(int $courseid, int $userid): ?self {
        $breakdown = new self($courseid, $userid, false);
        return self::is_open($courseid, $userid) && $breakdown->explain() ? $breakdown : null;
    }

    /**
     * Explain the total of a learner to somebody who may see all grades. The caller checks that.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return self|null Null when it cannot be explained.
     */
    public static function for_teacher(int $courseid, int $userid): ?self {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $seeshidden = has_capability('moodle/grade:viewhidden', \context_course::instance($courseid));
        $breakdown = new self($courseid, $userid, $seeshidden);
        return $breakdown->explain() ? $breakdown : null;
    }

    /**
     * The total as Moodle shows it.
     *
     * @return string
     */
    public function get_total(): string {
        return $this->total;
    }

    /**
     * The parts.
     *
     * @return string[] Text by name.
     */
    public function get_rows(): array {
        return $this->rows;
    }

    /**
     * Read the gradebook and go through all parts.
     *
     * @return bool Whether the parts give the total.
     */
    private function explain(): bool {
        $course = \grade_item::fetch_course_item($this->courseid);
        if ($course->needsupdate) {
            grade_regrade_final_grades($this->courseid);
        }
        foreach (\grade_category::fetch_all(['courseid' => $this->courseid]) ?: [] as $category) {
            $this->categories[(int)$category->id] = $category;
        }
        foreach (\grade_item::fetch_all(['courseid' => $this->courseid]) ?: [] as $item) {
            $this->items[(int)$item->id] = $item;
        }
        foreach (\grade_grade::fetch_all(['userid' => $this->userid]) ?: [] as $grade) {
            if (isset($this->items[(int)$grade->itemid])) {
                $grade->grade_item = $this->items[(int)$grade->itemid];
                $this->grades[(int)$grade->itemid] = $grade;
            }
        }
        $total = $this->items[(int)$course->id];
        $grade = $this->grades[(int)$course->id] ?? null;
        if ($grade?->finalgrade === null || $total->needsupdate || (!$this->seeshidden && $this->hides_something())) {
            return false;
        }
        $ispercent = str_starts_with((string)$total->get_displaytype(), (string)GRADE_DISPLAY_TYPE_PERCENTAGE);
        $range = $ispercent ? 100.0 : $grade->get_grade_max() - $grade->get_grade_min();
        if ((float)$grade->get_grade_min() || !$this->walk((int)$total->iteminstance, $total, 1.0, $range, '')) {
            return false;
        }
        $this->total = $this->value($grade);
        return true;
    }

    /**
     * Whether a learner has a grade in a course that is hidden from them.
     *
     * @param int $courseid Course.
     * @param int $userid Learner.
     * @return bool
     */
    public static function has_hidden_part(int $courseid, int $userid): bool {
        global $DB;
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gi.courseid = :courseid AND gg.userid = :userid AND gg.finalgrade IS NOT NULL
                    AND (gi.hidden = 1 OR gi.hidden > :now1 OR gg.hidden = 1 OR gg.hidden > :now2)",
            ['courseid' => $courseid, 'userid' => $userid, 'now1' => time(), 'now2' => time()]
        );
    }

    /**
     * Whether the gradebook holds anything this person must not learn about.
     *
     * @return bool
     */
    private function hides_something(): bool {
        $modinfo = get_fast_modinfo($this->courseid, $this->userid);
        foreach ($this->items as $id => $item) {
            // Only a letter is shown there, so the figures behind it stay unnamed.
            $isletter = (int)$item->get_displaytype() === GRADE_DISPLAY_TYPE_LETTER;
            if ($isletter || $item->is_hidden() || ($this->grades[$id] ?? null)?->is_hidden()) {
                return true;
            }
            if ($item->itemtype !== 'mod') {
                continue;
            }
            $cm = $modinfo->get_instances_of($item->itemmodule)[$item->iteminstance] ?? null;
            if ($cm && !$cm->uservisible && (!$cm->visible || !$cm->availableinfo)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Go through the parts of a category and check that they give its total.
     *
     * @param int $categoryid Category.
     * @param \grade_item $total Item with its total.
     * @param float $weight Weight of the category in the course total.
     * @param float $range Points of the course total.
     * @param string $path Name of the category, empty for the course.
     * @return bool Whether they do.
     */
    private function walk(int $categoryid, \grade_item $total, float $weight, float $range, string $path): bool {
        $sum = 0.0;
        foreach ($this->items as $id => $item) {
            $child = $item->is_category_item() ? $this->categories[(int)$item->iteminstance] : null;
            $parent = $child ? (int)$child->parent : (int)$item->categoryid;
            if (
                $item->is_course_item() || $parent !== $categoryid
                    || in_array((int)$item->gradetype, [GRADE_TYPE_NONE, GRADE_TYPE_TEXT], true)
            ) {
                continue;
            }
            $grade = $this->grades[$id] ?? null;
            $status = $grade ? (string)$grade->get_aggregationstatus() : 'novalue';
            $counts = in_array($status, ['used', 'extra'], true);
            if (!$counts && !in_array($status, ['novalue', 'dropped', 'excluded'], true)) {
                return false;
            }
            $own = $counts ? (float)$grade->get_aggregationweight() : 0.0;
            $share = $counts && $grade->finalgrade !== null ? self::share($grade) : 0.0;
            if ($share === null) {
                return false;
            }
            $sum += $own * $share;
            $name = $this->name($item, $child, $path);
            if ($child && $counts && $grade->finalgrade !== null) {
                if (!$this->walk((int)$child->id, $item, $weight * $own, $range, $name)) {
                    return false;
                }
                continue;
            }
            $this->add_row($name, $grade, $status, $weight * $own, $weight * $own * $share * $range);
        }
        $grade = $this->grades[(int)$total->id];
        $all = (float)$grade->get_grade_max() - (float)$grade->get_grade_min();
        return abs((float)$grade->get_grade_min() + $sum * $all - (float)$grade->finalgrade) <= self::ROUNDING;
    }

    /**
     * Share of the points that was reached.
     *
     * @param \grade_grade $grade Grade.
     * @return float|null Null without a range.
     */
    private static function share(\grade_grade $grade): ?float {
        $min = (float)$grade->get_grade_min();
        $range = (float)$grade->get_grade_max() - $min;
        return $range > 0 ? ((float)$grade->finalgrade - $min) / $range : null;
    }

    /**
     * Add a part.
     *
     * @param string $name Name.
     * @param \grade_grade|null $grade Grade.
     * @param string $status How Moodle counted it.
     * @param float $weight Weight in the course total.
     * @param float $adds Points it adds to the course total.
     */
    private function add_row(string $name, ?\grade_grade $grade, string $status, float $weight, float $adds): void {
        $hasgrade = $grade && $grade->finalgrade !== null;
        $key = match (true) {
            $status === 'used' && !$hasgrade => 'why:zero',
            $status === 'novalue' => 'why:nograde',
            default => 'why:' . $status,
        };
        $number = static fn(float $value): string => format_float($value, 2, true, true);
        $text = get_string($key, 'local_privateai', (object)['grade' => $hasgrade ? $this->value($grade) : '',
            'weight' => $number(100 * $weight), 'adds' => $number($adds)]);
        $late = (float)($grade->deductedmark ?? 0);
        if ($late > 0) {
            $text .= ' ' . get_string('why:late', 'local_privateai', $number($late));
        }
        $this->rows[$name] = $text;
    }

    /**
     * Name of a part, once only.
     *
     * @param \grade_item $item Item.
     * @param \grade_category|null $category Category, if the item is its total.
     * @param string $path Name of the category.
     * @return string
     */
    private function name(\grade_item $item, ?\grade_category $category, string $path): string {
        $context = \context_course::instance($this->courseid);
        $name = format_string((string)($category ?? $item)->get_name(), true, ['context' => $context]);
        $name = $path === '' ? $name : $path . ' › ' . $name;
        if ($this->seeshidden && ($item->is_hidden() || ($this->grades[(int)$item->id] ?? null)?->is_hidden())) {
            $name .= ' (' . get_string('hidden', 'grades') . ')';
        }
        $unique = $name;
        for ($i = 2; isset($this->rows[$unique]); $i++) {
            $unique = "$name ($i)";
        }
        return $unique;
    }

    /**
     * A grade the way the grade report shows it, with the most points.
     *
     * @param \grade_grade $grade Grade.
     * @return string
     */
    private function value(\grade_grade $grade): string {
        $item = clone $grade->grade_item;
        $item->grademax = $grade->get_grade_max();
        $item->grademin = $grade->get_grade_min();
        $value = grade_format_gradevalue((float)$grade->finalgrade, $item, true);
        $isreal = (int)$item->gradetype === GRADE_TYPE_VALUE && (int)$item->get_displaytype() === GRADE_DISPLAY_TYPE_REAL;
        return $isreal ? $value . ' / ' . format_float((float)$item->grademax, 2, true, true) : $value;
    }
}
