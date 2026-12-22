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

namespace local_privateai;

use local_privateai\local\http_security;

#[\PHPUnit\Framework\Attributes\CoversClass(local\http_security::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\setup_fix::class)]
/**
 * Allowing one AI server in Moodle's HTTP security settings.
 *
 * @covers     \local_privateai\local\http_security
 * @covers     \local_privateai\external\setup_fix
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class http_security_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string Blocked hosts as on a new site. */
    private const BLOCKED = "127.0.0.0/8\n192.168.0.0/16\n10.0.0.0/8\n172.16.0.0/12\n0.0.0.0\nlocalhost\n"
        . "169.254.169.254\n0000::1/128";

    /**
     * Settings of a new site.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('curlsecurityblockedhosts', self::BLOCKED);
        set_config('curlsecurityallowedport', "443\n80");
    }

    /**
     * Excluding one address keeps the rest of the range blocked.
     */
    public function test_exclude_ip(): void {
        $ranges = http_security::exclude_ip('127.0.0.0/8', '127.0.0.1');
        $this->assertCount(24, $ranges);
        foreach ($ranges as $range) {
            $this->assertFalse(address_in_subnet('127.0.0.1', $range), $range);
        }
        $this->assertTrue(address_in_subnet('127.0.0.2', implode(',', $ranges)));
        $this->assertTrue(address_in_subnet('127.255.255.255', implode(',', $ranges)));
    }

    /**
     * The plan names the exact change and changes nothing.
     */
    public function test_plan(): void {
        global $CFG;
        $plan = http_security::plan('http://127.0.0.1:11434');
        $this->assertSame(['127.0.0.0/8', 'localhost'], $plan[http_security::HOSTS]['removed']);
        $this->assertCount(24, $plan[http_security::HOSTS]['added']);
        $this->assertSame([], $plan[http_security::PORTS]['removed']);
        $this->assertSame(['11434'], $plan[http_security::PORTS]['added']);
        $this->assertSame(self::BLOCKED, $CFG->curlsecurityblockedhosts);
        $this->assertFalse(http_security::can_undo());

        // An empty list of ports allows all of them and has to stay empty.
        set_config('curlsecurityallowedport', '');
        $this->assertArrayNotHasKey(http_security::PORTS, http_security::plan('http://127.0.0.1:11434'));
        $this->expectException(\moodle_exception::class);
        http_security::plan('http://8.8.8.8:11434');
    }

    /**
     * Only the address and its port open, the change is logged and can be undone.
     */
    public function test_allow_and_undo(): void {
        global $CFG, $DB;
        $logged = $DB->count_records('config_log', ['name' => http_security::HOSTS]);
        foreach (['http://127.0.0.1:11434', 'http://localhost:11434', 'http://10.1.2.3:8000/v1'] as $url) {
            $this->assertTrue(http_security::is_blocked($url));
            $this->assertTrue(http_security::allow($url));
            $this->assertFalse(http_security::is_blocked($url), $url);
            $this->assertFalse(http_security::allow($url));
            $others = ['http://127.0.0.2:11434/', 'http://192.168.1.5/', 'http://10.1.2.4:8000/', 'http://127.0.0.1:22/'];
            foreach ($others as $other) {
                $this->assertTrue(http_security::is_blocked($other), $other);
            }
            $this->assertTrue(http_security::can_undo());
            http_security::undo();
            $this->assertSame(self::BLOCKED, $CFG->curlsecurityblockedhosts);
            $this->assertSame("443\n80", $CFG->curlsecurityallowedport);
            $this->assertFalse(http_security::can_undo());
        }
        $this->assertSame($logged + 6, $DB->count_records('config_log', ['name' => http_security::HOSTS]));
    }

    /**
     * Settings that somebody edited since are never overwritten.
     */
    public function test_undo_keeps_later_changes(): void {
        http_security::allow('http://127.0.0.1:11434');
        set_config('curlsecurityallowedport', "443\n80\n11434\n8443");
        $this->assertFalse(http_security::can_undo());
        $this->expectExceptionMessage(get_string('error:cannotundo', 'local_privateai'));
        http_security::undo();
    }

    /**
     * Settings fixed in config.php are reported instead of being changed in vain.
     */
    public function test_fixed_in_config(): void {
        global $CFG;
        $CFG->config_php_settings[http_security::HOSTS] = self::BLOCKED;
        try {
            http_security::allow('http://127.0.0.1:11434');
            $this->fail('The setting is fixed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:fixedinconfig', $e->errorcode);
        } finally {
            unset($CFG->config_php_settings[http_security::HOSTS]);
        }
        $this->assertSame("443\n80", $CFG->curlsecurityallowedport);
    }

    /**
     * The web service previews, applies and undoes, for administrators only.
     */
    public function test_service(): void {
        $fix = fn(string $action, string $value = ''): array => $this->ws(
            'local_privateai_setup_fix',
            ['action' => $action, 'value' => $value]
        );
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue($fix('allowserver', 'http://127.0.0.1:11434')['error']);
        $this->assertTrue(http_security::is_blocked('http://127.0.0.1:11434'));

        $this->setAdminUser();
        $plan = $fix('planserver', 'http://127.0.0.1:11434');
        $this->assertFalse($plan['error'], json_encode($plan));
        $this->assertCount(2, $plan['data']['changes']);
        $this->assertTrue($fix('allowserver', 'http://127.0.0.1:11434')['data']['canundo']);
        $this->assertSame([], $fix('planserver', 'http://127.0.0.1:11434')['data']['changes']);
        $this->assertTrue($fix('undoserver')['data']['ok']);
        $this->assertFalse($fix('undoserver')['data']['ok']);
        $this->assertFalse($fix('allowserver', 'http://8.8.8.8')['data']['ok']);
        $this->assertTrue($fix('format')['error']);
    }

    /**
     * The result of the streaming test is saved and used.
     */
    public function test_streaming_mode(): void {
        $this->setAdminUser();
        $save = fn(string $mode): array => $this->ws('local_privateai_setup_fix', ['action' => 'streaming', 'value' => $mode]);
        $this->assertSame(config::STREAM_LIVE, config::stream_mode());
        $this->assertFalse($save('poll')['error']);
        $this->assertSame(config::STREAM_POLL, config::stream_mode());
        $this->assertTrue($save('off')['error']);
        set_config('streaming', 0, 'local_privateai');
        $this->assertSame(config::STREAM_OFF, config::stream_mode());
    }
}
