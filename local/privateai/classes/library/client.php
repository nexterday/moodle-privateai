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

namespace local_privateai\library;

use local_privateai\backend\base;
use local_privateai\local\transport;
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;

/**
 * Asks an OAI-PMH repository, one request at a time.
 *
 * Only the choices of the administrator leave the site: a collection, a date and, when one is entered, a contact address.
 * Questions of learners never do.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class client {
    /** @var int Seconds the repository may take for an answer. */
    private const TIMEOUT = 90;

    /** @var int Largest answer in bytes. */
    private const MAX_ANSWER = 30 * 1024 * 1024;

    /** @var int Pages of collections that are read. */
    private const MAX_SET_PAGES = 20;

    /** @var int Redirects followed to a file. */
    private const MAX_REDIRECTS = 3;

    /**
     * Constructor.
     *
     * @param \stdClass $connection Connection with config and allowremote.
     */
    public function __construct(
        /** @var \stdClass Connection. */
        private readonly \stdClass $connection,
    ) {
    }

    /**
     * What the repository says about itself.
     *
     * @return string[] See parser::identify().
     */
    public function identify(): array {
        return parser::identify($this->ask(['verb' => 'Identify']));
    }

    /**
     * Formats of the records.
     *
     * @return string[]
     */
    public function formats(): array {
        return parser::formats($this->ask(['verb' => 'ListMetadataFormats']));
    }

    /**
     * Collections.
     *
     * @return string[] Names by id, empty for a repository without collections.
     */
    public function sets(): array {
        $sets = [];
        $params = ['verb' => 'ListSets'];
        for ($page = 0; $page < self::MAX_SET_PAGES; $page++) {
            $root = $this->ask($params, ['noSetHierarchy']);
            $sets += parser::sets($root);
            $token = parser::token($root);
            if ($token === '') {
                break;
            }
            $params = ['verb' => 'ListSets', 'resumptionToken' => $token];
        }
        \core_collator::asort($sets);
        return $sets;
    }

    /**
     * A page of records in the chosen collection.
     *
     * @param int $from Only records changed since then, 0 for all.
     * @param string $token Token of the page, empty for the first one.
     * @return array See parser::page().
     */
    public function records(int $from = 0, string $token = ''): array {
        $config = $this->connection->config;
        $params = ['verb' => 'ListRecords'];
        if ($token !== '') {
            $params['resumptionToken'] = $token;
        } else {
            $params['metadataPrefix'] = (string)$config['format'];
            if (($config['set'] ?? '') !== '') {
                $params['set'] = $config['set'];
            }
            if ($from) {
                $exact = str_contains((string)($config['granularity'] ?? ''), 'hh');
                $params['from'] = gmdate($exact ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d', $from);
            }
        }
        return parser::page($this->ask($params, ['noRecordsMatch']));
    }

    /**
     * Download a paper.
     *
     * The address comes from a record, so it has to be on the server of the repository. From there a redirect may lead to
     * its file storage, but never into the network of this site.
     *
     * @param string $url Address in the record.
     * @param int $limit Largest size in bytes.
     * @return string PDF.
     */
    public function file(string $url, int $limit): string {
        if (base::host_of($url) !== base::host_of($this->address())) {
            throw new \moodle_exception('error:libraryfile', 'local_privateai');
        }
        $address = '';
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = $this->send($url, [], 'application/pdf', $address);
            $target = $response->getHeaderLine('Location');
            if ($response->getStatusCode() === 200 || $target === '') {
                break;
            }
            $url = (string)\GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($url), new \GuzzleHttp\Psr7\Uri($target));
            $address = $this->require_public($url);
        }
        self::require_ok($response);
        $data = base::read_body($response->getBody(), $limit + 1);
        if (strlen($data) > $limit || !str_starts_with(ltrim(substr($data, 0, 1024)), '%PDF')) {
            throw new \moodle_exception('error:libraryfile', 'local_privateai');
        }
        return $data;
    }

    /**
     * Refuse a redirect from a repository on the internet to a server in this network.
     *
     * @param string $url Address.
     * @return string Checked address of the server, empty when it is checked with the request.
     */
    private function require_public(string $url): string {
        if (empty($this->connection->allowremote) || transport::get_mock()) {
            // Without permission for remote hosts, every request is checked to stay in the network.
            return '';
        }
        $host = base::host_of($url);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        $public = array_filter($addresses, fn(string $address): bool => (bool)filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ));
        if (!$addresses || $public !== $addresses) {
            throw new \moodle_exception('error:libraryfile', 'local_privateai');
        }
        return $addresses[0];
    }

    /**
     * Send a request and read the answer.
     *
     * @param string[] $params Parameters.
     * @param string[] $accepted Errors that only mean "nothing there".
     * @return \DOMElement Root element.
     */
    private function ask(array $params, array $accepted = []): \DOMElement {
        $response = $this->send($this->address(), $params, 'text/xml, application/xml');
        self::require_ok($response);
        $root = parser::load(base::read_body($response->getBody(), self::MAX_ANSWER));
        $error = parser::error($root);
        if ($error && !in_array($error[0], $accepted, true)) {
            if ($error[0] === 'badResumptionToken') {
                throw new \moodle_exception('error:librarytoken', 'local_privateai');
            }
            throw new \moodle_exception('error:libraryanswer', 'local_privateai', '', s(shorten_text(implode(': ', $error), 200)));
        }
        return $root;
    }

    /**
     * Send a request.
     *
     * @param string $url Address.
     * @param string[] $params Parameters.
     * @param string $accept Accepted types.
     * @param string $address Checked address of the server, so that its name cannot lead somewhere else a moment later.
     * @return ResponseInterface
     */
    private function send(string $url, array $params, string $accept, string $address = ''): ResponseInterface {
        $remote = !empty($this->connection->allowremote);
        $mock = transport::get_mock();
        if ($mock) {
            $remote ? base::host_of($url) : base::validate_local_endpoint($url);
            return $mock->handle('GET', $params ? '/oai' : '/oaifile', $params + ['url' => $url]);
        }
        $query = $params ? '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';
        $headers = ['Accept' => $accept, 'User-Agent' => $this->agent()];
        try {
            return base::guarded_send('GET', $url . $query, $headers, null, self::TIMEOUT, $remote, false, $address);
        } catch (\moodle_exception $e) {
            // The guard speaks of AI servers.
            throw $e instanceof server_exception && $e->errorcode === 'error:ollamaunreachable'
                ? new server_exception('libraryunreachable', $e->cause) : $e;
        }
    }

    /**
     * Stop when the answer is not what was asked for.
     *
     * @param ResponseInterface $response Answer.
     */
    private static function require_ok(ResponseInterface $response): void {
        $status = $response->getStatusCode();
        if ($status === 429 || $status === 503) {
            throw new busy_exception($response->getHeaderLine('Retry-After'));
        }
        if ($status !== 200) {
            throw new \moodle_exception('error:sourcehttp', 'local_privateai', '', $status);
        }
    }

    /**
     * How the site introduces itself. A contact is only named when the administrator entered one.
     *
     * @return string
     */
    private function agent(): string {
        $contact = preg_replace('/[^\x21-\x7E]/', '', (string)($this->connection->config['contact'] ?? ''));
        return 'Moodle-PrivateAI/' . get_config('local_privateai', 'version') . ' (OAI-PMH harvester'
            . ($contact !== '' ? '; mailto:' . $contact : '') . ')';
    }

    /**
     * Address of the repository without parameters.
     *
     * @return string
     */
    private function address(): string {
        return strtok(trim((string)$this->connection->config['url']), '?#') ?: '';
    }
}
