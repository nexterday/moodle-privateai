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

namespace local_privateai\source;

use local_privateai\backend\base;
use local_privateai\indexer;
use local_privateai\local\connections;
use local_privateai\local\mapper;
use local_privateai\local\transport;
use Psr\Http\Message\ResponseInterface;

/**
 * External knowledge source: a REST/JSON API or a SQL database, mapped to documents.
 *
 * Unless the administrator allowed a remote host for the connection, the source must be on localhost or a private
 * network, like the AI backends.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection_source {
    /** @var int Hard limit of records read per sync. */
    public const MAX_RECORDS = 50000;

    /**
     * Constructor.
     *
     * @param \stdClass $connection Decoded connection record.
     */
    public function __construct(
        /** @var \stdClass Connection. */
        private readonly \stdClass $connection,
    ) {
    }

    /**
     * Read raw records.
     *
     * @param int $limit Maximum records.
     * @return array List of records (arrays).
     */
    public function fetch(int $limit = self::MAX_RECORDS): array {
        return match ($this->connection->driver) {
            'sql' => $this->fetch_sql($limit),
            'rest' => $this->fetch_rest($limit),
            default => [],
        };
    }

    /**
     * Map records to documents.
     *
     * @param array $records Raw records.
     * @return document[]
     */
    public function map(array $records): array {
        $m = $this->connection->mapping;
        $sourcetype = connections::sourcetype($this->connection->id);
        $documents = [];
        foreach ($records as $record) {
            if (!mapper::matches($record, (array)($m['filters'] ?? []))) {
                continue;
            }
            $externalid = mapper::render($record, (string)($m['id'] ?? 'id'));
            $text = mapper::render($record, (string)($m['text'] ?? 'text'));
            if ($externalid === '' || trim($text) === '') {
                continue;
            }
            $title = mapper::render($record, (string)($m['title'] ?? 'title')) ?: $this->connection->name;
            $url = mapper::render($record, (string)($m['url'] ?? ''));
            if ($url !== '' && !preg_match('~^https?://~i', $url)) {
                $url = '';
            }
            foreach (mapper::courses($record, $m) as $courseid) {
                $documents[] = new document(
                    $sourcetype,
                    mapper::numeric_id($externalid, $courseid),
                    $courseid,
                    0,
                    \core_text::substr($this->connection->name . ': ' . $title, 0, 250),
                    $title . "\n" . $text,
                    $url
                );
            }
        }
        return $documents;
    }

    /**
     * Import everything and remove records that disappeared.
     *
     * @param callable|null $log Logger.
     * @param indexer|null $indexer Indexer to use, defaults to one for the index that answers questions.
     * @return array Counters: records, documents, chunks, embedded, deleted.
     */
    public function sync(?callable $log = null, ?indexer $indexer = null): array {
        if ($this->connection->driver === connections::LIBRARY) {
            // Papers reach the index with the courses they are approved for, see paper_provider.
            return ['records' => 0, 'documents' => 0, 'chunks' => 0, 'embedded' => 0, 'deleted' => 0];
        }
        $start = time();
        \local_privateai\local\mapper::reset_cache();
        $records = $this->fetch();
        $documents = $this->map($records);
        $indexer ??= new indexer();
        $before = $indexer->get_stats();
        foreach ($documents as $document) {
            $indexer->index_document($document, $start);
        }
        $deleted = $indexer->get_store()->delete_stale_type(connections::sourcetype($this->connection->id), $start);
        $stats = $indexer->get_stats();
        $result = ['records' => count($records), 'documents' => count($documents), 'chunks' => $stats['chunks'] - $before['chunks'],
            'embedded' => $stats['embedded'] - $before['embedded'], 'deleted' => $deleted];
        if ($log) {
            $log(json_encode($result));
        }
        return $result;
    }

    /**
     * Read from a REST API with optional pagination.
     *
     * @param int $limit Maximum records.
     * @return array
     */
    private function fetch_rest(int $limit): array {
        $c = $this->connection->config;
        $m = $this->connection->mapping;
        $url = trim((string)($c['url'] ?? ''));
        $headers = ['Accept' => 'application/json'];
        foreach (preg_split('/\R/', (string)($c['headers'] ?? '')) ?: [] as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = array_map('trim', explode(':', $line, 2));
                if (preg_match('/^[A-Za-z0-9-]+$/', $name)) {
                    $headers[$name] = $value;
                }
            }
        }
        if (!empty($c['apikey'])) {
            $headers['Authorization'] = 'Bearer ' . $c['apikey'];
        }
        $paging = (string)($c['paging'] ?? 'none');
        $param = (string)($c['pageparam'] ?? 'page');
        $size = max(1, (int)($c['pagesize'] ?? 100));
        $maxpages = max(1, min(1000, (int)($c['maxpages'] ?? 50)));
        $records = [];
        $next = $url;
        for ($page = 0; $page < $maxpages && $next !== '' && count($records) < $limit; $page++) {
            $requesturl = $next;
            if ($paging === 'page' || $paging === 'offset') {
                $value = $paging === 'page' ? $page + (int)($c['firstpage'] ?? 1) : $page * $size;
                $requesturl = (new \moodle_url($url, [$param => $value] + (!empty($c['sizeparam']) ? [$c['sizeparam'] => $size]
                    : [])))
                    ->out(false);
            }
            $method = strtoupper((string)($c['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET';
            $body = $method === 'POST' && !empty($c['body']) ? (string)$c['body'] : null;
            $response = $this->send($method, $requesturl, $headers, $body);
            if ($response->getStatusCode() !== 200) {
                throw new \moodle_exception('error:sourcehttp', 'local_privateai', '', $response->getStatusCode());
            }
            $data = json_decode(base::read_body($response->getBody(), 50 * 1024 * 1024), true);
            if (!is_array($data)) {
                throw new \moodle_exception('error:sourcejson', 'local_privateai');
            }
            $list = mapper::get($data, (string)($m['records'] ?? ''));
            if ($list === null && $page === 0) {
                // Without the list, the answer is a message about a fault. Read as "no records", it would empty the index.
                throw new \moodle_exception('error:sourcejson', 'local_privateai');
            }
            $list = is_array($list) ? (array_is_list($list) ? $list : [$list]) : [];
            if (!$list) {
                break;
            }
            foreach ($list as $record) {
                $records[] = $record;
            }
            $next = '';
            if ($paging === 'page' || $paging === 'offset') {
                $next = count($list) >= $size ? $url : '';
            } else if ($paging === 'next') {
                $candidate = mapper::text($data, (string)($c['nextpath'] ?? 'next'));
                $next = preg_match('~^https?://~i', $candidate) ? $candidate : '';
                if ($next !== '' && self::origin($next) !== self::origin($url)) {
                    // The key for this server must not reach another one.
                    throw new \moodle_exception('error:sourcenext', 'local_privateai');
                }
            }
        }
        return array_slice($records, 0, $limit);
    }

    /**
     * Send a request to the source. The checked address is the one that is used, and redirects are not followed.
     *
     * @param string $method HTTP method.
     * @param string $url Address.
     * @param string[] $headers Headers.
     * @param string|null $body JSON to send.
     * @return ResponseInterface
     */
    private function send(string $method, string $url, array $headers, ?string $body): ResponseInterface {
        $remote = !empty($this->connection->allowremote);
        $mock = transport::get_mock();
        if ($mock) {
            $remote ? base::host_of($url) : base::validate_local_endpoint($url);
            return $mock->handle($method, '/webpage', ['url' => $url]);
        }
        $headers += $body === null ? [] : ['Content-Type' => 'application/json'];
        return base::guarded_send($method, $url, $headers, $body, 60, $remote);
    }

    /**
     * Scheme, host and port of an address.
     *
     * @param string $url Address.
     * @return string
     */
    private static function origin(string $url): string {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        return $scheme . '://' . strtolower($parts['host'] ?? '') . ':' . ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
    }

    /**
     * Read from a SQL database with the administrator's read-only query.
     *
     * @param int $limit Maximum records.
     * @return array
     */
    private function fetch_sql(int $limit): array {
        $c = $this->connection->config;
        $query = trim((string)($c['query'] ?? ''));
        if (!self::is_read_only($query)) {
            throw new \moodle_exception('error:sqlreadonly', 'local_privateai');
        }
        $host = (string)($c['host'] ?? '127.0.0.1');
        if (empty($this->connection->allowremote)) {
            base::validate_local_endpoint('http://' . $host);
        }
        $type = in_array($c['dbtype'] ?? '', ['pgsql', 'mysqli', 'mariadb', 'sqlsrv'], true) ? $c['dbtype'] : 'pgsql';
        $db = \moodle_database::get_driver_instance($type, 'native', true);
        if (!$db->driver_installed()) {
            throw new \moodle_exception('error:pgsqlmissing', 'local_privateai');
        }
        $db->connect(
            $host,
            (string)($c['user'] ?? ''),
            (string)($c['password'] ?? ''),
            (string)($c['dbname'] ?? ''),
            '',
            ['dbport' => (int)($c['port'] ?? 0) ?: '', 'connecttimeout' => 10]
        );
        try {
            $records = [];
            $rs = $db->get_recordset_sql($query, [], 0, $limit);
            foreach ($rs as $row) {
                $records[] = (array)$row;
            }
            $rs->close();
        } finally {
            $db->dispose();
        }
        return $records;
    }

    /**
     * Whether a query is a single SELECT (or WITH ... SELECT) statement.
     *
     * @param string $query Query.
     * @return bool
     */
    public static function is_read_only(string $query): bool {
        $query = trim(preg_replace('~/\*.*?\*/|--[^\n]*~s', ' ', $query) ?? '');
        if ($query === '' || str_contains(rtrim($query, "; \t\n"), ';')) {
            return false;
        }
        if (!preg_match('/^(select|with)\b/i', $query)) {
            return false;
        }
        return !preg_match('/\b(insert|update|delete|drop|alter|create|grant|revoke|truncate|merge|call|exec|execute|copy|'
            . 'into\s+outfile|pg_sleep|lo_import|lo_export)\b/i', $query);
    }
}
