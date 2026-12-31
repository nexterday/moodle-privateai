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
use local_privateai\local\connections;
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

    /**
     * Queries for another database: reading is allowed, everything else is not, also when it is well hidden.
     */
    public function test_only_reading_queries(): void {
        $allowed = ['SELECT id, title FROM books', "  select id\nFROM books ; ", 'WITH a AS (SELECT 1) SELECT * FROM a',
            "-- All books\nSELECT id FROM books", 'SELECT id, updated_at, created FROM books'];
        foreach ($allowed as $query) {
            $this->assertTrue(connection_source::is_read_only($query), $query);
        }
        $refused = ['', ' ; ', 'DELETE FROM books', 'SELECT 1; DELETE FROM books', 'SELECT 1 /* a */; /* b */ DROP TABLE books',
            'WITH a AS (DELETE FROM books RETURNING *) SELECT * FROM a', 'SELECT pg_sleep(60)', "SELECT lo_import('/etc/passwd')",
            "SELECT * INTO  OUTFILE '/tmp/a' FROM books", 'EXPLAIN SELECT 1', '(SELECT 1)', '/* only a comment */'];
        foreach ($refused as $query) {
            $this->assertFalse(connection_source::is_read_only($query), $query);
        }
    }

    /**
     * A database is not even asked when the query changes data or the server is outside without permission.
     */
    public function test_database_is_not_asked(): void {
        $this->resetAfterTest();
        $source = fn(string $query, string $host): connection_source => new connection_source((object)['id' => 1,
            'name' => 'Books', 'driver' => 'sql', 'allowremote' => 0, 'mapping' => [],
            'config' => ['query' => $query, 'host' => $host, 'dbtype' => 'pgsql']]);
        $cases = [['DROP TABLE books', '127.0.0.1', 'error:sqlreadonly'], ['SELECT 1', '8.8.8.8', 'error:endpointnotlocal']];
        foreach ($cases as $case) {
            try {
                $source($case[0], $case[1])->fetch();
                $this->fail($case[0]);
            } catch (\moodle_exception $e) {
                $this->assertSame($case[2], $e->errorcode);
            }
        }
    }

    /**
     * A source and its first import.
     *
     * @param array $config More settings of the connection.
     * @return array The double, the connection and a function that counts what the index holds of it.
     */
    private function imported(array $config = []): array {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $id = connections::save((object)['id' => 0, 'name' => 'News', 'kind' => 'source', 'driver' => 'rest', 'enabled' => 1,
            'allowremote' => 0, 'config' => $config + ['url' => 'http://127.0.0.1:9000/items', 'paging' => 'none'],
            'mapping' => ['records' => 'items', 'id' => 'id', 'title' => 'title', 'text' => 'text', 'url' => 'link',
                'coursemode' => 'site']]);
        $type = connections::sourcetype($id);
        $count = fn(): int => $DB->count_records_select('local_privateai_chunks', 'sourcetype = ?', [$type]);
        return [$mock, new connection_source(connections::get($id)), $count];
    }

    /**
     * Answer of the source.
     *
     * @param mixed $data What it sends.
     * @param int $status HTTP status.
     * @return Response
     */
    private static function answer(mixed $data, int $status = 200): Response {
        return new Response($status, [], is_string($data) ? $data : json_encode($data));
    }

    /**
     * Records that disappear are removed. A fault of the other system never empties the index.
     */
    public function test_what_is_removed(): void {
        [$mock, $source, $count] = $this->imported();
        $address = 'http://127.0.0.1:9000/items';
        $item = fn(int $id): array => ['id' => $id, 'title' => "News A & B $id", 'text' => 'The library opens at eight.',
            'link' => 'javascript:alert(1)'];
        $mock->pages[$address] = self::answer(['items' => [$item(1), $item(2), ['id' => 3, 'text' => ' '], ['text' => 'No id'],
            'no record at all']]);
        $stats = $source->sync();
        $this->assertSame([5, 2, 2], [$stats['records'], $stats['documents'], $count()]);
        $documents = $source->map([$item(1)]);
        $this->assertSame('', $documents[0]->url);

        $faults = ['an error page' => self::answer('<h1>Bad gateway</h1>', 502), 'no JSON' => self::answer('<h1>Log in</h1>'),
            'a message' => self::answer(['error' => 'Key has expired']), 'an empty answer' => self::answer('')];
        foreach ($faults as $name => $answer) {
            $mock->pages[$address] = $answer;
            try {
                $source->sync();
                $this->fail($name);
            } catch (\moodle_exception $e) {
                $this->assertSame($name === 'an error page' ? 'error:sourcehttp' : 'error:sourcejson', $e->errorcode, $name);
            }
            $this->assertSame(2, $count(), $name);
        }

        $this->waitForSecond();
        $mock->pages[$address] = self::answer(['items' => [$item(2)]]);
        $this->assertSame(1, $source->sync()['deleted']);
        $this->assertSame(1, $count());
        $this->waitForSecond();
        $mock->pages[$address] = self::answer(['items' => []]);
        $source->sync();
        $this->assertSame(0, $count());
    }

    /**
     * Pages are read until one is not full, never more than allowed.
     */
    public function test_pages(): void {
        [$mock, $source] = $this->imported(['paging' => 'page', 'pageparam' => 'p', 'sizeparam' => 'n', 'pagesize' => 2,
            'firstpage' => 0, 'maxpages' => 3]);
        $page = fn(int $number, array $ids): array => ["http://127.0.0.1:9000/items?p=$number&n=2" => self::answer(['items' =>
            array_map(fn(int $id): array => ['id' => $id], $ids)])];
        $mock->pages = $page(0, [1, 2]) + $page(1, [3]);
        $this->assertSame([1, 2, 3], array_column($source->fetch(), 'id'));
        $mock->pages = $page(0, [1, 2]) + $page(1, [3, 4]) + $page(2, [5, 6]) + $page(3, [7, 8]);
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column($source->fetch(), 'id'));
        $mock->pages = $page(0, [1, 2]) + $page(1, [3, 4]);
        $this->assertSame([1, 2, 3], array_column($source->fetch(3), 'id'));
        // The last page has nothing, or the other system says so with an answer without a list.
        $mock->pages = $page(0, [1, 2]) + ['http://127.0.0.1:9000/items?p=1&n=2' => self::answer(['message' => 'No more'])];
        $this->assertSame([1, 2], array_column($source->fetch(), 'id'));
    }
}
