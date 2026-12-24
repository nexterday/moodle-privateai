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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\work;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\work::class)]
/**
 * Submissions are read as plain text.
 *
 * @covers     \assignfeedback_privateai\local\work
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class work_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Add a file to a submission.
     *
     * @param \assign $assign Assignment.
     * @param \stdClass $submission Submission.
     * @param string $name File name.
     * @param string $content Content.
     */
    private function add_file(\assign $assign, \stdClass $submission, string $name, string $content): void {
        get_file_storage()->create_file_from_string(['contextid' => $assign->get_context()->id,
            'component' => 'assignsubmission_file', 'filearea' => ASSIGNSUBMISSION_FILE_FILEAREA, 'itemid' => $submission->id,
            'filepath' => '/', 'filename' => $name, 'userid' => $submission->userid], $content);
    }

    /**
     * Texts and files are joined, names of files stay out.
     */
    public function test_text_and_files(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        $this->add_file($assign, $submission, 'quentin_zauber.txt', 'Valleys get wider.');
        $work = work::read($assign, $submission, (int)$learner->id);
        $this->assertStringContainsString('As Miller shows, rivers move sand', $work->text);
        $this->assertStringContainsString('Valleys get wider.', $work->text);
        $this->assertStringContainsString('[Part 2]', $work->text);
        $this->assertStringNotContainsString('quentin', $work->text);
        $this->assertFalse($work->incomplete);
    }

    /**
     * Files nobody can read make the draft incomplete.
     */
    public function test_unreadable_file(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        $this->add_file($assign, $submission, 'model.bin', "\0\1\2");
        $this->assertTrue(work::read($assign, $submission, (int)$learner->id)->incomplete);
    }

    /**
     * Long work is cut off, and the draft says so.
     */
    public function test_long_work(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner, str_repeat('Rivers move sand. ', 2000));
        $work = work::read($assign, $submission, (int)$learner->id);
        $this->assertSame(work::MAX_CHARS, \core_text::strlen($work->text));
        $this->assertTrue($work->incomplete);
    }

    /**
     * A submission without text cannot be read.
     */
    public function test_empty(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner, '');
        $this->expectExceptionMessage(get_string('error:empty', 'assignfeedback_privateai'));
        work::read($assign, $submission, (int)$learner->id);
    }
}
