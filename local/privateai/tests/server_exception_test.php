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

use local_privateai\backend\base;
use local_privateai\local\diagnostics;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\server_exception::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\backend\base::class)]
/**
 * Learners never read where a server is or what it said, and administrators still do.
 *
 * @covers     \local_privateai\server_exception
 * @covers     \local_privateai\backend\base
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class server_exception_test extends \advanced_testcase {
    /** @var string Parts of addresses and answers that must stay inside. */
    private const INNER = '~10\.1\.2\.3|11999|curl|https?:|secret-model|/api/|HTTP \d|127\.0~i';

    /**
     * Errors of servers with their inner details.
     *
     * @return array[]
     */
    public static function errors(): array {
        return [
            'blocked' => ['blocked', '10.1.2.3'],
            'off' => ['ollamaunreachable', 'cURL error 7: Failed to connect to 10.1.2.3 port 11999: Connection refused'],
            'answer' => ['ollama', 'model "secret-model" not found, try pulling it first'],
            'strange answer' => ['ollamaresponse', '/api/chat'],
            'outside' => ['endpointnotlocal', '10.1.2.3'],
            'unknown name' => ['endpointunresolved', '10.1.2.3'],
            'library' => ['libraryunreachable', 'cURL error 28 for http://10.1.2.3/'],
            'clip' => ['cliprefused', 'HTTP 400: secret-model'],
            'video' => ['videorefused', 'HTTP 503'],
            'engine' => ['enginerefused', 'HTTP 422: secret-model'],
            'engine that is off' => ['engineunreachable', ''],
        ];
    }

    /**
     * The message is neutral on every way Moodle takes to show it, and the detail is there for administrators.
     *
     * @dataProvider errors
     * @param string $code Code.
     * @param string $cause What the server said.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('errors')]
    public function test_message(string $code, string $cause): void {
        $e = new server_exception($code, $cause);
        // The error page and web services build the message again from the code.
        $info = get_exception_info($e);
        foreach ([$e->getMessage(), server_exception::message_for_user($e), $info->message, $info->debuginfo] as $text) {
            $this->assertDoesNotMatchRegularExpression(self::INNER, $text);
        }
        if (str_starts_with($code, 'engine')) {
            // Learners know nothing of engines and connections.
            $this->assertDoesNotMatchRegularExpression('/engine|connection/i', $e->getMessage());
        }
        $this->assertStringNotContainsString('[[', $e->getMessage() . $e->detail);
        $this->assertStringContainsString(s($cause), server_exception::detail_of($e));
    }

    /**
     * A server that is off, and an address Moodle blocks.
     */
    public function test_real_requests(): void {
        $this->resetAfterTest();
        $found = [];
        $codes = [];
        foreach (['127.0.0.0/8', ''] as $blocked) {
            set_config('curlsecurityblockedhosts', $blocked);
            set_config('curlsecurityallowedport', '');
            try {
                base::guarded_send('GET', 'http://127.0.0.1:11999/api/tags', [], null, 2, false);
            } catch (\moodle_exception $e) {
                $found[] = $e->errorcode;
                $this->assertDoesNotMatchRegularExpression(self::INNER, $e->getMessage());
                $this->assertStringContainsString('127.0.0.1', server_exception::detail_of($e));
                $codes[] = diagnostics::code($e);
            }
        }
        $this->assertSame(['error:blocked', 'error:ollamaunreachable'], $found);
        // The health checks and X-ray still know the cause.
        $this->assertSame(['blocked', 'unreachable'], $codes);
    }

    /**
     * Errors that were not written for people stay general.
     */
    public function test_other_errors(): void {
        $general = get_string('error:generic', 'local_privateai');
        $this->assertSame($general, server_exception::message_for_user(new \coding_exception('Class x in /var/www')));
        $this->assertSame($general, server_exception::message_for_user(new \dml_exception('dmlreadexception', 'SELECT 1')));
        $this->assertSame($general, server_exception::message_for_user(new \RuntimeException('10.1.2.3')));
        $this->assertSame('x', server_exception::detail_of(new \RuntimeException('x')));
    }
}
