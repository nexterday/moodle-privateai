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

#[\PHPUnit\Framework\Attributes\CoversClass(diagnostics::class)]
/**
 * Diagnostics and the safe HTTP security exception.
 *
 * @covers     \local_privateai\local\diagnostics
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class diagnostics_test extends \advanced_testcase {
    /**
     * Profiles set models and errors are explained in plain words.
     */
    public function test_profiles_and_explain(): void {
        $this->resetAfterTest();
        diagnostics::apply_profile('tiny');
        $this->assertSame('qwen2.5:1.5b', get_config('local_privateai', 'chatmodel'));
        $this->assertSame(
            get_string('explain:notlocal', 'local_privateai'),
            diagnostics::explain(new server_exception('endpointnotlocal', 'example.com'))
        );
        $this->assertSame(
            get_string('explain:unreachable', 'local_privateai'),
            diagnostics::explain(new server_exception('ollamaunreachable', 'Connection refused'))
        );
    }

    /**
     * Risky choices are named, and careful ones are not.
     */
    public function test_warnings(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $names = ['cron', 'unencrypted', 'filteroff', 'keepforever', 'slow'];
        $warnings = static fn(): array => array_values(array_intersect($names, array_column(diagnostics::checks(), 'id')));
        set_config('lastcronstart', time(), 'tool_task');
        $this->assertSame([], $warnings());

        set_config('lastcronstart', time() - DAYSECS, 'tool_task');
        set_config('scrubber', 0, 'local_privateai');
        set_config('historyretention', 0, 'local_privateai');
        foreach (['http://8.8.8.8/v1', 'https://8.8.8.8/v1', 'http://10.0.0.5/v1'] as $i => $url) {
            local\connections::save((object)['name' => "Server $i", 'kind' => 'backend', 'driver' => 'openai', 'enabled' => 1,
                'allowremote' => 1, 'config' => ['endpoint' => $url, 'chatmodel' => 'big'], 'mapping' => []]);
        }
        for ($i = 0; $i < 20; $i++) {
            local\clients::log('local_privateai', 'chat', 2, 0, 'ollama', 'big', [], microtime(true) - 60, true);
        }
        $this->assertSame($names, $warnings());
        $message = array_column(diagnostics::checks(), 'message', 'id')['unencrypted'];
        $this->assertStringContainsString('Server 0', $message);
        $this->assertStringNotContainsString('Server 1', $message);
        $this->assertStringNotContainsString('Server 2', $message);
    }

    /**
     * Endpoints outside the local network are refused unless allowed.
     */
    public function test_local_endpoint_guard(): void {
        $this->assertSame('127.0.0.1', backend\base::validate_local_endpoint('http://127.0.0.1:11434'));
        $this->assertSame('10.1.2.3', backend\base::validate_local_endpoint('http://10.1.2.3:8000/v1'));
        $this->expectException(\moodle_exception::class);
        backend\base::validate_local_endpoint('http://8.8.8.8:11434');
    }
}
