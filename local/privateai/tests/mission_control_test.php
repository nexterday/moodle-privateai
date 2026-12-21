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

use local_privateai\local\diagnostics;
use local_privateai\local\mission_control;
use local_privateai\local\policy;

#[\PHPUnit\Framework\Attributes\CoversClass(mission_control::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(node_guard::class)]
/**
 * Mission Control: topology from live data, heartbeats and the next recommended action.
 *
 * @covers     \local_privateai\local\mission_control
 * @covers     \local_privateai\node_guard
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mission_control_test extends \advanced_testcase {
    /**
     * Log a request to an AI server.
     *
     * @param string $backend Backend id.
     * @param int $ms Duration.
     * @param bool $success Success.
     * @param int $time Time.
     */
    private function usage(string $backend, int $ms, bool $success, int $time): void {
        global $DB;
        $DB->insert_record('local_privateai_usage', (object)['component' => 'local_privateai', 'purpose' => 'chat',
            'userid' => 2, 'contextid' => 1, 'backend' => $backend, 'model' => 'mock-chat', 'durationms' => $ms,
            'success' => (int)$success, 'timecreated' => $time]);
    }

    /**
     * Percentiles use the nearest rank; the worst state wins.
     */
    public function test_percentile_and_worst(): void {
        $this->assertSame(0, mission_control::percentile([], 95));
        $this->assertSame(500, mission_control::percentile([100, 200, 300, 400, 500, 600, 700, 800, 900, 1000], 50));
        $this->assertSame(1000, mission_control::percentile([1000, 100, 200, 300, 400, 500, 600, 700, 800, 900], 95));
        $this->assertSame(7, mission_control::percentile([7], 50));
        $this->assertSame(mission_control::IDLE, mission_control::worst([]));
        $this->assertSame(mission_control::WARN, mission_control::worst([mission_control::OK, mission_control::WARN]));
        $this->assertSame(mission_control::ERROR, mission_control::worst([mission_control::ERROR, mission_control::IDLE]));
    }

    /**
     * The topology reads people, queue, servers and heartbeats from the database only.
     */
    public function test_topology(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        foreach ([100, 200, 300, 400, 500, 600, 700, 800, 900] as $ms) {
            $this->usage('ollama', $ms, true, $now - 60);
        }
        $this->usage('ollama', 50, false, $now - 60);
        // Outside the window.
        $this->usage('ollama', 99999, false, $now - 2 * HOURSECS);
        foreach ([[3, 'a'], [3, 'b'], [4, 'c']] as [$userid, $id]) {
            $DB->insert_record('local_privateai_traces', (object)['traceid' => str_repeat($id, 32),
                'component' => 'local_privateai', 'purpose' => 'chat', 'userid' => $userid, 'contextid' => 1,
                'status' => 'ok', 'totalms' => 10, 'spans' => '[]', 'timecreated' => $now - 30]);
        }
        $task = new task\index_all();
        $task->set_component('local_privateai');
        $task->set_next_run_time($now - 20 * MINSECS);
        \core\task\manager::queue_adhoc_task($task);
        node_guard::heartbeat($now - 10);
        $DB->insert_record(node_guard::TABLE, (object)['hostname' => 'old-node', 'role' => 'worker',
            'lastseen' => $now - 2 * HOURSECS]);

        $topology = mission_control::topology($now);
        $stages = array_column($topology['stages'], null, 'key');
        $this->assertSame(['users', 'scrubber', 'queue', 'servers'], array_keys($stages));
        $this->assertSame(mission_control::OK, $stages['users']['status']);
        $this->assertStringContainsString(get_string('mc:people', 'local_privateai', 2), $stages['users']['summary']);
        $this->assertSame(mission_control::IDLE, $stages['scrubber']['status']);
        $this->assertSame(mission_control::WARN, $stages['queue']['status']);
        $this->assertSame(mission_control::WARN, $stages['servers']['status']);
        $this->assertTrue($stages['servers']['last']);
        $this->assertFalse($stages['users']['last']);

        $this->assertCount(1, $topology['servers']);
        $server = $topology['servers'][0];
        $this->assertSame(10, $server['calls']);
        $this->assertSame(500, $server['p50']);
        $this->assertSame(900, $server['p95']);
        $this->assertSame(10, $server['errorrate']);

        $nodes = array_column($topology['nodes'], 'status', 'hostname');
        $this->assertSame(mission_control::OK, $nodes[node_guard::hostname()]);
        $this->assertSame(mission_control::WARN, $nodes['old-node']);
    }

    /**
     * A failing server turns the strip red; nothing at all leaves it quiet.
     */
    public function test_topology_states(): void {
        $this->resetAfterTest();
        $now = time();
        $stages = array_column(mission_control::topology($now)['stages'], 'status', 'key');
        $this->assertSame(['users' => 'idle', 'scrubber' => 'idle', 'queue' => 'idle', 'servers' => 'idle'], $stages);
        foreach (range(1, 4) as $i) {
            $this->usage('ollama', 100, $i === 1, $now - 60);
        }
        $stages = array_column(mission_control::topology($now)['stages'], 'status', 'key');
        $this->assertSame(mission_control::ERROR, $stages['servers']);
    }

    /**
     * Heartbeats are written at most once a minute and forgotten after 30 days.
     */
    public function test_heartbeat(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        node_guard::heartbeat($now - 100);
        node_guard::heartbeat($now - 90);
        $this->assertEquals($now - 100, $DB->get_field(node_guard::TABLE, 'lastseen', ['hostname' => node_guard::hostname()]));
        node_guard::heartbeat($now);
        $this->assertEquals($now, $DB->get_field(node_guard::TABLE, 'lastseen', ['hostname' => node_guard::hostname()]));
        $this->assertSame(1, $DB->count_records(node_guard::TABLE));
        $node = node_guard::nodes($now)[0];
        $this->assertSame('worker', $node['role']);
        $this->assertTrue($node['alive']);
        $this->assertSame([], node_guard::nodes($now + 31 * DAYSECS));
    }

    /**
     * The next action: setup first, then a pause, then a failed check, then the first gap.
     */
    public function test_next_action(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $failed = [['name' => 'Chat model', 'status' => diagnostics::ERROR, 'message' => 'Not installed.']];
        $gap = ['title' => 'Two courses', 'actionlabel' => 'Index them now', 'severity' => 'warn'];

        $this->assertStringEndsWith('/local/privateai/setup.php', mission_control::next_action([], [])['url']);
        set_config('setupcomplete', 1, 'local_privateai');
        policy::set(policy::PAUSE, true);
        $this->assertSame('#lpai-mc-breakers', mission_control::next_action($failed, [$gap])['url']);
        policy::set(policy::PAUSE, false);
        $next = mission_control::next_action($failed, [$gap]);
        $this->assertSame(mission_control::ERROR, $next['status']);
        $this->assertStringContainsString('Not installed.', $next['text']);
        $next = mission_control::next_action([], [$gap]);
        $this->assertSame('Two courses', $next['text']);
        $this->assertSame('Index them now', $next['label']);
        $next = mission_control::next_action([], []);
        $this->assertSame('', $next['url']);
        $this->assertSame(get_string('mc:next_none', 'local_privateai'), $next['text']);
    }

    /**
     * The usage figures count the last seven days.
     */
    public function test_usage(): void {
        $this->resetAfterTest();
        $this->usage('ollama', 400, true, time() - DAYSECS);
        $this->usage('ollama', 600, true, time() - DAYSECS);
        $this->usage('ollama', 9000, true, time() - 9 * DAYSECS);
        $usage = mission_control::usage();
        $this->assertFalse($usage['hasbreakdown']);
        $this->assertSame(500, $usage['stats'][3]['value']);
        $this->assertSame(1, $usage['stats'][2]['value']);
    }
}
