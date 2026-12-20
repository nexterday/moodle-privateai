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

namespace local_privateai\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');


#[\PHPUnit\Framework\Attributes\CoversClass(study_tool::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(generate_quiz_xml::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(get_job::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(admin_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\quiz_tools::class)]
/**
 * Study tools, question generator, jobs and admin checks through their web services.
 *
 * @covers     \local_privateai\external\study_tool
 * @covers     \local_privateai\external\generate_quiz_xml
 * @covers     \local_privateai\external\get_job
 * @covers     \local_privateai\external\admin_check
 * @covers     \local_privateai\quiz_tools
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tools_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /**
     * Learners get flashcards from a page; the call is logged.
     */
    public function test_study_tool(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'The median is robust against outliers.']);
        $this->setUser($student);
        $response = $this->ws(
            'local_privateai_study_tool',
            ['tool' => 'flashcards', 'courseid' => $course->id, 'cmid' => $cm->id]
        );
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertTrue($DB->record_exists('local_privateai_usage', ['userid' => $student->id]));
    }

    /**
     * Teachers generate Moodle XML that the question import accepts; learners cannot.
     */
    public function test_generate_quiz_xml(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher, $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'The median is robust against outliers.']);
        $this->setUser($teacher);
        $response = $this->ws(
            'local_privateai_generate_quiz_xml',
            ['courseid' => $course->id, 'topic' => 'median', 'count' => 2, 'types' => ['multichoice', 'truefalse']]
        );
        $this->assertFalse($response['error'], json_encode($response));
        $xml = simplexml_load_string($response['data']['xml']);
        $this->assertNotFalse($xml);
        $this->assertGreaterThan(0, $response['data']['count']);
        $this->assertGreaterThan(0, count($xml->xpath('//question[@type!="category"]')));

        $this->setUser($student);
        $response = $this->ws('local_privateai_generate_quiz_xml', ['courseid' => $course->id]);
        $this->assertTrue($response['error']);
    }

    /**
     * Jobs run in the background and only their owner can read them.
     */
    public function test_jobs(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , $teacher, $student] = $this->course_with_page();
        $this->setUser($teacher);
        $jobid = \local_privateai\api::enqueue_job(
            'local_privateai',
            'complete',
            ['prompt' => 'Summarise the median.'],
            \context_course::instance($course->id)
        );
        ob_start();
        $this->runAdhocTasks(\local_privateai\task\batch_worker::class);
        ob_end_clean();
        $response = $this->ws('local_privateai_get_job', ['jobid' => $jobid]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame(\local_privateai\api::JOB_DONE, $response['data']['status']);

        $this->setUser($student);
        $response = $this->ws('local_privateai_get_job', ['jobid' => $jobid]);
        $this->assertTrue($response['error']);
    }

    /**
     * Admin checks talk to the (mock) server.
     */
    public function test_admin_check(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        foreach (['ping', 'models', 'testchat', 'testembed'] as $action) {
            $response = $this->ws('local_privateai_admin_check', ['action' => $action]);
            $this->assertFalse($response['error'], $action . ': ' . json_encode($response));
            $this->assertTrue($response['data']['ok'], $action);
        }
    }
}
