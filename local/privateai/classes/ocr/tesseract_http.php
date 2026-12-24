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

namespace local_privateai\ocr;

use local_privateai\backend\base;
use local_privateai\local\transport;

/**
 * A small text recognition worker reached over HTTP, for example Tesseract in a container next to the AI server.
 *
 * The file is sent as the request body with its mime type; the languages go in the query string (lang=eng+deu). The
 * worker answers with JSON {"text": "...", "pages": 3} or with plain text. The same private network guard as for AI
 * servers applies, unless the administrator allowed a remote host for this connection.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tesseract_http implements driver_interface {
    /** @var string[] File types the worker reads. */
    public const MIMETYPES = ['application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/tiff', 'image/webp', 'image/bmp'];

    /** @var int Seconds a worker may take for one file. */
    public const TIMEOUT = 600;

    /** @var int Largest answer read. */
    private const MAX_RESPONSE_BYTES = 8 * 1024 * 1024;

    /**
     * Constructor.
     *
     * @param string $url Worker address.
     * @param string $languages Tesseract language codes joined with +.
     * @param string $apikey Bearer token, empty for none.
     * @param bool $allowremote Whether a non-private host is allowed.
     */
    public function __construct(
        /** @var string Worker address. */
        private readonly string $url,
        /** @var string Languages. */
        private readonly string $languages = 'eng',
        /** @var string API key. */
        private readonly string $apikey = '',
        /** @var bool Remote hosts allowed. */
        private readonly bool $allowremote = false,
    ) {
    }

    #[\Override]
    public function supports(string $mimetype): bool {
        return in_array($mimetype, self::MIMETYPES, true);
    }

    #[\Override]
    public function recognise(\stored_file $file): array {
        $url = trim($this->url);
        $languages = preg_replace('/[^a-zA-Z0-9_+]/', '', $this->languages) ?: 'eng';
        $mock = transport::get_mock();
        if ($mock) {
            $this->allowremote ? base::host_of($url) : base::validate_local_endpoint($url);
            $body = (string)$mock->handle('POST', '/ocr', ['filename' => $file->get_filename(),
                'mimetype' => $file->get_mimetype(), 'languages' => $languages])->getBody();
        } else {
            $headers = ['Content-Type' => (string)$file->get_mimetype(), 'Accept' => 'application/json, text/plain'];
            if ($this->apikey !== '') {
                $headers['Authorization'] = 'Bearer ' . $this->apikey;
            }
            $target = $url . (str_contains($url, '?') ? '&' : '?') . 'lang=' . $languages;
            $response = base::guarded_request('POST', $target, $headers, $file->get_content(), self::TIMEOUT, $this->allowremote);
            $body = base::read_body($response->getBody(), self::MAX_RESPONSE_BYTES);
        }
        $data = json_decode($body, true);
        if (is_array($data)) {
            if (!array_key_exists('text', $data)) {
                throw new \moodle_exception('error:ocrresponse', 'local_privateai');
            }
            return ['text' => (string)$data['text'], 'pages' => max(1, (int)($data['pages'] ?? 1))];
        }
        return ['text' => $body, 'pages' => 1];
    }
}
