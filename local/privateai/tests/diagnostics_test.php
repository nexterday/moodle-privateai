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
     * Excluding one address keeps the rest of the range blocked.
     */
    public function test_exclude_ip(): void {
        $ranges = diagnostics::exclude_ip('127.0.0.0/8', '127.0.0.1');
        $this->assertCount(24, $ranges);
        foreach ($ranges as $range) {
            $this->assertFalse(address_in_subnet('127.0.0.1', $range), $range);
        }
        $this->assertTrue(address_in_subnet('127.0.0.2', implode(',', $ranges)));
        $this->assertTrue(address_in_subnet('127.255.255.255', implode(',', $ranges)));
    }

    /**
     * Allowing the endpoint unblocks only that address and port.
     */
    public function test_allow_endpoint(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('curlsecurityblockedhosts', "127.0.0.0/8\n192.168.0.0/16\nlocalhost");
        set_config('curlsecurityallowedport', "443\n80");
        $this->assertTrue(diagnostics::is_blocked_by_moodle('http://127.0.0.1:11434/api/version'));
        $this->assertTrue(diagnostics::allow_endpoint('http://127.0.0.1:11434'));
        $this->assertFalse(diagnostics::is_blocked_by_moodle('http://127.0.0.1:11434/api/version'));
        $this->assertTrue(diagnostics::is_blocked_by_moodle('http://127.0.0.2:11434/'));
        $this->assertTrue(diagnostics::is_blocked_by_moodle('http://192.168.1.5/'));
        $this->assertStringContainsString('11434', $CFG->curlsecurityallowedport);
        $this->assertFalse(diagnostics::allow_endpoint('http://127.0.0.1:11434'));
    }

    /**
     * Profiles set models and errors are explained in plain words.
     */
    public function test_profiles_and_explain(): void {
        $this->resetAfterTest();
        diagnostics::apply_profile('tiny');
        $this->assertSame('qwen2.5:1.5b', get_config('local_privateai', 'chatmodel'));
        $this->assertSame(
            get_string('explain:notlocal', 'local_privateai'),
            diagnostics::explain(new \moodle_exception('error:endpointnotlocal', 'local_privateai', '', 'example.com'))
        );
        $this->assertSame(
            get_string('explain:unreachable', 'local_privateai'),
            diagnostics::explain(new \moodle_exception('error:ollamaunreachable', 'local_privateai', '', 'Connection refused'))
        );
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
