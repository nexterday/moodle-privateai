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

namespace local_privateai\local\desk;

/**
 * Finds activities, teachers and groups by name, within what a user may see.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class places {
    /** @var int Most results of one kind. */
    private const MOST = 5;

    /**
     * Activities whose name fits best.
     *
     * @param string $name Name, or a part of it.
     * @param int $userid User.
     * @param int[] $courseids Courses.
     * @param bool $issentence Whether the name stands somewhere in a longer text. Then more of it must fit.
     * @return \cm_info[] The best first, none when no word fits.
     */
    public static function activities(string $name, int $userid, array $courseids, bool $issentence = false): array {
        $wanted = self::words($name);
        $found = [];
        foreach ($courseids as $courseid) {
            foreach (get_fast_modinfo($courseid, $userid)->cms as $cm) {
                if (!$cm->uservisible || !$cm->url || $cm->deletioninprogress) {
                    continue;
                }
                $words = self::words($cm->get_formatted_name(['escape' => false]));
                $score = self::overlap($wanted, $words);
                if ($score && (!$issentence || self::is_named($wanted, $words))) {
                    // Among names with the same words the shorter one fits better.
                    $found[] = [$score - count($words) / 1000, $cm];
                }
            }
        }
        usort($found, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
        $best = $found ? (int)ceil($found[0][0]) : 0;
        $found = array_filter($found, static fn(array $hit): bool => (int)ceil($hit[0]) === $best);
        return array_slice(array_column($found, 1), 0, self::MOST);
    }

    /**
     * The names that fit best.
     *
     * @param string $name Wanted name.
     * @param string[] $names Names by id.
     * @return string[] Names by id, all of them when none fits.
     */
    public static function best(string $name, array $names): array {
        $wanted = self::words($name);
        $scores = array_map(static fn(string $other): int => self::overlap($wanted, self::words($other)), $names);
        $best = max($scores ?: [0]);
        return array_filter($names, static fn(int $id): bool => $scores[$id] === $best, ARRAY_FILTER_USE_KEY);
    }

    /**
     * People who are shown as contacts of the courses.
     *
     * @param int[] $courseids Courses.
     * @return array[] Keys: name, role and course.
     */
    public static function teachers(array $courseids): array {
        $people = [];
        foreach ($courseids as $courseid) {
            $course = get_course($courseid);
            foreach ((new \core_course_list_element($course))->get_course_contacts() as $contact) {
                $people[] = ['name' => $contact['username'], 'role' => $contact['rolename'],
                    'course' => \local_privateai\helper::name($course->fullname, \context_course::instance($courseid))];
            }
        }
        return $people;
    }

    /**
     * Groups of the user.
     *
     * @param int $userid User.
     * @param int[] $courseids Courses.
     * @return array[] Keys: name and course.
     */
    public static function groups(int $userid, array $courseids): array {
        $groups = [];
        foreach ($courseids as $courseid) {
            $context = \context_course::instance($courseid);
            foreach (groups_get_all_groups($courseid, $userid) as $group) {
                // Some groups are secret, even to their members.
                if ((int)($group->visibility ?? GROUPS_VISIBILITY_ALL) !== GROUPS_VISIBILITY_NONE) {
                    $groups[] = ['name' => \local_privateai\helper::name($group->name, $context),
                        'course' => \local_privateai\helper::name(get_course($courseid)->fullname, $context)];
                }
            }
        }
        return $groups;
    }

    /**
     * Words of a name.
     *
     * @param string $name Name.
     * @return string[]
     */
    private static function words(string $name): array {
        $words = preg_split('/[^\p{L}\p{N}]+/u', \core_text::strtolower($name), -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique($words ?: []));
    }

    /**
     * Whether a text names an activity: all of its words, or two of them with one that means something.
     *
     * @param string[] $text Words of the text.
     * @param string[] $words Words of the name.
     * @return bool
     */
    private static function is_named(array $text, array $words): bool {
        $found = array_filter($words, static fn(string $word): bool => self::overlap([$word], $text) > 0);
        $telling = array_filter($found, static fn(string $word): bool => \core_text::strlen($word) > 4 || is_numeric($word));
        return $telling && (count($found) === count($words) || count($found) > 1);
    }

    /**
     * How many wanted words stand in a name. Short words only count when they are the same.
     *
     * @param string[] $wanted Wanted words.
     * @param string[] $words Words of the name.
     * @return int
     */
    private static function overlap(array $wanted, array $words): int {
        return count(array_filter($wanted, static function (string $word) use ($words): bool {
            foreach ($words as $other) {
                if (
                    $word === $other || (\core_text::strlen($word) > 3 && \core_text::strlen($other) > 3
                        && (str_starts_with($word, $other) || str_starts_with($other, $word)))
                ) {
                    return true;
                }
            }
            return false;
        }));
    }
}
