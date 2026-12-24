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

use local_privateai\event\course_built;
use local_privateai\helper;

/**
 * Adds a course plan to its course: hidden sections with the outlines of their activities.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class course_builder {
    /** @var string H5P content type of the flashcards. */
    private const FLASHCARDS = 'H5P.Dialogcards';

    /**
     * Activity types a user can add to a course.
     *
     * @param \stdClass $course Course.
     * @param int $userid User.
     * @return string[] At least one.
     * @throws \moodle_exception When there is none.
     */
    public static function types(\stdClass $course, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $user = \core_user::get_user($userid, '*', MUST_EXIST);
        $types = array_filter(course_plan::TYPES, static fn(string $type): bool => course_allowed_module($course, $type, $user)
            && ($type !== 'h5pactivity' || self::flashcard_library()));
        return array_values($types) ?: throw new \moodle_exception('builder:notypes', 'local_privateai');
    }

    /**
     * Whether a course can take sections.
     *
     * @param \stdClass $course Course.
     * @return bool
     */
    public static function has_sections(\stdClass $course): bool {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        return course_get_format($course)->uses_sections();
    }

    /**
     * Add a plan to its course and delete the plan. Either everything is added or nothing.
     *
     * @param int $planid Plan of the current user.
     * @return array Number of sections and activities.
     */
    public static function build(int $planid): array {
        return course_plan::locked($planid, static function () use ($planid): array {
            $plan = course_plan::require_own($planid);
            $course = get_course($plan->courseid);
            if ($plan->status !== course_plan::REVIEW || !self::has_sections($course)) {
                throw new \moodle_exception('builder:changed', 'local_privateai');
            }
            \core_php_time_limit::raise(600);
            raise_memory_limit(MEMORY_EXTRA);
            $counts = self::add_all($course, $plan);
            course_built::create(['context' => \context_course::instance($course->id), 'userid' => helper::actor(),
                'other' => $counts])->trigger();
            return $counts;
        });
    }

    /**
     * Add all sections in one transaction.
     *
     * @param \stdClass $course Course.
     * @param \stdClass $plan Plan.
     * @return array Number of sections and activities.
     */
    private static function add_all(\stdClass $course, \stdClass $plan): array {
        global $DB;
        $types = self::types($course, $plan->userid);
        $counts = ['sections' => 0, 'activities' => 0];
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($plan->data['sections'] as $data) {
                self::add_section($course, $data, $types);
                $counts['sections']++;
                $counts['activities'] += count($data['cards']);
            }
            course_plan::delete_where(['id' => $plan->id]);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            try {
                $transaction->is_disposed() ? throw $e : $transaction->rollback($e);
            } finally {
                rebuild_course_cache($course->id, true);
            }
        }
        return $counts;
    }

    /**
     * Add a section with its activities, hidden from learners.
     *
     * @param \stdClass $course Course.
     * @param array $data Section of a plan.
     * @param string[] $types Activity types that can be added.
     */
    private static function add_section(\stdClass $course, array $data, array $types): void {
        $section = course_create_section($course, 0);
        course_update_section($course, $section, ['name' => clean_param($data['title'], PARAM_TEXT),
            'summary' => self::html($data['summary']), 'summaryformat' => FORMAT_HTML]);
        foreach ($data['cards'] as $card) {
            self::add_activity($course, (int)$section->section, $card, in_array($card['type'], $types, true)
                ? $card['type'] : $types[0]);
        }
        // Hiding the section now hides its activities in a way that shows them again together with the section.
        course_update_section($course, $section, ['visible' => 0]);
    }

    /**
     * Add an activity.
     *
     * @param \stdClass $course Course.
     * @param int $section Section number.
     * @param array $card Activity of a plan.
     * @param string $type Activity type.
     */
    private static function add_activity(\stdClass $course, int $section, array $card, string $type): void {
        $name = clean_param($card['title'], PARAM_TEXT) ?: get_string('pluginname', $type);
        $about = self::html($card['description']);
        $points = self::points($card['points']);
        // Pages and lessons show the points inside, and flashcards consist of them.
        $intro = in_array($type, ['page', 'lesson', 'h5pactivity'], true) ? $about : $about . $points;
        $settings = match ($type) {
            'page' => activity_settings::page($about . $points),
            'h5pactivity' => activity_settings::h5pactivity(self::flashcards($name, $card)),
            default => activity_settings::$type(),
        };
        $module = create_module((object)($settings + activity_settings::common($course, $type, $section, $name, $intro)));
        if ($type === 'lesson') {
            self::add_lesson_pages((int)$module->coursemodule, $card);
        }
    }

    /**
     * Give a lesson a content page for each point.
     *
     * @param int $cmid Course module id.
     * @param array $card Activity of a plan.
     */
    private static function add_lesson_pages(int $cmid, array $card): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/lesson/locallib.php');
        require_once($CFG->dirroot . '/mod/lesson/pagetypes/branchtable.php');
        $cm = get_coursemodule_from_id('lesson', $cmid, 0, false, MUST_EXIST);
        $lesson = new \lesson($DB->get_record('lesson', ['id' => $cm->instance], '*', MUST_EXIST));
        $steps = $card['points'] ?: [$card['title']];
        $previous = 0;
        foreach ($steps as $i => $step) {
            $islast = $i === count($steps) - 1;
            $page = \lesson_page::create((object)[
                'pageid' => $previous,
                'qtype' => LESSON_PAGE_BRANCHTABLE,
                'title' => shorten_text(clean_param($step, PARAM_TEXT), 120),
                'contents_editor' => ['text' => self::html($i ? $step : $card['description'] . "\n\n" . $step),
                    'format' => FORMAT_HTML, 'itemid' => 0],
                'layout' => 1,
                'display' => 1,
                'answer_editor' => [get_string($islast ? 'endoflesson' : 'nextpage', 'lesson')],
                'jumpto' => [$islast ? LESSON_EOL : LESSON_NEXTPAGE],
            ], $lesson, \context_module::instance($cmid), 0);
            $previous = (int)$page->id;
        }
    }

    /**
     * The newest flashcard content type on this site.
     *
     * @return \stdClass|null Record of the library, null when an administrator has not installed it.
     */
    private static function flashcard_library(): ?\stdClass {
        return (new \core_h5p\factory())->get_framework()->get_latest_library_version(self::FLASHCARDS);
    }

    /**
     * Pack flashcards for H5P.
     *
     * @param string $name Name of the activity.
     * @param array $card Activity of a plan. Its points are the flashcards, written as "term: meaning".
     * @return int Draft area with the package.
     */
    private static function flashcards(string $name, array $card): int {
        global $CFG, $USER;
        require_once($CFG->libdir . '/filelib.php');
        $library = self::flashcard_library();
        $dialogs = array_map(static function (string $point): array {
            [$front, $back] = array_pad(preg_split('/\s*[:：]\s*/u', $point, 2) ?: [], 2, '');
            return ['text' => self::html($front), 'answer' => self::html($back), 'tips' => new \stdClass()];
        }, $card['points'] ?: [$card['title'] . ': ' . $card['description']]);
        $about = ['title' => $name, 'language' => 'und', 'mainLibrary' => self::FLASHCARDS, 'embedTypes' => ['div'],
            'license' => 'U', 'preloadedDependencies' => [['machineName' => self::FLASHCARDS,
            'majorVersion' => (int)$library->majorversion, 'minorVersion' => (int)$library->minorversion]]];
        $content = ['title' => self::html($name), 'mode' => 'normal', 'description' => '', 'dialogs' => $dialogs,
            'behaviour' => ['enableRetry' => true, 'disableBackwardsNavigation' => false, 'scaleTextNotCard' => false,
            'randomCards' => false]];
        $draftid = file_get_unused_draft_itemid();
        get_file_packer('application/zip')->archive_to_storage(
            ['h5p.json' => [json_encode($about)], 'content/content.json' => [json_encode($content)]],
            \context_user::instance($USER->id)->id,
            'user',
            'draft',
            $draftid,
            '/',
            'flashcards.h5p',
            $USER->id
        );
        return $draftid;
    }

    /**
     * Plain text as HTML.
     *
     * @param string $text Text.
     * @return string
     */
    private static function html(string $text): string {
        return trim($text) === '' ? '' : text_to_html(s(trim($text)), false);
    }

    /**
     * Points as a list.
     *
     * @param string[] $points Points.
     * @return string
     */
    private static function points(array $points): string {
        return $points ? \html_writer::alist(array_map(s(...), $points)) : '';
    }
}
