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

namespace local_privateai;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\diagnostics;
use local_privateai\local\policy;
use local_privateai\local\tracer;

#[\PHPUnit\Framework\Attributes\CoversClass(local\tracer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\trace_view::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\trace_get::class)]
/**
 * Request traces: stages, outcomes and what they never contain.
 *
 * @covers     \local_privateai\local\tracer
 * @covers     \local_privateai\local\trace_view
 * @covers     \local_privateai\external\trace_get
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tracer_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * All traces, oldest first, decoded.
     *
     * @return \stdClass[]
     */
    private function traces(): array {
        global $DB;
        $ids = $DB->get_fieldset_sql('SELECT traceid FROM {local_privateai_traces} ORDER BY id');
        return array_map(fn($id) => tracer::get($id), $ids);
    }

    /**
     * Stage names of a trace.
     *
     * @param \stdClass $trace Trace.
     * @return string[]
     */
    private function stages(\stdClass $trace): array {
        return array_column($trace->spans, 'stage');
    }

    /**
     * A question leaves one trace with every stage, numbers only, and the id on request.
     */
    public function test_question(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.',
            'sourcelabel' => 'Zebrasource']);
        $this->setUser($student);
        $result = api::query('What is the median, xylophone?', ['courseid' => $course->id, 'trace' => true]);
        $this->assertArrayNotHasKey('traceid', api::query('And the mean?', ['courseid' => $course->id]));

        $traces = $this->traces();
        $this->assertCount(2, $traces);
        $trace = $traces[0];
        $this->assertSame($result['traceid'], $trace->traceid);
        $this->assertSame(['breakers', 'access', 'retrieve', 'build', 'scrub', 'infer', 'record'], $this->stages($trace));
        $this->assertSame([tracer::OK], array_values(array_unique(array_column($trace->spans, 'outcome'))));
        $this->assertSame(['found' => 1, 'allowed' => 1, 'used' => 1], $trace->spans[2]['counts']);
        $this->assertSame(['scrubbed' => 0], $trace->spans[4]['counts']);
        $this->assertSame(20, $trace->spans[5]['counts']['completiontokens']);
        $this->assertSame(tracer::OK, $trace->status);
        $this->assertSame('', $trace->errorcode);
        $this->assertSame((int)$student->id, $trace->userid);
        $this->assertSame((int)\context_course::instance($course->id)->id, $trace->contextid);

        // Neither the question, the source nor the answer is anywhere in the record.
        $raw = json_encode($DB->get_records('local_privateai_traces'));
        foreach (['xylophone', 'median', 'Zebrasource', 'Mock'] as $text) {
            $this->assertStringNotContainsString($text, $raw);
        }
    }

    /**
     * Live tools are a stage of their own, followed by a second round with the AI server.
     */
    public function test_tools(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->setUser($student);
        api::query('What is my next deadline?', ['courseid' => $course->id]);
        $trace = $this->traces()[0];
        $stages = ['breakers', 'access', 'retrieve', 'build', 'scrub', 'infer', 'tools', 'infer', 'record'];
        $this->assertSame($stages, $this->stages($trace));
        $this->assertSame(tracer::EMPTY, $trace->spans[2]['outcome']);
        $this->assertSame(['toolcalls' => 1], $trace->spans[6]['counts']);
    }

    /**
     * A feature that calls the API makes one trace, with every rule check listed once.
     */
    public function test_nested_calls_share_a_trace(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher, $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        study_tools::run('flashcards', (int)$student->id, (int)$course->id, 0);
        quiz_tools::generate((int)$teacher->id, (int)$course->id, 0, '', 3, ['multichoice'], 'easy');
        api::search('median', ['userid' => $student->id, 'courseid' => $course->id]);
        api::complete('Hello', ['component' => 'mod_example', 'userid' => 0]);
        $traces = $this->traces();
        $this->assertSame(['flashcards', 'questions', 'search', 'chat'], array_column($traces, 'purpose'));
        $this->assertSame(['breakers', 'access', 'retrieve', 'scrub', 'infer', 'validate'], $this->stages($traces[0]));
        $this->assertSame(['breakers', 'access', 'retrieve', 'scrub', 'infer', 'validate'], $this->stages($traces[1]));
        $this->assertSame(['breakers', 'retrieve'], $this->stages($traces[2]));
        $this->assertSame(['breakers', 'access', 'scrub', 'infer'], $this->stages($traces[3]));
        $this->assertSame('mod_example', $traces[3]->component);
        // Without a context the trace belongs to the site, so privacy requests find it.
        $this->assertSame((int)\context_system::instance()->id, $traces[3]->contextid);
    }

    /**
     * Refusals and failures are told apart, and the tracer is free again afterwards.
     */
    public function test_problems(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $outsider = $this->getDataGenerator()->create_user();
        $scope = ['courseid' => $course->id, 'userid' => $student->id];
        $mock->answer = 'No JSON here';
        $calls = [
            'refused error:resting_pause breakers' => function () use ($scope) {
                policy::set(policy::PAUSE, true);
                try {
                    api::query('Hello', $scope);
                } finally {
                    policy::set(policy::PAUSE, false);
                }
            },
            'refused error:toolong access' => fn() => api::query(str_repeat('a', 5000), $scope),
            'refused error:nocourseaccess retrieve' => fn() => api::query('Hello', ['userid' => $outsider->id] + $scope),
            'failed error:nomaterial retrieve' => fn() => study_tools::run('summary', (int)$student->id, (int)$course->id, 0),
        ];
        foreach ($calls as $expected => $call) {
            try {
                $call();
                $this->fail('No error: ' . $expected);
            } catch (\moodle_exception $e) {
                $trace = tracer::get(tracer::last_id());
                $last = end($trace->spans);
                $this->assertSame($expected, "$trace->status $trace->errorcode {$last['stage']}");
                $this->assertSame($trace->status, $last['outcome']);
                $this->assertNotSame(diagnostics::explain_code('unknowncode'), diagnostics::explain_code($trace->errorcode));
            }
        }

        // An address the server cannot be reached at.
        set_config('endpoint', 'http://8.8.8.8:11434', 'local_privateai');
        backend\factory::reset();
        try {
            api::complete('Hello', ['userid' => $student->id]);
            $this->fail('No error.');
        } catch (\moodle_exception $e) {
            $trace = tracer::get(tracer::last_id());
            $this->assertSame('failed notlocal', "$trace->status $trace->errorcode");
        }
        $this->pai()->setup_mock();
        api::complete('Hello', ['userid' => $student->id]);
        $this->assertSame(tracer::OK, tracer::get(tracer::last_id())->status);
    }

    /**
     * Notes accept known numbers only; stages have to be known.
     */
    public function test_notes(): void {
        $this->resetAfterTest();
        tracer::note(['found' => 1]);
        tracer::run('mod_example', 'chat', 0, null, function (tracer $trace) {
            $trace->span('retrieve', function () {
                tracer::note(['found' => 2, 'content' => 'secret', 'used' => 'secret']);
                tracer::note(['found' => 3]);
            });
        });
        $this->assertSame(['found' => 5, 'used' => 0], tracer::get(tracer::last_id())->spans[0]['counts']);
        $this->expectException(\coding_exception::class);
        tracer::run('mod_example', 'chat', 0, null, fn(tracer $trace) => $trace->span('unknown', fn() => null));
    }

    /**
     * Error codes never carry text from the message.
     */
    public function test_error_codes(): void {
        $this->assertSame('unreachable', diagnostics::code(new \Exception('Connection refused by 10.0.0.1')));
        $this->assertSame('modelmissing', diagnostics::code(new \Exception('model "x" not found')));
        $this->assertSame('internal', diagnostics::code(new \Exception('James Carter failed')));
        $this->assertSame('internal', diagnostics::code(new \moodle_exception('James Carter failed')));
        $this->assertDebuggingCalledCount(0);
        foreach (['blocked', 'internal', 'error:ollama', 'nopermissions', 'anything'] as $code) {
            $this->assertStringNotContainsString('[[', diagnostics::explain_code($code));
        }
    }

    /**
     * The web service needs the Mission Control permission and explains the problem.
     */
    public function test_trace_get(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        try {
            study_tools::run('summary', (int)$student->id, (int)$course->id, 0);
        } catch (\moodle_exception $e) {
            $this->assertSame('error:nomaterial', $e->errorcode);
        }
        $id = tracer::last_id();
        $this->setAdminUser();
        $response = $this->ws('local_privateai_trace_get', ['traceid' => $id]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertSame('failed', $response['data']['status']);
        $this->assertSame(get_string('explain:code_nomaterial', 'local_privateai'), $response['data']['explanation']);
        $this->assertSame(['breakers', 'access', 'retrieve'], array_column($response['data']['spans'], 'stage'));
        foreach ($response['data']['spans'] as $span) {
            $this->assertLessThanOrEqual(100, $span['left'] + $span['width']);
        }
        $this->assertTrue($this->ws('local_privateai_trace_get', ['traceid' => 'missing'])['error']);
        $this->setUser($student);
        $this->assertTrue($this->ws('local_privateai_trace_get', ['traceid' => $id])['error']);
    }
}
