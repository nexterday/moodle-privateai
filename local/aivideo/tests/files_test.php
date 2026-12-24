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

use local_aivideo\local\files;
use local_aivideo\local\jobs;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\files::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\reportbuilder\local\systemreports\jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\reportbuilder\local\entities\job::class)]
/**
 * Who may see jobs and download results.
 *
 * @covers     \local_aivideo\local\files
 * @covers     \local_aivideo\reportbuilder\local\systemreports\jobs
 * @covers     \local_aivideo\reportbuilder\local\entities\job
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class files_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Results are served in their own context once they are ready.
     */
    public function test_find(): void {
        $this->resetAfterTest();
        [$course, , , $student] = $this->course();
        [$context, $recording] = $this->recording($course);
        $userid = (int)$student->id;
        $ready = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::READY,
            'sourcefileid' => $recording->get_id(), 'sourcehash' => $recording->get_contenthash()]);
        $this->generator()->create_result($ready);
        $file = files::find($context, 'captions', [(string)$ready->id, 'captions.vtt'], $userid);
        $this->assertSame('captions.vtt', $file->get_filename());

        $coursecontext = \context_course::instance($course->id);
        $this->assertNull(files::find($coursecontext, 'captions', [(string)$ready->id, 'captions.vtt'], $userid));
        $this->assertNull(files::find($context, 'captions', [(string)$ready->id, 'other.vtt'], $userid));
        $this->assertNull(files::find($context, 'captions', [(string)$ready->id], $userid));
        $this->assertNull(files::find($context, 'secrets', [(string)$ready->id, 'captions.vtt'], $userid));

        $unfinished = $this->generator()->create_job(['contextid' => $context->id, 'status' => jobs::IMPORTING]);
        $this->generator()->create_result($unfinished);
        $this->assertNull(files::find($context, 'captions', [(string)$unfinished->id, 'captions.vtt'], $userid));

        // When the recording is gone, learners cannot read what was said in it either.
        $recording->delete();
        $this->assertNull(files::find($context, 'captions', [(string)$ready->id, 'captions.vtt'], $userid));
    }

    /**
     * Pictures a teacher added to a video are shown to the owner and managers, and documents to nobody.
     */
    public function test_material(): void {
        $this->resetAfterTest();
        [$course, , $teacher, $student] = $this->course();
        $context = \context_course::instance($course->id);
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');
        $colleague = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $job = $this->generator()->create_storyboard(['courseid' => $course->id, 'userid' => $teacher->id]);
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
        foreach (['cloud.gif' => $gif, 'notes.txt' => 'Notes'] as $name => $data) {
            get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'local_aivideo',
                'filearea' => jobs::MATERIALAREA, 'itemid' => $job->id, 'filepath' => '/', 'filename' => $name], $data);
        }
        $find = static fn(string $name, \stdClass $user): ?\stored_file =>
            files::find($context, jobs::MATERIALAREA, [(string)$job->id, $name], (int)$user->id);
        $this->assertSame('cloud.gif', $find('cloud.gif', $teacher)?->get_filename());
        $this->assertNotNull($find('cloud.gif', $manager));
        $this->assertNull($find('cloud.gif', $colleague));
        $this->assertNull($find('cloud.gif', $student));
        $this->assertNull($find('notes.txt', $teacher));

        $this->assertTrue(jobs::delete($job->id));
        $this->assertTrue(get_file_storage()->is_area_empty($context->id, 'local_aivideo', jobs::MATERIALAREA, $job->id));
    }

    /**
     * The report lists the jobs of its course; learners cannot open it.
     */
    public function test_report(): void {
        $this->resetAfterTest();
        [$course, , $teacher, $student] = $this->course();
        $other = $this->getDataGenerator()->create_course();
        $manager = $this->getDataGenerator()->create_and_enrol($course, 'manager');
        $this->generator()->create_job(['courseid' => $course->id, 'title' => 'Clouds', 'userid' => $teacher->id,
            'status' => jobs::FAILED, 'errormessage' => '<b>No sound</b>']);
        $this->generator()->create_job(['courseid' => $course->id, 'title' => 'Chapter 1', 'jobkind' => 'narrate',
            'userid' => $manager->id, 'status' => jobs::POLLING, 'progress' => 40]);
        $this->generator()->create_job(['courseid' => $other->id, 'title' => 'Elsewhere']);

        $this->setUser($teacher);
        $html = $this->report($course);
        $this->assertStringContainsString('Clouds', $html);
        $this->assertStringContainsString('&lt;b&gt;No sound', $html);
        $this->assertStringNotContainsString('Elsewhere', $html);
        $this->assertStringContainsString('Chapter 1', $html);
        $this->assertStringContainsString('Working on it (40%)', $html);

        $this->setUser($student);
        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $this->report($course);
    }

    /**
     * Render the report of a course.
     *
     * @param \stdClass $course Course.
     * @return string HTML.
     */
    private function report(\stdClass $course): string {
        global $PAGE;
        $PAGE->set_url('/local/aivideo/index.php', ['courseid' => $course->id]);
        return \core_reportbuilder\system_report_factory::create(
            reportbuilder\local\systemreports\jobs::class,
            \context_course::instance($course->id),
            'local_aivideo'
        )->output();
    }
}
