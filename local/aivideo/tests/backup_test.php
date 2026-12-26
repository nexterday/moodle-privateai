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

namespace local_aivideo;

use local_aivideo\local\captions;
use local_aivideo\local\chapters;
use local_aivideo\local\class_watcher;
use local_aivideo\local\jobs;
use local_aivideo\local\narrations;
use local_aivideo\local\recordings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\course_copy::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\practices::class)]
/**
 * Transcripts and audio versions survive backup, restore and copies of activities.
 *
 * @covers     \local_aivideo\local\course_copy
 * @covers     \local_aivideo\local\practices
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backup_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        parent::setUpBeforeClass();
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        [$this->course, , $this->teacher] = $this->course();
    }

    /**
     * Speaking exercises travel with the course, the dialogues of learners do not.
     */
    public function test_practices(): void {
        global $DB, $USER;
        $plugin = $this->generator();
        $practice = $plugin->create_practice(['courseid' => $this->course->id, 'userid' => $this->teacher->id, 'visible' => 0]);
        $plugin->create_dialogue(['practiceid' => $practice->id, 'userid' => $this->teacher->id]);
        foreach ([1 => $this->teacher->id, 0 => $USER->id] as $withusers => $author) {
            $courseid = $this->restore($this->backup((bool)$withusers), (bool)$withusers);
            $copies = local\practices::in_course($courseid, true);
            $this->assertCount(1, $copies);
            $copy = reset($copies);
            $this->assertEquals(
                [$author, 'A friendly baker', 'fr', 0],
                [$copy->userid, $copy->role, $copy->language, $copy->visible]
            );
            delete_course($courseid, false);
            $this->assertSame([], local\practices::in_course($courseid, true));
        }
        $this->assertSame(1, $DB->count_records('local_aivideo_dialogues'));
        $this->assertSame(2, $DB->count_records('local_aivideo_turns'));
    }

    /**
     * Back up the course.
     *
     * @param bool $withusers Whether to include user data.
     * @return string Folder with the backup.
     */
    private function backup(bool $withusers): string {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($withusers);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $folder = 'lav' . random_string(10);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($folder));
        return $folder;
    }

    /**
     * Restore a backup.
     *
     * @param string $folder Folder with the backup.
     * @param bool $withusers Whether to include user data.
     * @param int $courseid Existing course to add to, 0 for a new one.
     * @return int Course id.
     */
    private function restore(string $folder, bool $withusers, int $courseid = 0): int {
        global $USER;
        $target = $courseid ? \backup::TARGET_EXISTING_ADDING : \backup::TARGET_NEW_COURSE;
        $courseid = $courseid ?: \restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $rc = new \restore_controller(
            $folder,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            $target
        );
        $rc->get_plan()->get_setting('users')->set_value($withusers);
        if ($target === \backup::TARGET_EXISTING_ADDING) {
            // Without this, Moodle leaves the settings of the course alone.
            $rc->get_plan()->get_setting('overwrite_conf')->set_value(true);
        }
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $courseid;
    }

    /**
     * Copy an activity within the course, as the course page does.
     *
     * @param int $cmid Activity.
     */
    private function copy_activity(int $cmid): void {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $folder = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $rc = new \restore_controller(
            $folder,
            (int)$this->course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * Finished transcript of a file, with captions, a chapter and a question.
     *
     * @param \stored_file $file Recording.
     * @return \stdClass Job.
     */
    private function transcript(\stored_file $file): \stdClass {
        $job = $this->generator()->create_job(['contextid' => $file->get_contextid(), 'status' => jobs::READY,
            'title' => $file->get_filename(), 'language' => 'en', 'userid' => $this->teacher->id,
            'sourcefileid' => $file->get_id(), 'sourcehash' => $file->get_contenthash()]);
        captions::save_segments($job, [['start' => 0.0, 'end' => 4.5, 'text' => 'Water & vapour <rise>.'],
            ['start' => 65.0, 'end' => 69.0, 'text' => 'Clouds are water.']]);
        captions::save_file($job);
        chapters::save($job->id, [0 => ['title' => 'Vapour', 'question' => 'Why does it rise?', 'visible' => true],
            1 => ['title' => 'Clouds', 'question' => 'What are clouds?', 'visible' => false]]);
        return $job;
    }

    /**
     * Finished audio version of a text.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @param string|null $hash State of the text, null for the current one.
     * @return \stdClass Job.
     */
    private function narration(\context $context, int $chapterid, ?string $hash = null): \stdClass {
        $job = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY, 'jobkind' => 'narrate',
            'title' => 'Text', 'chapterid' => $chapterid, 'userid' => $this->teacher->id,
            'sourcehash' => $hash ?? narrations::text($context, $chapterid)->hash]);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'local_aivideo',
            'filearea' => narrations::AREA, 'itemid' => $job->id, 'filepath' => '/',
            'filename' => narrations::FILENAME], "sound of $chapterid");
        return $job;
    }

    /**
     * A recording in the description of a section.
     *
     * @param int $number Section.
     * @return \stored_file
     */
    private function section_recording(int $number): \stored_file {
        global $DB;
        $sectionid = $DB->get_field('course_sections', 'id', ['course' => $this->course->id, 'section' => $number], MUST_EXIST);
        return get_file_storage()->create_file_from_string(['contextid' => \context_course::instance($this->course->id)->id,
            'component' => 'course', 'filearea' => 'section', 'itemid' => $sectionid, 'filepath' => '/',
            'filename' => 'Welcome.mp3'], 'spoken welcome');
    }

    /**
     * Jobs of a course.
     *
     * @param int $courseid Course.
     * @param string $kind Kind.
     * @return \stdClass[]
     */
    private function jobs_of(int $courseid, string $kind): array {
        global $DB;
        $ids = $DB->get_fieldset_select(jobs::TABLE, 'id', 'courseid = ? AND jobkind = ? ORDER BY id', [$courseid, $kind]);
        return array_map(fn($id): \stdClass => jobs::get((int)$id), $ids);
    }

    /**
     * The only activity of a kind in a course.
     *
     * @param int $courseid Course.
     * @param string $modname Kind of activity.
     * @param string|null $name Name, null for any.
     * @return \context_module
     */
    private function activity(int $courseid, string $modname, ?string $name = null): \context_module {
        $cms = array_filter(
            get_fast_modinfo($courseid)->get_instances_of($modname),
            fn(\cm_info $cm): bool => $name === null || $cm->name === $name
        );
        $this->assertCount(1, $cms);
        return \context_module::instance(reset($cms)->id);
    }

    /**
     * Whether a backup has user data.
     *
     * @return array[]
     */
    public static function users_provider(): array {
        return ['with user data' => [true], 'without user data' => [false]];
    }

    /**
     * A transcript arrives with captions, chapters and questions, and belongs to the copy of the recording.
     *
     * @dataProvider users_provider
     * @param bool $withusers Whether the backup has user data.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('users_provider')]
    public function test_transcripts(bool $withusers): void {
        global $DB, $USER;
        [$context, $file] = $this->recording($this->course);
        $old = $this->transcript($file);
        $this->transcript($this->section_recording(1));
        $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::FAILED, 'title' => 'Failed']);
        $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY, 'title' => 'Replaced',
            'sourcehash' => sha1('gone')]);

        $newid = $this->restore($this->backup($withusers), $withusers);

        $restored = $this->jobs_of($newid, 'transcribe');
        $this->assertEqualsCanonicalizing(['Lecture 3.mp4', 'Welcome.mp3'], array_column($restored, 'title'));
        foreach ($restored as $job) {
            $copy = recordings::of_job($job);
            $this->assertSame($job->title, $copy->get_filename());
            $this->assertSame($job->id, recordings::ready_job($copy)->id);
            $this->assertSame('en', $job->language);
            $this->assertSame($withusers ? (int)$this->teacher->id : (int)$USER->id, $job->userid);
            $this->assertSame(captions::segments($old->id), captions::segments($job->id));
            $this->assertSame(chapters::get($old->id), chapters::get($job->id));
            $this->assertSame(
                [$job->contextid],
                array_map('intval', $DB->get_fieldset_select(jobs::SEGMENTS, 'DISTINCT contextid', 'jobid = ?', [$job->id]))
            );
            $vtt = get_file_storage()->get_file($job->contextid, 'local_aivideo', 'captions', $job->id, '/', 'captions.vtt');
            $this->assertStringContainsString('Clouds are water.', $vtt->get_content());
        }
        $this->assertEqualsCanonicalizing(
            [(int)$this->activity($newid, 'resource')->id, (int)\context_course::instance($newid)->id],
            array_column($restored, 'contextid')
        );
        $this->assertCount(4, $this->jobs_of((int)$this->course->id, 'transcribe'));
    }

    /**
     * Adding the same backup to a course does not double the transcript of a file the course has already.
     */
    public function test_section_twice(): void {
        $this->transcript($this->section_recording(1));
        $folder = $this->backup(false);
        $newid = $this->restore($folder, false);
        $this->assertCount(1, $this->jobs_of($newid, 'transcribe'));
        $this->restore($this->backup(false), false, $newid);
        [$job] = $this->jobs_of($newid, 'transcribe');
        $this->assertCount(1, $this->jobs_of($newid, 'transcribe'));
        $this->assertCount(2, captions::segments($job->id));
    }

    /**
     * Audio versions are played in the copy, although links and ids of chapters are new. Outdated ones stay behind.
     */
    public function test_audio_versions(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $water = $this->activity((int)$this->course->id, 'page');
        $link = (new \moodle_url('/mod/page/view.php', ['id' => $water->instanceid]))->out(false);
        $page = $gen->create_module('page', ['course' => $this->course->id, 'name' => 'Rain',
            'content' => '<p><a href="' . $link . '">Water</a> falls.</p>', 'contentformat' => FORMAT_HTML]);
        $this->narration(\context_module::instance($page->cmid), 0);
        $this->narration($water, 0, sha1('an older text'));
        $book = $gen->create_module('book', ['course' => $this->course->id, 'name' => 'Weather']);
        $bookcontext = \context_module::instance($book->cmid);
        foreach (['Clouds', 'Storms'] as $i => $title) {
            $chapter = $gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => $title,
                'content' => "<p>All about $title.</p>", 'pagenum' => $i + 1]);
            $sounds[$title] = 'sound of ' . $chapter->id;
            $this->narration($bookcontext, (int)$chapter->id);
        }

        $newid = $this->restore($this->backup(false), false);
        $student = $gen->create_and_enrol(get_course($newid), 'student');

        $this->assertCount(3, $this->jobs_of($newid, 'narrate'));
        $rain = $this->activity($newid, 'page', 'Rain');
        $this->assertStringNotContainsString($link, narrations::text($rain, 0)->content);
        [$job] = narrations::jobs($rain, 0);
        $this->assertTrue(narrations::can_listen($job, $rain, (int)$student->id));
        $this->assertSame([], narrations::jobs($this->activity($newid, 'page', 'The water cycle'), 0));
        $weather = $this->activity($newid, 'book');
        $instance = get_coursemodule_from_id('book', $weather->instanceid)->instance;
        foreach ($DB->get_records_menu('book_chapters', ['bookid' => $instance], '', 'id, title') as $chapterid => $title) {
            [$job] = narrations::jobs($weather, (int)$chapterid);
            $this->assertTrue(narrations::can_listen($job, $weather, (int)$student->id));
            $sound = local\files::find($weather, 'narrations', [$job->id, 'listen.mp3'], (int)$student->id);
            $this->assertSame($sounds[$title], $sound->get_content());
        }
    }

    /**
     * What people say in online classes needs a backup with user data, and so does the switch that writes it down.
     *
     * @dataProvider users_provider
     * @param bool $withusers Whether the backup has user data.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('users_provider')]
    public function test_online_classes(bool $withusers): void {
        global $DB;
        $activity = $this->getDataGenerator()->create_module('bigbluebuttonbn', ['course' => $this->course->id]);
        $record = $this->generator()->create_class_recording(['bigbluebuttonbnid' => $activity->id, 'name' => 'Clouds']);
        $job = $this->generator()->create_job(['contextid' => \context_module::instance($activity->cmid)->id,
            'status' => jobs::READY, 'bbbrecordingid' => $record->id, 'sourcehash' => sha1('class')]);
        captions::save_segments($job, [['start' => 0.0, 'end' => 4.0, 'text' => 'Welcome.']]);
        class_watcher::set((int)$this->course->id, true);

        $newid = $this->restore($this->backup($withusers), $withusers);

        $this->assertSame($withusers, class_watcher::is_on($newid));
        $restored = $this->jobs_of($newid, 'transcribe');
        $this->assertCount($withusers ? 1 : 0, $restored);
        foreach ($restored as $copy) {
            $this->assertNotSame((int)$record->id, $copy->bbbrecordingid);
            $this->assertEquals(
                $newid,
                $DB->get_field('bigbluebuttonbn_recordings', 'courseid', ['id' => $copy->bbbrecordingid])
            );
            $this->assertSame('Welcome.', captions::segments($copy->id)[0]['text']);
        }
    }

    /**
     * A backup changes the choice of an existing course only for people who may change it.
     */
    public function test_choices_of_an_existing_course(): void {
        global $DB;
        class_watcher::set((int)$this->course->id, true);
        $folders = [$this->backup(true), $this->backup(true)];
        $target = $this->getDataGenerator()->create_course();
        $manager = $this->getDataGenerator()->create_and_enrol($target, 'manager');
        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'manager']);
        $context = \context_course::instance($target->id);
        // Restoring with people needs rights on the site.
        role_assign($roleid, $manager->id, \context_system::instance()->id);
        foreach ([CAP_PROHIBIT => false, CAP_ALLOW => true] as $permission => $expected) {
            assign_capability('local/aivideo:transcribe', $permission, $roleid, $context, true);
            $this->setUser($manager);
            $this->restore(array_shift($folders), true, (int)$target->id);
            $this->assertSame($expected, class_watcher::is_on((int)$target->id));
        }
    }

    /**
     * A copy of an activity in the same course has its own transcript.
     */
    public function test_duplicate(): void {
        [$context, $file] = $this->recording($this->course);
        $old = $this->transcript($file);
        $this->copy_activity((int)$context->instanceid);
        [, $new] = $this->jobs_of((int)$this->course->id, 'transcribe');
        $this->assertNotSame((int)$context->id, $new->contextid);
        $this->assertSame('Lecture 3.mp4', recordings::of_job($new)->get_filename());
        $this->assertSame(captions::segments($old->id), captions::segments($new->id));
    }

    /**
     * Results whose chapter, class or recording was not restored are removed.
     */
    public function test_nothing_to_connect(): void {
        [$context, $file] = $this->recording($this->course);
        $transcript = $this->transcript($file);
        $class = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY, 'bbbrecordingid' => 7]);
        $page = $this->activity((int)$this->course->id, 'page');
        $chapter = $this->narration($page, 5, 'x');
        $silent = $this->generator()->create_job(['contextid' => $page->id, 'status' => jobs::READY, 'jobkind' => 'narrate']);
        $this->assertTrue(local\course_copy::connect($transcript->id, 0, 0));
        foreach ([$class, $chapter, $silent] as $job) {
            $this->assertFalse(local\course_copy::connect($job->id, 0, 0));
            $this->assertNull(jobs::get($job->id));
        }
        // A copy that another plugin keeps, as Rewind does to undo changes, is not the recording.
        get_file_storage()->create_file_from_storedfile(
            ['component' => 'local_other', 'filearea' => 'snapshot', 'itemid' => 1],
            $file
        );
        $file->delete();
        $this->assertFalse(local\course_copy::connect($transcript->id, 0, 0));
        $this->assertSame([], captions::segments($transcript->id));
    }
}
