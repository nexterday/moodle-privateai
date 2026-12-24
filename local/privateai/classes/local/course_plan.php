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

use local_privateai\api;
use local_privateai\config;
use local_privateai\event\course_plan_created;
use local_privateai\event\course_plan_deleted;
use local_privateai\helper;

/**
 * Course plans: sections and activities drafted from a syllabus. A teacher sorts and changes a plan before anything is
 * added to the course.
 *
 * A plan belongs to the teacher who started it and is deleted once it was built.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_plan {
    /** @var string Table. */
    public const TABLE = 'local_privateai_plans';

    /** @var string File area of the syllabus, in the context of the course. */
    public const AREA = 'syllabus';

    /** @var string Status: the plan is being drafted. */
    public const PLANNING = 'planning';

    /** @var string Status: the teacher can change the plan. */
    public const REVIEW = 'review';

    /** @var string[] Activity types a plan can hold. */
    public const TYPES = ['page', 'lesson', 'assign', 'quiz', 'forum', 'h5pactivity'];

    /** @var int Sections in a plan. */
    public const MAX_SECTIONS = 20;

    /** @var int Activities in a plan. */
    public const MAX_CARDS = 60;

    /** @var int Points of an activity. */
    public const MAX_POINTS = 12;

    /** @var int[] Characters of the texts. */
    public const MAX = ['name' => 200, 'title' => 120, 'summary' => 1000, 'description' => 2000, 'point' => 400,
        'wishes' => 500, 'syllabus' => 200000];

    /** @var int Days after its last change a plan is deleted. */
    private const KEEP_DAYS = 90;

    /**
     * Whether a user can plan a course and add the result to it.
     *
     * @param \context_course $context Course.
     * @param int|null $userid User, null for the current one.
     * @return bool
     */
    public static function is_available(\context_course $context, ?int $userid = null): bool {
        return (int)$context->instanceid !== (int)SITEID && config::is_enabled()
            && context_settings::is_available($context, 'teachertools')
            && has_all_capabilities(
                ['local/privateai:buildcourse', 'moodle/course:update', 'moodle/course:manageactivities'],
                $context,
                $userid
            );
    }

    /**
     * Options of the field for syllabus files.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['maxfiles' => 5] + companion::options();
    }

    /**
     * Start a plan. A background job drafts it.
     *
     * @param \context_course $context Course.
     * @param string $name Name of the plan.
     * @param string $syllabus Text of the syllabus.
     * @param string $wishes What the teacher wants the course to look like.
     * @param int $draftid Draft area with files, 0 for none.
     * @return int Plan id.
     */
    public static function start(
        \context_course $context,
        string $name,
        string $syllabus,
        string $wishes = '',
        int $draftid = 0
    ): int {
        global $CFG, $DB, $USER;
        require_once($CFG->libdir . '/filelib.php');
        $now = time();
        $id = (int)$DB->insert_record(self::TABLE, (object)[
            'courseid' => $context->instanceid,
            'userid' => $USER->id,
            'name' => self::line($name, 'name'),
            'status' => self::PLANNING,
            'version' => 1,
            'jobid' => 0,
            'wishes' => self::text($wishes, 'wishes'),
            'syllabus' => self::text($syllabus, 'syllabus'),
            'planjson' => '{}',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        if ($draftid) {
            file_save_draft_area_files($draftid, $context->id, 'local_privateai', self::AREA, $id, self::file_options());
        }
        self::enqueue($id, $context);
        course_plan_created::create(['objectid' => $id, 'context' => $context, 'userid' => helper::actor()])->trigger();
        return $id;
    }

    /**
     * Queue the job that drafts a plan. It goes on where an earlier one stopped.
     *
     * @param int $id Plan id.
     * @param \context_course $context Course.
     */
    public static function enqueue(int $id, \context_course $context): void {
        global $DB;
        $jobid = api::enqueue_job('local_privateai', 'plan_course', ['planid' => $id], $context);
        $DB->set_field(self::TABLE, 'jobid', $jobid, ['id' => $id]);
    }

    /**
     * A plan.
     *
     * @param int $id Plan id.
     * @return \stdClass|null Record with the decoded plan in data.
     */
    public static function find(int $id): ?\stdClass {
        global $DB;
        $plan = $DB->get_record(self::TABLE, ['id' => $id]);
        if (!$plan) {
            return null;
        }
        foreach (['id', 'courseid', 'userid', 'version', 'jobid', 'timecreated', 'timemodified'] as $field) {
            $plan->$field = (int)$plan->$field;
        }
        $plan->data = json_decode((string)$plan->planjson, true) ?: [];
        return $plan;
    }

    /**
     * A plan of the current user.
     *
     * @param int $id Plan id.
     * @return \stdClass
     * @throws \moodle_exception When there is no such plan, or it belongs to someone else.
     */
    public static function require_own(int $id): \stdClass {
        global $USER;
        $plan = self::find($id);
        if (!$plan || $plan->userid !== (int)$USER->id) {
            throw new \moodle_exception('builder:noplan', 'local_privateai');
        }
        return $plan;
    }

    /**
     * Plans of the current user in a course.
     *
     * @param int $courseid Course.
     * @return \stdClass[] Records with id, name, status and timemodified, newest first.
     */
    public static function mine(int $courseid): array {
        global $DB, $USER;
        return $DB->get_records(
            self::TABLE,
            ['courseid' => $courseid, 'userid' => $USER->id],
            'timemodified DESC, id DESC',
            'id, name, status, timemodified'
        );
    }

    /**
     * Why a plan could not be drafted.
     *
     * @param \stdClass $plan Plan.
     * @return string|null Null while there is hope, or when the plan is ready.
     */
    public static function failure(\stdClass $plan): ?string {
        if ($plan->status !== self::PLANNING) {
            return null;
        }
        $job = api::get_job($plan->jobid);
        if ($job && $job->status !== api::JOB_FAILED) {
            return null;
        }
        return trim((string)($job->error ?? '')) ?: get_string('builder:failed', 'local_privateai');
    }

    /**
     * Keep what the job has drafted so far.
     *
     * @param int $id Plan id.
     * @param array $data Plan.
     * @param string $status Status.
     */
    public static function store(int $id, array $data, string $status = self::PLANNING): void {
        global $DB;
        $DB->update_record(self::TABLE, (object)['id' => $id, 'status' => $status, 'timemodified' => time(),
            'planjson' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
    }

    /**
     * Store the changes of a teacher.
     *
     * @param int $id Plan id.
     * @param int $version Version the changes are based on.
     * @param string $name Name of the plan.
     * @param array[] $sections Sections with their activities.
     * @return int New version.
     */
    public static function save(int $id, int $version, string $name, array $sections): int {
        global $DB;
        return self::locked($id, function () use ($id, $version, $name, $sections, $DB): int {
            $plan = self::require_own($id);
            if ($plan->status !== self::REVIEW || $plan->version !== $version) {
                throw new \moodle_exception('builder:changed', 'local_privateai');
            }
            $sections = self::clean_sections($sections);
            if (!$sections) {
                throw new \moodle_exception('builder:lastsection', 'local_privateai');
            }
            self::store($id, ['sections' => $sections] + $plan->data, self::REVIEW);
            $DB->update_record(self::TABLE, (object)['id' => $id, 'version' => $version + 1,
                'name' => self::line($name, 'name') ?: $plan->name]);
            return $version + 1;
        });
    }

    /**
     * Do something with a plan while nobody else changes it.
     *
     * @param int $id Plan id.
     * @param callable $work Work.
     * @return mixed What the work returns.
     */
    public static function locked(int $id, callable $work): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_privateai')->get_lock('plan' . $id, 10);
        if (!$lock) {
            throw new \moodle_exception('builder:busy', 'local_privateai');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * Delete a plan of the current user.
     *
     * @param \stdClass $plan Plan.
     */
    public static function delete(\stdClass $plan): void {
        self::delete_where(['id' => $plan->id]);
        course_plan_deleted::create(['objectid' => $plan->id, 'context' => \context_course::instance($plan->courseid),
            'userid' => helper::actor()])->trigger();
    }

    /**
     * Delete plans with their files.
     *
     * @param array $conditions Fields and values.
     */
    public static function delete_where(array $conditions): void {
        global $DB;
        foreach ($DB->get_records(self::TABLE, $conditions, '', 'id, courseid') as $plan) {
            self::remove($plan);
        }
    }

    /**
     * Delete plans nobody has worked on for a long time.
     *
     * @return int Number of plans.
     */
    public static function cleanup(): int {
        global $DB;
        $old = $DB->get_records_select(
            self::TABLE,
            'timemodified < :t',
            ['t' => time() - self::KEEP_DAYS * DAYSECS],
            '',
            'id, courseid'
        );
        array_map(self::remove(...), $old);
        return count($old);
    }

    /**
     * Delete a plan and its files.
     *
     * @param \stdClass $plan Record with id and courseid.
     */
    private static function remove(\stdClass $plan): void {
        global $DB;
        // The files of a deleted course went with its context.
        if ($context = \context_course::instance($plan->courseid, IGNORE_MISSING)) {
            get_file_storage()->delete_area_files($context->id, 'local_privateai', self::AREA, $plan->id);
        }
        $DB->delete_records(self::TABLE, ['id' => $plan->id]);
    }

    /**
     * Usable sections out of anything.
     *
     * @param mixed $sections Sections from a model or a browser.
     * @param bool $needtitles Whether to drop sections and activities without a title.
     * @return array[] Sections with title, summary and cards.
     */
    public static function clean_sections(mixed $sections, bool $needtitles = false): array {
        $clean = [];
        $room = self::MAX_CARDS;
        foreach (is_array($sections) ? $sections : [] as $section) {
            $title = is_array($section) ? self::line($section['title'] ?? '', 'title') : '';
            if (!is_array($section) || ($needtitles && $title === '') || count($clean) >= self::MAX_SECTIONS) {
                continue;
            }
            $cards = self::clean_cards($section['cards'] ?? [], $room, $needtitles);
            $room -= count($cards);
            $clean[] = ['title' => $title, 'summary' => self::text($section['summary'] ?? '', 'summary'), 'cards' => $cards];
        }
        return $clean;
    }

    /**
     * Usable activities out of anything.
     *
     * @param mixed $cards Activities from a model or a browser.
     * @param int $room How many there may be.
     * @param bool $needtitles Whether to drop activities without a title.
     * @return array[] Activities with type, title, description and points.
     */
    public static function clean_cards(mixed $cards, int $room, bool $needtitles): array {
        $clean = [];
        foreach (is_array($cards) ? $cards : [] as $card) {
            $title = is_array($card) ? self::line($card['title'] ?? '', 'title') : '';
            if (!is_array($card) || ($needtitles && $title === '') || count($clean) >= $room) {
                continue;
            }
            $points = is_array($card['points'] ?? null) ? $card['points'] : [];
            $points = array_filter(array_map(fn(mixed $point): string => self::line($point, 'point'), $points), 'strlen');
            $clean[] = [
                'type' => in_array($card['type'] ?? '', self::TYPES, true) ? $card['type'] : self::TYPES[0],
                'title' => $title,
                'description' => self::text($card['description'] ?? '', 'description'),
                'points' => array_slice(array_values($points), 0, self::MAX_POINTS),
            ];
        }
        return $clean;
    }

    /**
     * Plain text on one line.
     *
     * @param mixed $value Value.
     * @param string $kind Key of MAX.
     * @return string
     */
    private static function line(mixed $value, string $kind): string {
        return trim(preg_replace('/\s+/u', ' ', self::text($value, $kind)) ?? '');
    }

    /**
     * Plain text without control characters, cut to its limit.
     *
     * @param mixed $value Value.
     * @param string $kind Key of MAX.
     * @return string
     */
    private static function text(mixed $value, string $kind): string {
        $text = is_scalar($value) ? fix_utf8((string)$value) : '';
        $text = preg_replace('/[^\P{C}\n\t]+/u', '', str_replace(["\r\n", "\r"], "\n", $text)) ?? '';
        return trim(\core_text::substr(trim($text), 0, self::MAX[$kind]));
    }
}
