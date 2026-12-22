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
use local_privateai\event\demo_course_changed;
use local_privateai\helper;
use local_privateai\task\reindex_item;

/**
 * A hidden course with sample pages, a book, a quiz, a forum and test questions, to try everything without touching real
 * courses.
 *
 * Its texts are language strings, so the course is created in the language of the administrator.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class demo_course {
    /** @var string[] Chapters of the book. */
    private const CHAPTERS = ['evaporation', 'condensation', 'precipitation', 'collection'];

    /** @var array Statements of the quiz with the right answer. */
    private const STATEMENTS = ['sun' => 1, 'clouds' => 0, 'rivers' => 1];

    /** @var array Test questions with the activity that holds the answer. */
    private const QUESTIONS = ['air' => 'book', 'clouds' => 'book', 'days' => 'about', 'hours' => 'rules', 'mountains' => 'forum'];

    /**
     * The demo course, if there is one.
     *
     * @return \stdClass|null
     */
    public static function get(): ?\stdClass {
        global $DB;
        $id = (int)config::get('democourseid', 0);
        return $id ? ($DB->get_record('course', ['id' => $id]) ?: null) : null;
    }

    /**
     * Whether the current user may create the course.
     *
     * @return bool
     */
    public static function can_create(): bool {
        return has_capability('local/privateai:manage', \context_system::instance())
            && has_capability('moodle/course:create', \core_course_category::get_default()->get_context());
    }

    /**
     * Whether the current user may remove the course.
     *
     * @return bool
     */
    public static function can_remove(): bool {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = self::get();
        return $course && has_capability('local/privateai:manage', \context_system::instance())
            && can_delete_course((int)$course->id);
    }

    /**
     * Create the course. An existing one is used again.
     *
     * @return int Course id.
     */
    public static function create(): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        if ($existing = self::get()) {
            return (int)$existing->id;
        }
        if (!self::can_create()) {
            throw new \moodle_exception('nopermissions', 'error', '', self::text('create'));
        }
        $shortname = 'privateai-demo';
        for ($i = 2; $DB->record_exists('course', ['shortname' => $shortname]); $i++) {
            $shortname = 'privateai-demo-' . $i;
        }
        $course = create_course((object)[
            'category' => \core_course_category::get_default()->id,
            'fullname' => self::text('name'),
            'shortname' => $shortname,
            'summary' => self::text('summary'),
            'summaryformat' => FORMAT_HTML,
            'visible' => 0,
            'format' => 'topics',
            'numsections' => 2,
            'startdate' => usergetmidnight(time()),
        ]);
        set_config('democourseid', $course->id, 'local_privateai');
        try {
            self::fill($course);
        } catch (\Throwable $e) {
            delete_course($course->id, false);
            unset_config('democourseid', 'local_privateai');
            throw $e;
        }
        // The course may be outside the courses chosen for the index, and AI may be off in new courses.
        context_settings::save_overrides(\context_course::instance($course->id), ['enabled' => 1]);
        if (config::is_enabled()) {
            $task = new reindex_item();
            $task->set_custom_data(['courseid' => (int)$course->id, 'cmid' => 0, 'full' => true]);
            $task->set_component('local_privateai');
            \core\task\manager::queue_adhoc_task($task, true);
        }
        self::log('created');
        return (int)$course->id;
    }

    /**
     * Remove the course with everything in it.
     */
    public static function remove(): void {
        $course = self::get();
        if (!$course) {
            unset_config('democourseid', 'local_privateai');
            return;
        }
        if (!self::can_remove()) {
            throw new \moodle_exception('nopermissions', 'error', '', self::text('remove'));
        }
        \core_php_time_limit::raise();
        delete_course($course, false);
        fix_course_sortorder();
        unset_config('democourseid', 'local_privateai');
        self::log('removed');
    }

    /**
     * Add the activities and test questions.
     *
     * @param \stdClass $course Course.
     */
    private static function fill(\stdClass $course): void {
        $cmids = array_filter([
            'about' => self::add($course, 'page', 'about', 0, self::page('about')),
            'rules' => self::add($course, 'page', 'rules', 0, self::page('rules')),
            'book' => self::add($course, 'book', 'book', 1, ['numbering' => 1, 'customtitles' => 0]),
            'forum' => self::add($course, 'forum', 'forum', 1, ['type' => 'general', 'forcesubscribe' => 0, 'assessed' => 0,
                'scale' => 0, 'grade_forum' => 0]),
            'quiz' => self::add($course, 'quiz', 'quiz', 2, self::quiz_settings()),
        ]);
        if (isset($cmids['book'])) {
            self::add_chapters($cmids['book']);
        }
        if (isset($cmids['forum'])) {
            self::add_discussion($cmids['forum']);
        }
        if (isset($cmids['quiz'])) {
            self::add_statements($cmids['quiz']);
        }
        foreach (self::QUESTIONS as $key => $source) {
            if (isset($cmids[$source])) {
                golden_set::save((int)$course->id, self::text('question_' . $key), $cmids[$source]);
            }
        }
    }

    /**
     * Add an activity.
     *
     * @param \stdClass $course Course.
     * @param string $modname Activity type.
     * @param string $key Key of its strings.
     * @param int $section Section number.
     * @param array $settings Settings of the activity type.
     * @return int Course module id, 0 when the site does not allow the activity type.
     */
    private static function add(\stdClass $course, string $modname, string $key, int $section, array $settings): int {
        if (!course_allowed_module($course, $modname)) {
            return 0;
        }
        $module = create_module((object)($settings + [
            'modulename' => $modname,
            'course' => $course->id,
            'section' => $section,
            'visible' => 1,
            'visibleoncoursepage' => 1,
            'cmidnumber' => '',
            'groupmode' => NOGROUPS,
            'groupingid' => 0,
            'name' => self::text($key),
            'introeditor' => ['text' => self::text($key . '_intro'), 'format' => FORMAT_HTML, 'itemid' => 0],
        ]));
        return (int)$module->coursemodule;
    }

    /**
     * Settings of a page.
     *
     * @param string $key Key of its strings.
     * @return array
     */
    private static function page(string $key): array {
        global $CFG;
        require_once($CFG->libdir . '/resourcelib.php');
        return ['content' => self::text($key . '_content'), 'contentformat' => FORMAT_HTML, 'display' => RESOURCELIB_DISPLAY_OPEN,
            'printintro' => 0, 'printlastmodified' => 0];
    }

    /**
     * Settings of the quiz: a practice quiz with every review option on after the attempt.
     *
     * @return array
     */
    private static function quiz_settings(): array {
        $settings = ['timeopen' => 0, 'timeclose' => 0, 'preferredbehaviour' => 'deferredfeedback', 'attempts' => 0,
            'attemptonlast' => 0, 'grademethod' => 1, 'decimalpoints' => 2, 'questiondecimalpoints' => -1,
            'questionsperpage' => 1, 'shuffleanswers' => 1, 'sumgrades' => 0, 'grade' => 10, 'timelimit' => 0,
            'overduehandling' => 'autosubmit', 'graceperiod' => 0, 'quizpassword' => '', 'subnet' => '', 'browsersecurity' => '-',
            'delay1' => 0, 'delay2' => 0, 'showuserpicture' => 0, 'showblocks' => 0, 'navmethod' => 'free'];
        $options = ['attempt', 'correctness', 'maxmarks', 'marks', 'specificfeedback', 'generalfeedback', 'rightanswer',
            'overallfeedback'];
        foreach ($options as $option) {
            foreach (['immediately', 'open', 'closed'] as $time) {
                $settings[$option . $time] = 1;
            }
        }
        return $settings;
    }

    /**
     * Write the chapters of the book.
     *
     * @param int $cmid Course module id.
     */
    private static function add_chapters(int $cmid): void {
        global $DB;
        $bookid = (int)get_coursemodule_from_id('book', $cmid, 0, false, MUST_EXIST)->instance;
        foreach (self::CHAPTERS as $i => $key) {
            $DB->insert_record('book_chapters', (object)['bookid' => $bookid, 'pagenum' => $i + 1, 'subchapter' => 0,
                'title' => self::text('chapter_' . $key), 'content' => self::text('chapter_' . $key . '_content'),
                'contentformat' => FORMAT_HTML, 'hidden' => 0, 'importsrc' => '', 'timecreated' => time(),
                'timemodified' => time()]);
        }
        $DB->set_field('book', 'revision', 1, ['id' => $bookid]);
    }

    /**
     * Start a discussion in the forum.
     *
     * @param int $cmid Course module id.
     */
    private static function add_discussion(int $cmid): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/forum/lib.php');
        $cm = get_coursemodule_from_id('forum', $cmid, 0, false, MUST_EXIST);
        forum_add_discussion((object)['course' => $cm->course, 'forum' => $cm->instance, 'name' => self::text('discussion'),
            'message' => self::text('discussion_content'), 'messageformat' => FORMAT_HTML, 'messagetrust' => 0, 'mailnow' => 0,
            'groupid' => -1, 'timestart' => 0, 'timeend' => 0, 'timelocked' => 0, 'pinned' => 0]);
    }

    /**
     * Fill the quiz. Its questions stay in the quiz itself.
     *
     * @param int $cmid Course module id.
     */
    private static function add_statements(int $cmid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->libdir . '/questionlib.php');
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cmid);
        $category = $DB->insert_record('question_categories', (object)['name' => self::text('quiz'), 'info' => '',
            'infoformat' => FORMAT_HTML, 'contextid' => $context->id, 'sortorder' => 999, 'stamp' => make_unique_id_code(),
            'parent' => question_get_top_category($context->id, true)->id]);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $quiz->cmid = $cmid;
        foreach (self::STATEMENTS as $key => $right) {
            $text = fn(string $value): array => ['text' => $value, 'format' => FORMAT_HTML];
            $question = \question_bank::get_qtype('truefalse')->save_question((object)['qtype' => 'truefalse'], (object)[
                'category' => $category . ',' . $context->id, 'name' => self::text('statement_' . $key),
                'questiontext' => $text(self::text('statement_' . $key)), 'defaultmark' => 1, 'penalty' => 1,
                'generalfeedback' => $text(self::text('statement_' . $key . '_feedback')), 'correctanswer' => $right,
                'feedbacktrue' => $text(''), 'feedbackfalse' => $text(''), 'showstandardinstruction' => 1,
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY]);
            quiz_add_quiz_question($question->id, $quiz);
        }
        \mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
    }

    /**
     * Text of the course.
     *
     * @param string $key Key without its prefix.
     * @return string
     */
    private static function text(string $key): string {
        return get_string('demo:' . $key, 'local_privateai');
    }

    /**
     * Log that the course was created or removed.
     *
     * @param string $action created or removed.
     */
    private static function log(string $action): void {
        demo_course_changed::create(['context' => \context_system::instance(), 'userid' => helper::actor(),
            'other' => ['action' => $action]])->trigger();
    }
}
