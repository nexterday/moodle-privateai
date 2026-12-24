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
        $mock = $this->pai()->setup_mock();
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

        // A concept map comes as a drawing.
        $args = ['tool' => 'map', 'courseid' => $course->id, 'cmid' => $cm->id];
        $this->assertSame('error:noengine', $this->ws('local_privateai_study_tool', $args)['exception']->errorcode);
        $mock->engine = new \local_privateai\local\mock_engine();
        $mock->engine->tasks = ['draw_map'];
        $mock->engine->results = ['draw_map' => ['links' => [['from' => 'Median', 'label' => 'resists', 'to' => 'Outliers']]]];
        $this->pai()->create_engine_connection();
        $response = $this->ws('local_privateai_study_tool', $args);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertStringContainsString('Outliers', $response['data']['html']);
        $this->assertStringContainsString('<svg', $response['data']['html']);
        $this->assertSame([], $response['data']['items']);
    }

    /**
     * Texts with a sign such as "<" arrive as they are. The page escapes them.
     */
    public function test_study_tool_with_signs(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'A sample with n<30 is small.']);
        $this->setUser($student);
        $args = ['courseid' => $course->id, 'cmid' => $cm->id];
        $mock->structured = [['cards' => [['front' => 'Is n<30 small?', 'back' => 'Yes, <b>small']]]];
        $response = $this->ws('local_privateai_study_tool', ['tool' => 'flashcards'] + $args);
        $this->assertFalse($response['error'], json_encode($response));
        $card = $response['data']['items'][0];
        $this->assertSame(['Is n<30 small?', 'Yes, <b>small'], [$card['front'], $card['back']]);
    }

    /**
     * Another plugin asks for study material: the hub cleans it, names the source and counts it for that plugin.
     */
    public function test_study_for_other_plugins(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'sourcetype' => 'page',
            'chunktext' => 'The median is robust against outliers.']);
        $this->setUser($student);
        $mock->answer = 'The **median** stays [1].<script>alert(1)</script>';
        $options = ['component' => 'mod_example'];
        $result = \local_privateai\api::study('explain', $cm->context, $options);
        $this->assertSame('explain', $result['tool']);
        $this->assertStringContainsString('<strong>median</strong>', $result['html']);
        $this->assertStringContainsString('>Test source</a>', $result['html']);
        $this->assertStringNotContainsString('<script', $result['html']);
        $usage = ['component' => 'mod_example', 'userid' => $student->id];
        $this->assertTrue($DB->record_exists('local_privateai_usage', $usage));
        // It counts as a question of the learner.
        set_config('ratelimit', 1, 'local_privateai');
        try {
            \local_privateai\api::study('explain', $cm->context, $options);
            $this->fail('The limit was not applied.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:ratelimit', $e->errorcode);
        }
        // There is nothing to study outside of a course.
        try {
            \local_privateai\api::study('summary', \context_system::instance(), $options);
            $this->fail('No course was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:notavailablehere', $e->errorcode);
        }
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
