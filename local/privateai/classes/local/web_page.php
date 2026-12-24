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

namespace local_privateai\local;

use core\http_client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use GuzzleHttp\RequestOptions;
use local_privateai\backend\base;
use local_privateai\helper;
use Psr\Http\Message\ResponseInterface;

/**
 * Reads a public web page that a user named.
 *
 * The address is chosen by a user and the request is sent by the server, so it must not reach anything the user could not reach
 * without it. Moodle's list of blocked hosts is not enough here, because administrators take their AI servers off that list.
 * Every address, also after a redirect, must therefore be on the public internet, and the connection goes to the address checked.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class web_page {
    /** @var int Largest page or PDF in bytes. */
    private const MAX_BYTES = 10 * 1024 * 1024;

    /** @var int Redirects followed. */
    private const MAX_REDIRECTS = 3;

    /** @var string The address leads to a page. */
    public const LINK_OK = 'ok';

    /** @var string The server says that the page does not exist. */
    public const LINK_GONE = 'gone';

    /** @var string There is no server with that name, or this site cannot look up names. */
    public const LINK_NOHOST = 'nohost';

    /** @var string No clear answer: a login, a block, a fault, or an address this site does not open. */
    public const LINK_UNKNOWN = 'unknown';

    /** @var int Seconds for one request when only the address is checked. */
    private const CHECK_TIMEOUT = 10;

    /** @var int Seconds for one request. */
    private const TIMEOUT = 30;

    /** @var string Parts of a page that are not its text. */
    private const SKIPPED = '//script | //style | //noscript | //template | //nav | //header | //footer | //aside | //form
        | //iframe | //svg';

    /**
     * Read a page.
     *
     * @param string $url Address.
     * @return array Keys label, text and url.
     * @throws \moodle_exception With a message for the user.
     */
    public static function read(string $url): array {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $response = self::get($url);
            $target = $response->getHeaderLine('Location');
            if ($target === '' || intdiv($response->getStatusCode(), 100) !== 3) {
                break;
            }
            $url = (string)UriResolver::resolve(new Uri($url), new Uri($target));
        }
        if ($response->getStatusCode() !== 200) {
            throw new \moodle_exception('error:webpage', 'local_privateai');
        }
        [$label, $text] = self::parse((string)$response->getBody(), strtolower($response->getHeaderLine('Content-Type')));
        return ['label' => $label === '' ? base::host_of($url) : $label, 'text' => $text, 'url' => $url];
    }

    /**
     * Find out whether an address still leads somewhere, without reading the page.
     *
     * @param string $url Address.
     * @return string One of the LINK_ constants. In doubt it is unknown.
     */
    public static function check(string $url): string {
        try {
            $host = base::host_of($url);
            if (!transport::get_mock() && !filter_var($host, FILTER_VALIDATE_IP) && !gethostbynamel($host)) {
                return checkdnsrr($host, 'AAAA') ? self::LINK_UNKNOWN : self::LINK_NOHOST;
            }
            for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
                $response = self::probe($url);
                $status = $response->getStatusCode();
                $target = $response->getHeaderLine('Location');
                if ($target === '' || intdiv($status, 100) !== 3) {
                    return match (true) {
                        $status < 400 => self::LINK_OK,
                        $status === 404 || $status === 410 => self::LINK_GONE,
                        default => self::LINK_UNKNOWN,
                    };
                }
                $url = (string)UriResolver::resolve(new Uri($url), new Uri($target));
            }
        } catch (\moodle_exception | \InvalidArgumentException $e) {
            return self::LINK_UNKNOWN;
        }
        return self::LINK_UNKNOWN;
    }

    /**
     * Ask for the head of a page. Some servers answer only when the whole page is asked for, so that is tried too.
     *
     * @param string $url Address.
     * @return ResponseInterface
     */
    private static function probe(string $url): ResponseInterface {
        $seen = null;
        foreach (['HEAD', 'GET'] as $method) {
            $options = [
                RequestOptions::TIMEOUT => self::CHECK_TIMEOUT,
                RequestOptions::ON_HEADERS => static function (ResponseInterface $response) use (&$seen): void {
                    $seen = $response;
                },
                RequestOptions::SINK => new DroppingStream(Utils::streamFor(''), 65536),
            ];
            try {
                $seen = self::get($url, $method, $options);
            } catch (\moodle_exception $e) {
                // A long page is cut off, and its head is known by then.
                if (!$seen && ($method === 'GET' || $e->errorcode !== 'error:webpage')) {
                    throw $e;
                }
            }
            if ($seen && $seen->getStatusCode() < 400) {
                break;
            }
        }
        return $seen;
    }

    /**
     * Title and text of an answer.
     *
     * @param string $data Answer.
     * @param string $type Content type in lower case.
     * @return string[]
     */
    private static function parse(string $data, string $type): array {
        $mimetype = trim(explode(';', $type)[0]);
        return match (true) {
            $mimetype === 'application/pdf' => ['', extractor::extract_pdf($data)],
            in_array($mimetype, ['text/html', 'application/xhtml+xml'], true) => self::parse_html($data, $type),
            str_starts_with($mimetype, 'text/') => ['', trim(fix_utf8($data))],
            default => throw new \moodle_exception('error:webpagetype', 'local_privateai'),
        };
    }

    /**
     * Title and text of a page, without menus and scripts. The main part counts when the page names one.
     *
     * @param string $html Page.
     * @param string $type Content type in lower case.
     * @return string[]
     */
    private static function parse_html(string $html, string $type): array {
        $found = preg_match('/charset=["\']?([a-z0-9_-]+)/', $type . ' ' . strtolower(substr($html, 0, 2048)), $match);
        $html = \core_text::convert($html, $found ? $match[1] : 'utf-8');
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $html !== '' && $document->loadHTML('<?xml encoding="utf-8"?>' . fix_utf8($html), LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            return ['', ''];
        }
        $xpath = new \DOMXPath($document);
        $title = trim(preg_replace('/\s+/u', ' ', (string)$xpath->evaluate('string(//title)')) ?? '');
        foreach (iterator_to_array($xpath->query(self::SKIPPED)) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $main = $xpath->query('//main | //*[@role="main"] | //article')->item(0)
            ?? $document->getElementsByTagName('body')->item(0);
        $text = $main ? helper::plain_text((string)$document->saveHTML($main)) : '';
        return [shorten_text($title, 200, true), \core_text::substr($text, 0, extractor::MAX_CHARS)];
    }

    /**
     * Send one request to a public address.
     *
     * @param string $url Address.
     * @param string $method Method.
     * @param array $options Options for the client that differ.
     * @return ResponseInterface
     */
    private static function get(string $url, string $method = 'GET', array $options = []): ResponseInterface {
        $pinned = self::require_public($url);
        $mock = transport::get_mock();
        if ($mock) {
            return $mock->handle($method, '/webpage', ['url' => $url]);
        }
        if ((new \core\files\curl_security_helper())->url_is_blocked($url)) {
            throw new \moodle_exception('error:webpageblocked', 'local_privateai');
        }
        try {
            return (new http_client())->request($method, $url, $options + [
                RequestOptions::TIMEOUT => self::TIMEOUT,
                RequestOptions::CONNECT_TIMEOUT => 10,
                RequestOptions::HTTP_ERRORS => false,
                // Stops the transfer at the limit. A streamed answer would not go to the address that was checked.
                RequestOptions::SINK => new DroppingStream(Utils::streamFor(''), self::MAX_BYTES),
                RequestOptions::ALLOW_REDIRECTS => false,
                RequestOptions::HEADERS => [
                    'Accept' => 'text/html, text/plain, application/pdf',
                    'User-Agent' => 'Moodle-PrivateAI',
                ],
                'curl' => $pinned ? [CURLOPT_RESOLVE => [$pinned]] : [],
            ]);
        } catch (GuzzleException $e) {
            debugging('local_privateai: web page not read: ' . $e->getMessage(), DEBUG_DEVELOPER);
            throw new \moodle_exception('error:webpage', 'local_privateai');
        }
    }

    /**
     * Refuse addresses that are not on the public internet.
     *
     * @param string $url Address.
     * @return string Host, port and checked address for the connection, empty when the host is an address already.
     */
    private static function require_public(string $url): string {
        try {
            $host = base::host_of($url);
        } catch (\moodle_exception $e) {
            throw new \moodle_exception('error:webpage', 'local_privateai');
        }
        $isaddress = (bool)filter_var($host, FILTER_VALIDATE_IP);
        if (!$isaddress && transport::get_mock() && !in_array($host, ['localhost', 'webserver'], true)) {
            // Tests ask no name server.
            return '';
        }
        $addresses = $isaddress ? [$host] : (gethostbynamel($host) ?: []);
        if (!$addresses) {
            throw new \moodle_exception('error:webpage', 'local_privateai');
        }
        foreach ($addresses as $address) {
            if (!self::is_public($address)) {
                throw new \moodle_exception('error:webpageblocked', 'local_privateai');
            }
        }
        $port = parse_url($url, PHP_URL_PORT) ?: (str_starts_with(strtolower($url), 'https') ? 443 : 80);
        return $isaddress ? '' : "$host:$port:{$addresses[0]}";
    }

    /**
     * Whether an address is on the public internet.
     *
     * @param string $address IPv4 or IPv6 address.
     * @return bool
     */
    private static function is_public(string $address): bool {
        // PHP does not count the addresses shared by the customers of a provider, nor IPv4 addresses written as IPv6.
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !address_in_subnet($address, '100.64.0.0/10,192.0.0.0/24,198.18.0.0/15,224.0.0.0/4')
            && !preg_match('/^(::|64:ff9b:|2002:|f[ef])/i', $address);
    }
}
