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

namespace local_privateai\backend;

use core\http_client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use GuzzleHttp\RequestOptions;
use local_privateai\config;
use local_privateai\local\transport;
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Shared HTTP handling for backends, including the private network guard.
 *
 * Unless an administrator explicitly allowed a connection to use a remote host, every request first checks that the
 * endpoint is localhost or a private (RFC 1918) address, and pins the connection to the checked address.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base implements backend_interface {
    /** @var string[] Host names always treated as local. */
    private const LOCAL_NAMES = ['localhost', 'host.docker.internal'];

    /** @var int Maximum response size read from a non-streaming call. */
    protected const MAX_RESPONSE_BYTES = 20 * 1024 * 1024;

    /** @var int Bytes read at a time. */
    private const READ_BYTES = 64 * 1024;

    /** @var string Base URL without trailing slash. */
    protected string $endpoint;

    /**
     * Constructor.
     *
     * @param string $endpoint Base URL.
     * @param array $models Models by purpose (chat, embed, vision).
     * @param bool $allowremote Whether a non-private host is allowed (explicit administrator opt-in).
     * @param string $apikey Bearer token, empty for none.
     * @param string $id Identifier.
     */
    public function __construct(
        string $endpoint,
        /** @var array Models by purpose. */
        protected array $models = [],
        /** @var bool Remote hosts allowed. */
        protected bool $allowremote = false,
        /** @var string API key. */
        protected string $apikey = '',
        /** @var string Identifier. */
        protected string $id = 'ollama',
    ) {
        $this->endpoint = rtrim(trim($endpoint), '/');
    }

    #[\Override]
    public function get_id(): string {
        return $this->id;
    }

    #[\Override]
    public function get_model(string $purpose): string {
        return trim((string)($this->models[$purpose] ?? ''));
    }

    #[\Override]
    public function is_local(): bool {
        try {
            self::validate_local_endpoint($this->endpoint);
            return true;
        } catch (\moodle_exception $e) {
            return false;
        }
    }

    /**
     * Whether the endpoint is a loopback address, so the AI server shares the hardware with Moodle.
     *
     * @return bool
     */
    public function is_on_this_host(): bool {
        $host = (string)parse_url($this->endpoint, PHP_URL_HOST);
        return in_array(strtolower(trim($host, '[]')), ['localhost', '::1'], true) || str_starts_with($host, '127.');
    }

    /**
     * Throw unless the URL points at localhost or a private (RFC 1918) address.
     *
     * Host names other than the fixed local names are resolved, and every address they resolve to must be private.
     * This allows service names such as "ollama" in a container network while still refusing public hosts.
     *
     * @param string $url URL to check.
     * @return string The address to connect to, or the host name for fixed local names.
     * @throws \moodle_exception When the URL is invalid or not local.
     */
    public static function validate_local_endpoint(string $url): string {
        $host = self::host_of($url);
        if (in_array($host, self::LOCAL_NAMES, true)) {
            return $host;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!self::is_private_ip($host)) {
                throw new server_exception('endpointnotlocal', $host);
            }
            return $host;
        }
        $addresses = gethostbynamel($host) ?: [];
        if (!$addresses) {
            throw new server_exception('endpointunresolved', $host);
        }
        foreach ($addresses as $address) {
            if (!self::is_private_ip($address)) {
                throw new server_exception('endpointnotlocal', $host);
            }
        }
        return $addresses[0];
    }

    /**
     * Validate the URL format and return its lower-case host.
     *
     * @param string $url URL.
     * @return string
     * @throws \moodle_exception When the URL is invalid.
     */
    public static function host_of(string $url): string {
        $parts = parse_url(trim($url));
        if (
            !$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || isset($parts['user']) || isset($parts['pass'])
        ) {
            throw new \moodle_exception('error:endpointinvalid', 'local_privateai');
        }
        return strtolower(trim($parts['host'], '[]'));
    }

    /**
     * Whether an IP address is loopback or in a private LAN range.
     *
     * @param string $ip IPv4 or IPv6 address.
     * @return bool
     */
    public static function is_private_ip(string $ip): bool {
        if ($ip === '::1') {
            return true;
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        return address_in_subnet($ip, '127.0.0.0/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16');
    }

    /**
     * Send a JSON request and decode the JSON answer.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @param array|null $body JSON body.
     * @param int $timeout Timeout in seconds.
     * @return array
     */
    protected function request(string $method, string $path, ?array $body, int $timeout): array {
        $response = $this->send($method, $path, $body, $timeout, false);
        $data = json_decode(self::read_body($response->getBody(), self::MAX_RESPONSE_BYTES), true);
        if (!is_array($data)) {
            throw new server_exception('ollamaresponse', $path);
        }
        return $data;
    }

    /**
     * Send a request.
     *
     * @param string $method HTTP method.
     * @param string $path API path.
     * @param array|null $body JSON body.
     * @param int $timeout Timeout in seconds.
     * @param bool $stream Whether to stream the response body.
     * @return ResponseInterface
     */
    protected function send(string $method, string $path, ?array $body, int $timeout, bool $stream): ResponseInterface {
        $mock = transport::get_mock();
        if ($mock) {
            // The address is still checked, so tests cover the network guard.
            $this->allowremote ? self::host_of($this->endpoint) : self::validate_local_endpoint($this->endpoint);
            return $mock->handle($method, $path, $body);
        }
        $headers = ['Content-Type' => 'application/json', 'Accept' => $stream ? 'text/event-stream, application/x-ndjson'
            : 'application/json'];
        if ($this->apikey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apikey;
        }
        $payload = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null;
        return self::guarded_request($method, $this->endpoint . $path, $headers, $payload, $timeout, $this->allowremote, $stream);
    }

    /**
     * Send a request to a server of the institution, with the private network guard and Moodle's HTTP security list.
     *
     * Unless remote hosts are allowed, the host must be local or private, the checked address is pinned and the site's
     * outbound proxy is bypassed. Any answer other than HTTP 200 is an error.
     *
     * @param string $method HTTP method.
     * @param string $url Full URL.
     * @param array $headers Request headers.
     * @param string|StreamInterface|null $body Request body; a stream for files too large for memory.
     * @param int $timeout Timeout in seconds.
     * @param bool $allowremote Whether a non-private host is allowed (explicit administrator opt-in).
     * @param bool $stream Whether to stream the response body.
     * @return ResponseInterface
     * @throws \moodle_exception When the host is not allowed, unreachable or answers with an error.
     */
    public static function guarded_request(
        string $method,
        string $url,
        array $headers,
        string|StreamInterface|null $body,
        int $timeout,
        bool $allowremote,
        bool $stream = false
    ): ResponseInterface {
        $response = self::guarded_send($method, $url, $headers, $body, $timeout, $allowremote, $stream);
        $status = $response->getStatusCode();
        if ($status !== 200) {
            $detail = json_decode((string)$response->getBody()->read(4096), true);
            $message = 'HTTP ' . $status;
            if (is_array($detail) && !empty($detail['error'])) {
                $message = is_array($detail['error']) ? (string)($detail['error']['message'] ?? $message)
                    : (string)$detail['error'];
            }
            throw new server_exception('ollama', $message);
        }
        return $response;
    }

    /**
     * The same as guarded_request(), for callers that act on the status themselves. Redirects are not followed.
     *
     * @param string $method HTTP method.
     * @param string $url Full URL.
     * @param array $headers Request headers.
     * @param string|StreamInterface|null $body Request body.
     * @param int $timeout Timeout in seconds.
     * @param bool $allowremote Whether a non-private host is allowed (explicit administrator opt-in).
     * @param bool $stream Whether to stream the response body.
     * @param string $checked Address to connect to when a remote host was checked before.
     * @return ResponseInterface
     * @throws \moodle_exception When the host is not allowed or unreachable.
     */
    public static function guarded_send(
        string $method,
        string $url,
        array $headers,
        string|StreamInterface|null $body,
        int $timeout,
        bool $allowremote,
        bool $stream = false,
        string $checked = ''
    ): ResponseInterface {
        $host = self::host_of($url);
        $address = $allowremote ? $checked : self::validate_local_endpoint($url);
        $parts = parse_url($url);
        $port = (int)($parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 80));
        $options = [
            RequestOptions::TIMEOUT => $timeout,
            RequestOptions::CONNECT_TIMEOUT => 5,
            RequestOptions::HTTP_ERRORS => false,
            RequestOptions::STREAM => $stream,
            RequestOptions::ALLOW_REDIRECTS => false,
            RequestOptions::HEADERS => $headers,
        ];
        if (!$allowremote) {
            // Local inference traffic never goes through the site's outbound proxy.
            $options[RequestOptions::PROXY] = '';
        }
        // Pin the checked address so DNS cannot change between the check and the connection.
        if (filter_var($address, FILTER_VALIDATE_IP) && $address !== trim((string)$parts['host'], '[]')) {
            $options['curl'] = [CURLOPT_RESOLVE => [$parts['host'] . ':' . $port . ':' . $address]];
        }
        if ($body !== null) {
            $options[RequestOptions::BODY] = $body;
        }

        // Check Moodle's HTTP security list first: the client would refuse the request anyway, but with a debugging
        // trace on every call. The diagnostics explain how to allow only this server.
        if ((new \core\files\curl_security_helper())->url_is_blocked($url)) {
            throw new server_exception('blocked', $host);
        }
        try {
            return (new http_client())->request($method, $url, $options);
        } catch (GuzzleException $e) {
            throw new server_exception('ollamaunreachable', $e->getMessage());
        }
    }

    /**
     * Read an answer up to a limit. PHP reserves memory for the size it is asked to read, so it is read in small pieces.
     *
     * @param StreamInterface $body Body.
     * @param int $limit Bytes to read at most.
     * @return string
     */
    public static function read_body(StreamInterface $body, int $limit): string {
        $text = '';
        while (strlen($text) < $limit && !$body->eof()) {
            $piece = $body->read(min(self::READ_BYTES, $limit - strlen($text)));
            if ($piece === '') {
                break;
            }
            $text .= $piece;
        }
        return $text;
    }

    /**
     * Read a streamed body line by line.
     *
     * @param ResponseInterface $response Response.
     * @return \Generator<string> Non-empty lines.
     */
    protected static function lines(ResponseInterface $response): \Generator {
        $body = $response->getBody();
        while (!$body->eof()) {
            // Reading larger pieces would make PHP wait until a whole piece has arrived and hold finished lines back.
            $line = trim(Utils::readLine($body));
            if ($line !== '') {
                yield $line;
            }
        }
    }

    /**
     * Default timeout for generation.
     *
     * @return int
     */
    protected function timeout(): int {
        return config::timeout();
    }
}
