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

use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;

#[\PHPUnit\Framework\Attributes\CoversClass(backend\base::class)]
/**
 * Reading answers from an AI server.
 *
 * @covers     \local_privateai\backend\base
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class backend_test extends \basic_testcase {
    /**
     * Every line is passed on before the server sends the next one.
     */
    public function test_lines_arrive_at_once(): void {
        $sent = 0;
        $parts = ["{\"a\":1}\n", "\n", "{\"b\":2}\r\n", '{"c":3}'];
        $body = new PumpStream(function () use (&$sent, $parts) {
            return $parts[$sent++] ?? false;
        });
        $lines = new \ReflectionMethod(backend\base::class, 'lines');
        $received = [];
        foreach ($lines->invoke(null, new Response(200, [], $body)) as $line) {
            $received[] = [$line, $sent];
        }
        $this->assertSame(['{"a":1}', 1], $received[0]);
        $this->assertSame(['{"b":2}', 3], $received[1]);
        $this->assertSame('{"c":3}', $received[2][0]);
        $this->assertCount(3, $received);
    }

    /**
     * Answers are read in small pieces, because PHP reserves memory for the size it is asked to read.
     */
    public function test_read_body(): void {
        $asked = [];
        $text = str_repeat('0123456789', 20000);
        $sent = 0;
        $body = new PumpStream(function (int $length) use (&$asked, &$sent, $text) {
            $asked[] = $length;
            $piece = substr($text, $sent, $length);
            $sent += strlen($piece);
            return $piece === '' ? false : $piece;
        });
        $this->assertSame($text, backend\base::read_body($body, 50 * 1024 * 1024));
        $this->assertLessThanOrEqual(64 * 1024, max($asked));
        $this->assertSame('01234', backend\base::read_body(Utils::streamFor($text), 5));
        $this->assertSame('', backend\base::read_body(Utils::streamFor(''), 5));
    }
}
