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

use GuzzleHttp\Psr7\Response;
use local_privateai\source\connection_source;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(connection_source::class)]
/**
 * Tests for reading records from another system.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_privateai\source\connection_source
 */
final class connection_source_test extends \advanced_testcase {
    /**
     * A source whose first page names the next one.
     *
     * @param string $next Address of the next page.
     * @return array The double and the source.
     */
    private function source(string $next): array {
        $this->resetAfterTest();
        $mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $answer = static fn(array $data): Response => new Response(200, [], json_encode($data));
        $mock->pages = [
            'http://127.0.0.1:9000/items' => $answer(['records' => [['id' => 1]], 'next' => $next]),
            $next => $answer(['records' => [['id' => 2]]]),
        ];
        return [$mock, new connection_source((object)['id' => 1, 'name' => 'Source', 'driver' => 'rest', 'allowremote' => 0,
            'config' => ['url' => 'http://127.0.0.1:9000/items', 'apikey' => 'secret', 'paging' => 'next'],
            'mapping' => ['records' => 'records']])];
    }

    /**
     * The next page is read when it is on the same server.
     */
    public function test_next_page(): void {
        [, $source] = $this->source('http://127.0.0.1:9000/items?page=2');
        $this->assertSame([1, 2], array_column($source->fetch(), 'id'));
    }

    /**
     * The key never goes to another server, also not to one in the same network or on another port.
     */
    public function test_next_page_elsewhere(): void {
        foreach (['http://127.0.0.2:9000/items', 'http://127.0.0.1:9001/items', 'https://127.0.0.1:9000/items'] as $next) {
            [$mock, $source] = $this->source($next);
            try {
                $source->fetch();
                $this->fail('The page of another server was read: ' . $next);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:sourcenext', $e->errorcode);
            }
            $this->assertCount(1, array_filter($mock->requests, static fn(array $r): bool => $r['path'] === '/webpage'));
        }
    }
}
