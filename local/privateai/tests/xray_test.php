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

use local_privateai\local\diagnostic_bundle;
use local_privateai\local\policy;
use local_privateai\reportbuilder\local\systemreports\traces;

#[\PHPUnit\Framework\Attributes\CoversClass(local\replay::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\diagnostic_bundle::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\replay::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reportbuilder\local\systemreports\traces::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(reportbuilder\local\entities\trace::class)]
/**
 * Replay sandbox, diagnostic file and the X-ray report.
 *
 * @covers     \local_privateai\local\replay
 * @covers     \local_privateai\local\diagnostic_bundle
 * @covers     \local_privateai\external\replay
 * @covers     \local_privateai\reportbuilder\local\systemreports\traces
 * @covers     \local_privateai\reportbuilder\local\entities\trace
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class xray_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A replay answers as the test user and leaves nothing behind for them.
     */
    public function test_replay(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $course->id, 'cmid' => $cm->id, 'chunktext' => 'The median is robust.']);
        $this->pai()->create_chunk(['courseid' => $course->id, 'chunktext' => 'The median of the hidden grades.',
            'isprivate' => 1]);
        $this->pai()->create_message(['userid' => $student->id, 'courseid' => $course->id, 'content' => 'Private worry']);
        $this->setAdminUser();
        $sink = $this->redirectEvents();
        $response = $this->ws('local_privateai_replay', ['question' => 'What is the median?', 'userid' => $student->id,
            'courseid' => $course->id]);
        $events = $sink->get_events();
        $sink->close();
        $this->assertFalse($response['error'], json_encode($response));
        $data = $response['data'];
        $this->assertTrue($data['ok']);
        $this->assertStringContainsString('median', $data['answerhtml']);
        // The student's view: the private passage is found, but not allowed.
        $this->assertCount(1, $data['sources']);
        $this->assertStringContainsString('2 passages found, 1 allowed', $data['trace']['spans'][2]['details']);
        // The conversation of the student is neither shown to the model nor extended.
        $this->assertStringNotContainsString('Private worry', json_encode($mock->requests));
        $this->assertSame(1, $DB->count_records('local_privateai_messages'));
        $this->assertFalse($DB->record_exists('local_privateai_usage', ['userid' => $student->id]));
        $this->assertFalse($DB->record_exists('local_privateai_traces', ['userid' => $student->id]));
        $this->assertTrue($DB->record_exists('local_privateai_traces', ['userid' => $USER->id, 'purpose' => 'replay']));
        $this->assertCount(1, $events);
        $this->assertInstanceOf(event\trace_replayed::class, $events[0]);
        $this->assertSame((int)$student->id, (int)$events[0]->relateduserid);
        $this->assertStringNotContainsString('median', json_encode($events[0]->get_data()));
    }

    /**
     * A refused replay shows the person's message together with the trace.
     */
    public function test_replay_refused(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        $this->setAdminUser();
        policy::set(policy::LOCKDOWN, true);
        $response = $this->ws('local_privateai_replay', ['question' => 'Hello', 'userid' => $student->id,
            'courseid' => $course->id]);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertFalse($response['data']['ok']);
        $this->assertSame('refused', $response['data']['trace']['status']);
        $this->assertSame('error:resting_lockdown', $response['data']['trace']['errorcode']);
        $this->assertNotSame('', $response['data']['message']);
    }

    /**
     * A replay needs Mission Control and, for other people, the permission to log in as them.
     */
    public function test_replay_permissions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , $teacher, $student] = $this->course_with_page();
        $manager = $this->getDataGenerator()->create_user();
        $role = $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        role_assign($role, $manager->id, \context_system::instance());
        $ask = fn(int $userid): bool => $this->ws(
            'local_privateai_replay',
            ['question' => 'Hello', 'userid' => $userid, 'courseid' => $course->id]
        )['error'];

        $this->setUser($teacher);
        $this->assertTrue($ask((int)$student->id));
        $this->setUser($manager);
        $this->assertFalse($ask((int)$student->id));
        $this->assertTrue($ask((int)get_admin()->id));
        assign_capability('moodle/user:loginas', CAP_PROHIBIT, $role, \context_system::instance(), true);
        $this->assertTrue($ask((int)$student->id));
        $this->assertFalse($ask((int)$manager->id));
    }

    /**
     * The diagnostic file helps to find problems and names nobody and no server.
     */
    public function test_bundle(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, , , $student] = $this->course_with_page();
        set_config('ext_pass', 'topsecret', 'local_privateai');
        set_config('ext_host', 'db.internal.example', 'local_privateai');
        set_config('allowed_worker_nodes', 'cron-berlin', 'local_privateai');
        set_config('default_instructions', 'Ask Lena', 'local_privateai');
        set_config('endpoint', 'http://192.168.7.9:11434', 'local_privateai');
        backend\factory::reset();
        $DB->insert_record('local_privateai_nodes', (object)['hostname' => 'cron-berlin', 'role' => 'worker',
            'lastseen' => time(), 'info' => '']);
        $this->setAdminUser();
        policy::set(policy::PAUSE, true, ['reason' => 'Lena is on leave']);
        try {
            api::query('Where is James?', ['userid' => $student->id, 'courseid' => $course->id]);
            $this->fail('Not refused.');
        } catch (policy_exception $e) {
            $this->assertSame('pause', $e->breaker);
        }

        $path = diagnostic_bundle::create();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        $all = '';
        $data = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $content = $zip->getFromIndex($i);
            $all .= $content;
            $data[$zip->getNameIndex($i)] = json_decode($content, true);
        }
        $zip->close();
        $names = array_keys($data);
        sort($names);
        $this->assertSame(['README.txt', 'errors.json', 'health.json', 'nodes.json', 'settings.json', 'versions.json'], $names);
        foreach (
            ['topsecret', 'db.internal', 'berlin', 'Lena', 'James', 'Carter', '192.168', $course->fullname,
                \local_privateai\node_guard::hostname()] as $private
        ) {
            $this->assertStringNotContainsStringIgnoringCase($private, $all);
        }
        $settings = $data['settings.json']['settings'];
        $this->assertSame('private address, port 11434', $settings['endpoint']);
        $this->assertSame('(set)', $settings['ext_pass']);
        $this->assertSame('mock-chat', $settings['chatmodel']);
        $this->assertSame(1, $data['nodes.json']['allowedworkers']);
        $this->assertCount(1, $data['nodes.json']['seen']);
        $this->assertContains('storage', array_column($data['health.json'], 'check'));
        $this->assertCount(1, $data['errors.json']);
        $this->assertSame('error:resting_pause', $data['errors.json'][0]['errorcode']);
        $this->assertSame('breakers', $data['errors.json'][0]['stage']);
        $this->assertArrayHasKey('local_privateai', $data['versions.json']['plugins']);
    }

    /**
     * The report lists requests for people with the Mission Control permission only.
     */
    public function test_report(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [, , , $student] = $this->course_with_page();
        api::complete('Hello', ['component' => 'mod_example', 'userid' => $student->id]);
        $PAGE->set_url('/local/privateai/xray.php');
        $this->setAdminUser();
        $create = fn() => \core_reportbuilder\system_report_factory::create(
            traces::class,
            \context_system::instance(),
            'local_privateai'
        );
        $html = $create()->output();
        $this->assertStringContainsString('mod_example', $html);
        $this->assertStringContainsString(fullname($student), $html);
        $this->assertStringContainsString('traceid=' . local\tracer::last_id(), $html);
        $this->setUser($student);
        $this->expectException(\core_reportbuilder\exception\report_access_exception::class);
        $create();
    }
}
