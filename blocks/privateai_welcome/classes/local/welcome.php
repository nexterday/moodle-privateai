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

namespace block_privateai_welcome\local;

use local_privateai\config;
use local_privateai\local\context_settings;
use local_privateai\local\course_plan;
use local_privateai\local\course_plan_page;
use local_privateai\local\desk;
use local_privateai\local\mission_control;
use local_privateai\local\policy;
use local_privateai\local\teacher_questions;

/**
 * What a person can do next with Private AI. Nothing here asks an AI server, so a dashboard is never slowed down by one.
 *
 * @package    block_privateai_welcome
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class welcome {
    /** @var string User preference: the first steps are hidden. */
    public const HIDDEN = 'block_privateai_welcome_hidden';

    /** @var int Most courses looked at. */
    private const MOST_COURSES = 12;

    /** @var int Most courses shown in one list. */
    private const MOST_SHOWN = 4;

    /**
     * Context of the template block_privateai_welcome/welcome for the current user.
     *
     * @param \moodle_url $page Page the block is on.
     * @return array
     */
    public static function export(\moodle_url $page): array {
        global $USER;
        $admin = self::admin();
        $data = [
            'any' => (bool)$admin, 'uniqid' => \html_writer::random_id('lpaiwel'), 'admin' => $admin, 'on' => config::is_enabled(),
            'from' => $page->out_as_local_url(false), 'wwwroot' => (new \moodle_url('/'))->out(false), 'sesskey' => sesskey(),
            'greeting' => get_string('hello', 'block_privateai_welcome', $USER->firstname),
            'locked' => '', 'courses' => [], 'hascourses' => false, 'steps' => null, 'canshow' => false,
            'next' => null, 'hasdesk' => false, 'desk' => '', 'teaching' => [], 'hasteaching' => false,
        ];
        if (!$data['on']) {
            return $data;
        }
        $courses = self::courses();
        $learning = self::learning($courses);
        $data['locked'] = $learning ? policy::get_state((int)$USER->id)['message'] : '';
        $data['courses'] = array_slice($learning, 0, self::MOST_SHOWN);
        $data['hascourses'] = $learning && $data['locked'] === '';
        $data['teaching'] = self::teaching($courses);
        $data['hasteaching'] = (bool)$data['teaching'];
        if ($courses && desk::is_enabled()) {
            $data['next'] = desk::export()['next'];
            $data['hasdesk'] = $data['next'] !== null;
        }
        if ($data['hascourses'] && desk::is_enabled()) {
            // Without a course, the page of the assistant shows the desk.
            $data['desk'] = (new \moodle_url('/local/privateai/index.php'))->out(false);
        }
        if ($data['hascourses']) {
            $data = self::steps($learning[0]['url']) + $data;
        }
        $data['any'] = $admin || $learning || $data['hasteaching'] || $data['hasdesk'];
        return $data;
    }

    /**
     * Courses of the current user, the last used first.
     *
     * @return \stdClass[]
     */
    private static function courses(): array {
        global $DB, $USER;
        $courses = enrol_get_my_courses(['id', 'fullname', 'shortname', 'visible']);
        $last = $courses ? $DB->get_records_menu('user_lastaccess', ['userid' => $USER->id], '', 'courseid, timeaccess') : [];
        uasort($courses, static fn(\stdClass $a, \stdClass $b): int
            => [(int)($last[$b->id] ?? 0), (int)$b->id] <=> [(int)($last[$a->id] ?? 0), (int)$a->id]);
        return array_slice($courses, 0, self::MOST_COURSES, true);
    }

    /**
     * Courses in which the person can ask the assistant.
     *
     * @param \stdClass[] $courses Courses.
     * @return array[] Keys name and url.
     */
    private static function learning(array $courses): array {
        $list = [];
        foreach ($courses as $course) {
            $context = \context_course::instance((int)$course->id);
            if (has_capability('local/privateai:use', $context) && context_settings::is_available($context, 'chat')) {
                $list[] = ['name' => self::name($course, $context), 'url' => (new \moodle_url(
                    '/local/privateai/index.php',
                    ['courseid' => $course->id]
                ))->out(false)];
            }
        }
        return $list;
    }

    /**
     * Courses the person teaches, with what can be made or looked at there.
     *
     * @param \stdClass[] $courses Courses.
     * @return array[] Keys name and links (label, url, count).
     */
    private static function teaching(array $courses): array {
        $list = [];
        foreach ($courses as $course) {
            $links = self::teacher_links((int)$course->id);
            if ($links) {
                $list[] = ['name' => self::name($course, \context_course::instance((int)$course->id)), 'links' => $links];
            }
            if (count($list) === self::MOST_SHOWN) {
                break;
            }
        }
        return $list;
    }

    /**
     * Pages for teachers of one course. Each page checks the same rights again.
     *
     * @param int $courseid Course.
     * @return array[] Keys label, url and count (0 for none).
     */
    private static function teacher_links(int $courseid): array {
        global $USER;
        $context = \context_course::instance($courseid);
        $links = [];
        $add = static function (string $label, \moodle_url $url, int $count = 0) use (&$links): void {
            $links[] = ['label' => get_string($label, 'block_privateai_welcome'), 'url' => $url->out(false), 'count' => $count];
        };
        $has = static fn(string $capability, string $feature): bool => has_capability($capability, $context)
            && context_settings::is_available($context, $feature);
        if ($has(teacher_questions::CAPABILITY, teacher_questions::FEATURE)) {
            $add('link:questions', teacher_questions::url($context), count(teacher_questions::open($context, (int)$USER->id)));
        }
        if ($has('local/privateai:generatequiz', 'teachertools')) {
            $add('link:quiz', new \moodle_url('/local/privateai/quizgen.php', ['courseid' => $courseid]));
        }
        if (course_plan::is_available($context)) {
            $add('link:build', course_plan_page::url($courseid));
        }
        if ($has('local/privateai:viewinsights', 'insights')) {
            $add('link:insights', new \moodle_url('/local/privateai/insights.php', ['courseid' => $courseid]));
        }
        return $links;
    }

    /**
     * The first steps of a new person.
     *
     * @param string $assistant Address of the assistant.
     * @return array Keys steps (null when hidden or done) and canshow.
     */
    private static function steps(string $assistant): array {
        global $DB, $USER;
        $asked = $DB->record_exists('local_privateai_messages', ['userid' => $USER->id, 'role' => 'user']);
        $hidden = (bool)get_user_preferences(self::HIDDEN, 0);
        if ($hidden || $asked) {
            return ['steps' => null, 'canshow' => $hidden && !$asked];
        }
        return ['canshow' => false, 'steps' => ['assistant' => $assistant]];
    }

    /**
     * What an administrator should know, from Moodle's own records.
     *
     * @return array|null Keys status, text, url and label, or null for everybody else.
     */
    private static function admin(): ?array {
        if (!has_capability('local/privateai:missioncontrol', \context_system::instance())) {
            return null;
        }
        $next = mission_control::next_action([], []);
        $state = self::health();
        $url = new \moodle_url('/local/privateai/missioncontrol.php');
        if ($next['status'] === mission_control::WARN) {
            $state = mission_control::WARN;
        }
        $bad = in_array($state, [mission_control::WARN, mission_control::ERROR], true);
        $issetup = $next['status'] === mission_control::WARN;
        return [
            'status' => $bad ? $state : mission_control::OK,
            'isok' => !$bad,
            'text' => $issetup ? $next['text'] : get_string('health:' . $state, 'block_privateai_welcome'),
            'url' => $url->out(false),
        ];
    }

    /**
     * The worst state of the last hour: errors of the servers and waiting background tasks.
     *
     * @return string
     */
    private static function health(): string {
        $cache = \cache::make('block_privateai_welcome', 'health');
        $state = $cache->get('state');
        if (!is_string($state)) {
            $state = mission_control::worst(array_column(mission_control::topology()['stages'], 'state'));
            $cache->set('state', $state);
        }
        return $state;
    }

    /**
     * Name of a course for a template.
     *
     * @param \stdClass $course Course.
     * @param \context_course $context Its context.
     * @return string
     */
    private static function name(\stdClass $course, \context_course $context): string {
        return format_string($course->fullname, true, ['context' => $context, 'escape' => false]);
    }
}
