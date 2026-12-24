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

use local_privateai\config;
use local_privateai\local\desk\deadlines;
use local_privateai\local\desk\news;
use local_privateai\local\desk\requirements;

/**
 * The desk of a learner: what is due next, this week, and what is new, in all courses.
 *
 * Everything comes from Moodle and nothing from a model, so the desk also works while the AI server is off. It includes courses
 * without the assistant, because a deadline that is missing here would do harm.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class desk {
    /** @var string User preference: only the next deadline and the question box. */
    public const SIMPLE = 'local_privateai_desk_simple';

    /** @var string User preference: whether to show what is new. */
    public const NEWS = 'local_privateai_desk_news';

    /** @var int Most entries of what is new. */
    private const MOST_NEWS = 8;

    /**
     * Whether the desk is switched on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return config::is_enabled() && (bool)config::get('desk', 1);
    }

    /**
     * Forget what was read for a user, after something of theirs changed.
     *
     * @param int $userid User.
     */
    public static function forget(int $userid): void {
        \cache::make('local_privateai', 'desk')->delete($userid);
    }

    /**
     * Context of the template local_privateai/desk for the current user.
     *
     * @return array
     */
    public static function export(): array {
        global $USER;
        $userid = (int)$USER->id;
        $data = self::read($userid);
        $now = time();
        $todo = array_filter($data['deadlines'], static fn(array $item): bool => $item['state'] !== deadlines::DONE);
        $next = array_filter($todo, static fn(array $item): bool => $item['time'] >= $now);
        $late = array_filter($todo, static fn(array $item): bool => $item['time'] < $now);
        $key = array_key_first($next) ?? array_key_last($late);
        $week = array_filter($data['deadlines'], static fn(array $item, int $id): bool
            => $id !== $key && $item['time'] >= $now && $item['time'] < $now + WEEKSECS, ARRAY_FILTER_USE_BOTH);
        unset($late[$key]);
        $show = static fn(array $items): array => array_values(array_map(static fn(array $item): array
            => self::show($item, $data['courses'], $now), $items));
        $issimple = (bool)get_user_preferences(self::SIMPLE, 0);
        $hasnews = !$issimple && get_user_preferences(self::NEWS, 1);
        $news = array_map(static fn(array $item): array => ['name' => $item['name'], 'url' => $item['url'],
            'course' => $data['courses'][$item['courseid']], 'kind' => get_string('desk:' . $item['kind'], 'local_privateai'),
            'when' => userdate($item['time'], get_string('strftimedayshort', 'langconfig'))], $data['news']);
        $grades = [];
        foreach ($issimple || !config::tool_enabled('explain') ? [] : $data['grades'] as $id) {
            $grades[] = ['courseid' => $id, 'name' => $data['courses'][$id]];
        }
        return [
            'uniqid' => \html_writer::random_id('lpaidesk'),
            'next' => $key === null ? null : self::show($data['deadlines'][$key], $data['courses'], $now),
            'full' => !$issimple,
            'late' => $show($late),
            'haslate' => (bool)$late,
            'week' => $show($week),
            'hasweek' => (bool)$week,
            'shownews' => $hasnews,
            'news' => $hasnews ? array_slice($news, 0, self::MOST_NEWS) : [],
            'hasnews' => $hasnews && $news,
            'morenews' => max(0, count($news) - self::MOST_NEWS),
            'grades' => $grades,
            'hasgrades' => (bool)$grades,
            'simple' => $issimple,
            'newson' => (bool)get_user_preferences(self::NEWS, 1),
        ];
    }

    /**
     * Read deadlines and news, or take what was read a moment ago.
     *
     * @param int $userid User.
     * @return array Keys: courses (names by id), deadlines, news and grades (ids of courses with a grade report).
     */
    private static function read(int $userid): array {
        $cache = \cache::make('local_privateai', 'desk');
        $courses = array_filter(
            enrol_get_users_courses($userid, true, 'id, fullname, visible, cacherev, showgrades'),
            static fn(\stdClass $course): bool => $course->visible
                || has_capability('moodle/course:viewhiddencourses', \context_course::instance($course->id), $userid)
        );
        // A change of an activity raises the revision of its course.
        $state = sha1(json_encode([current_language(), array_column($courses, 'cacherev', 'id')]));
        $data = $cache->get($userid);
        if (is_array($data) && $data['state'] === $state) {
            return $data;
        }
        $ids = array_map('intval', array_keys($courses));
        $names = [];
        foreach ($courses as $id => $course) {
            $names[$id] = format_string($course->fullname, true, ['context' => \context_course::instance($id)]);
        }
        $deadlines = array_map(static fn(array $item): array => $item + ['rows' => $item['time'] < time() + WEEKSECS
            ? requirements::of(get_fast_modinfo($item['courseid'], $userid)->get_cm($item['cmid']), $userid)
            : []], deadlines::collect($userid, $ids));
        $data = ['state' => $state, 'courses' => $names, 'deadlines' => $deadlines, 'news' => (new news($userid, $ids))->collect(),
            'grades' => array_values(array_filter($ids, static fn(int $id): bool => grade_breakdown::is_open($id, $userid)))];
        $cache->set($userid, $data);
        return $data;
    }

    /**
     * A deadline for the template.
     *
     * @param array $item Deadline.
     * @param string[] $courses Names of courses by id.
     * @param int $now Time.
     * @return array
     */
    private static function show(array $item, array $courses, int $now): array {
        global $USER;
        $say = static fn(string $key, mixed $a = null): string => get_string('desk:' . $key, 'local_privateai', $a);
        if (!$item['rows']) {
            $cm = get_fast_modinfo($item['courseid'], (int)$USER->id)->get_cm($item['cmid']);
            $item['rows'] = requirements::of($cm, (int)$USER->id);
        }
        $rows = [];
        foreach ($item['rows'] as $label => $value) {
            // The date of the deadline stands above already.
            if ($value !== userdate($item['time'], get_string('strftimedaydatetime', 'langconfig'))) {
                $rows[] = ['label' => $label, 'value' => $value];
            }
        }
        $left = abs($item['time'] - $now);
        // Nobody needs minutes when there are days.
        $step = $left > 2 * DAYSECS ? DAYSECS : ($left > DAYSECS ? HOURSECS : MINSECS);
        $left = format_time(max(MINSECS, $left - $left % $step));
        return [
            'name' => $item['name'],
            'url' => $item['url'],
            'course' => $courses[$item['courseid']],
            'when' => userdate($item['time'], get_string('strftimedayshort', 'langconfig')) . ', '
                . userdate($item['time'], get_string('strftimetime', 'langconfig')),
            'left' => $item['state'] === deadlines::DONE ? '' : $say($item['time'] < $now ? 'ago' : 'left', $left),
            'islate' => $item['time'] < $now && $item['state'] !== deadlines::DONE,
            'isdone' => $item['state'] === deadlines::DONE,
            'state' => $item['state'] === '' ? '' : $say('state_' . $item['state']),
            'rows' => $rows,
            'hasrows' => (bool)$rows,
            'question' => $say('question', $item['name']),
        ];
    }
}
