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

use local_privateai\local\detector;

#[\PHPUnit\Framework\Attributes\CoversClass(local\detector::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\probe::class)]
/**
 * Hardware and AI servers found by the setup wizard.
 *
 * @covers     \local_privateai\local\detector
 * @covers     \local_privateai\external\probe
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class detector_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Folder with system files.
     *
     * @param array $files Content by path.
     * @return string
     */
    private function system(array $files): string {
        $root = make_request_directory();
        foreach ($files as $path => $content) {
            make_writable_directory($root . dirname($path));
            file_put_contents($root . $path, $content);
        }
        return $root;
    }

    /**
     * Cores and memory come from /proc, within the limits of a container.
     */
    public function test_hardware(): void {
        $files = ['/proc/cpuinfo' => str_repeat("processor\t: 0\nmodel name\t: Test\n\n", 8),
            '/proc/meminfo' => "MemTotal:       32650000 kB\nMemFree:        1000 kB\n"];
        $this->assertSame(['cores' => 8, 'memory' => 31], (new detector($this->system($files)))->hardware());

        $limited = $files + ['/sys/fs/cgroup/cpu.max' => "250000 100000\n", '/sys/fs/cgroup/memory.max' => "8589934592\n"];
        $this->assertSame(['cores' => 3, 'memory' => 8], (new detector($this->system($limited)))->hardware());

        $unlimited = $files + ['/sys/fs/cgroup/cpu.max' => "max 100000\n", '/sys/fs/cgroup/memory.max' => "max\n"];
        $this->assertSame(['cores' => 8, 'memory' => 31], (new detector($this->system($unlimited)))->hardware());

        $this->assertSame(['cores' => 0, 'memory' => 0], (new detector($this->system([])))->hardware());
    }

    /**
     * The profile follows the memory, and a graphics card wins.
     */
    public function test_recommend(): void {
        $expected = [0 => '', 8 => 'tiny', 15 => 'small', 16 => 'small', 31 => 'standard', 64 => 'standard'];
        foreach ($expected as $memory => $profile) {
            $this->assertSame($profile, detector::recommend(['cores' => 4, 'memory' => $memory], [['gpu' => false]]));
        }
        $this->assertSame('gpu', detector::recommend(['cores' => 4, 'memory' => 8], [['gpu' => false], ['gpu' => true]]));
    }

    /**
     * Servers are described when Moodle may reach them; blocked ones get no request.
     */
    public function test_servers(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        $mock->vram = 5000000000;
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', "443\n11434");
        $detector = new detector('', fn(string $host): bool => $host === '127.0.0.1');
        $servers = $detector->servers();
        $this->assertSame(
            ['http://127.0.0.1:11434', 'http://127.0.0.1:8000/v1', 'http://127.0.0.1:8080/v1'],
            array_column($servers, 'url')
        );
        $this->assertSame(['kind' => 'ollama', 'status' => detector::READY, 'version' => 'mock', 'models' => 2, 'gpu' => true], [
            'kind' => $servers[0]['kind'], 'status' => $servers[0]['status'], 'version' => $servers[0]['version'],
            'models' => $servers[0]['models'], 'gpu' => $servers[0]['gpu']]);
        $this->assertSame(detector::BLOCKED, $servers[1]['status']);
        $this->assertCount(3, $mock->requests);

        set_config('curlsecurityallowedport', '');
        $servers = $detector->servers();
        $this->assertSame([detector::READY, 'openai', 2], [$servers[1]['status'], $servers[1]['kind'], $servers[1]['models']]);
        $this->assertSame([], (new detector('', fn(): bool => false))->servers());
    }

    /**
     * Only administrators may look around.
     */
    public function test_probe_service(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue($this->ws('local_privateai_probe', [])['error']);
        $this->setAdminUser();
        $response = $this->ws('local_privateai_probe', []);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertNotSame('', $response['data']['message']);
        $this->assertSame(
            detector::recommend($response['data'], $response['data']['servers']),
            $response['data']['profile']
        );
    }
}
