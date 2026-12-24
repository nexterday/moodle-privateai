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

namespace local_privateai\media;

use GuzzleHttp\Psr7\MultipartStream;
use local_privateai\backend\base;
use local_privateai\local\transport;
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;

/**
 * The video part of the Private AI Engine, or another server with the same small HTTP interface, which docs/INTERFACE.md of the
 * engine describes.
 *
 * The worker gets the texts, the sound and the pictures of a video, but nothing about people or the course. The same private
 * network guard as for AI servers applies, unless the administrator allowed a remote host for this connection.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class video_worker implements video_interface {
    /** @var string The way of making videos this version asks for. */
    public const RENDERER = 'slides';

    /** @var string What a worker says that can show film clips in a video. */
    public const CLIPS = 'clips';

    /** @var int Seconds the worker may take for a short answer. */
    private const SHORT_TIMEOUT = 15;

    /** @var int Seconds for sending the material or fetching a video. */
    private const TRANSFER_TIMEOUT = 10 * MINSECS;

    /** @var int Largest answer read. */
    private const MAX_RESPONSE_BYTES = 1024 * 1024;

    /** @var string Base address without trailing slash. */
    private readonly string $url;

    /**
     * Constructor.
     *
     * @param string $url Base address.
     * @param string $apikey Bearer token, empty for none.
     * @param bool $allowremote Whether a non-private host is allowed.
     * @param string $id Name in the usage log.
     */
    public function __construct(
        string $url,
        /** @var string API key. */
        private readonly string $apikey = '',
        /** @var bool Remote hosts allowed. */
        private readonly bool $allowremote = false,
        /** @var string Name in the usage log. */
        private readonly string $id = 'media',
    ) {
        $this->url = rtrim(trim($url), '/');
    }

    #[\Override]
    public function get_id(): string {
        return $this->id;
    }

    #[\Override]
    public function get_model(string $purpose): string {
        return $purpose === 'render' ? self::RENDERER : '';
    }

    #[\Override]
    public function get_models(): array {
        return [self::RENDERER];
    }

    #[\Override]
    public function is_local(): bool {
        try {
            base::validate_local_endpoint($this->url);
            return true;
        } catch (\moodle_exception $e) {
            return false;
        }
    }

    #[\Override]
    public function list_models(): array {
        $data = self::decode($this->require_ok($this->send('GET', '/status')));
        if (!isset($data['renderers']) || !is_array($data['renderers'])) {
            throw new \moodle_exception('error:videoresponse', 'local_privateai');
        }
        return array_values(array_filter($data['renderers'], 'is_string'));
    }

    #[\Override]
    public function submit(array $storyboard, array $files): string {
        \core_php_time_limit::raise(self::TRANSFER_TIMEOUT + MINSECS);
        $answer = $this->require_ok($this->send('POST', '/videos', $storyboard, $files, self::TRANSFER_TIMEOUT));
        $id = self::decode($answer)['id'] ?? null;
        if (!is_string($id) || !self::is_id($id)) {
            throw new \moodle_exception('error:videoresponse', 'local_privateai');
        }
        return $id;
    }

    #[\Override]
    public function state(string $id): array {
        $answer = $this->send('GET', self::path($id));
        if ($answer->getStatusCode() === 404) {
            return ['status' => self::GONE, 'progress' => 0, 'error' => ''];
        }
        $data = self::decode($this->require_ok($answer));
        $status = $data['status'] ?? '';
        if (!in_array($status, [self::QUEUED, self::WORKING, self::DONE, self::FAILED], true)) {
            throw new \moodle_exception('error:videoresponse', 'local_privateai');
        }
        $error = is_string($data['error'] ?? null) ? shorten_text(clean_param($data['error'], PARAM_TEXT), 500) : '';
        return ['status' => $status, 'progress' => min(100, max(0, (int)($data['progress'] ?? 0))), 'error' => $error];
    }

    #[\Override]
    public function fetch(string $id): string {
        \core_php_time_limit::raise(self::TRANSFER_TIMEOUT + MINSECS);
        $body = $this->require_ok($this->send('GET', self::path($id) . '/file', null, [], self::TRANSFER_TIMEOUT, true))->getBody();
        return download::mp4($body, 'error:videoresponse');
    }

    #[\Override]
    public function remove(string $id): void {
        $answer = $this->send('DELETE', self::path($id));
        if ($answer->getStatusCode() !== 404) {
            $this->require_ok($answer);
        }
    }

    /**
     * Whether a text can be the id of a video. It becomes part of an address.
     *
     * @param string $id Text.
     * @return bool
     */
    private static function is_id(string $id): bool {
        return (bool)preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $id);
    }

    /**
     * Path of a video.
     *
     * @param string $id Id.
     * @return string
     */
    private static function path(string $id): string {
        if (!self::is_id($id)) {
            throw new \coding_exception('Not the id of a video.');
        }
        return '/videos/' . $id;
    }

    /**
     * Read an answer in JSON.
     *
     * @param ResponseInterface $answer Answer.
     * @return array
     */
    private static function decode(ResponseInterface $answer): array {
        $data = json_decode(base::read_body($answer->getBody(), self::MAX_RESPONSE_BYTES), true);
        return is_array($data) ? $data : throw new \moodle_exception('error:videoresponse', 'local_privateai');
    }

    /**
     * Turn an answer that is not a success into an error. The reason the worker gives is kept for administrators.
     *
     * @param ResponseInterface $answer Answer.
     * @return ResponseInterface The same answer.
     */
    private function require_ok(ResponseInterface $answer): ResponseInterface {
        $status = $answer->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return $answer;
        }
        $detail = json_decode(base::read_body($answer->getBody(), 4096), true);
        $reason = is_array($detail) && is_string($detail['error'] ?? null) ? ': ' . $detail['error'] : '';
        throw new server_exception('videorefused', "HTTP $status$reason");
    }

    /**
     * Send a request to the worker.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array|null $storyboard Storyboard, sent as a form together with the files.
     * @param array $files Files by name, see submit().
     * @param int $timeout Seconds.
     * @param bool $stream Whether to read the answer piece by piece.
     * @return ResponseInterface
     */
    private function send(
        string $method,
        string $path,
        ?array $storyboard = null,
        array $files = [],
        int $timeout = self::SHORT_TIMEOUT,
        bool $stream = false
    ): ResponseInterface {
        $mock = transport::get_mock();
        if ($mock) {
            // The address is still checked, so tests cover the network guard.
            $this->allowremote ? base::host_of($this->url) : base::validate_local_endpoint($this->url);
            return $mock->handle($method, '/video' . $path, $storyboard === null ? null
                : ['storyboard' => $storyboard, 'files' => array_keys($files)]);
        }
        $headers = ['Accept' => $stream ? 'video/mp4' : 'application/json'];
        if ($this->apikey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apikey;
        }
        $body = null;
        if ($storyboard !== null) {
            $json = json_encode($storyboard, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $body = new MultipartStream([['name' => 'storyboard', 'contents' => $json], ...self::parts($files)]);
            $headers['Content-Type'] = 'multipart/form-data; boundary=' . $body->getBoundary();
        }
        return base::guarded_send($method, $this->url . $path, $headers, $body, $timeout, $this->allowremote, $stream);
    }

    /**
     * Files as parts of a form. The names people gave their files stay in Moodle.
     *
     * @param array $files Files by name.
     * @return array[]
     */
    private static function parts(array $files): array {
        $parts = [];
        foreach ($files as $name => $file) {
            $isstored = $file instanceof \stored_file;
            $parts[] = ['name' => $name, 'filename' => $name,
                'contents' => $isstored ? $file->get_content_file_handle() : $file,
                'headers' => ['Content-Type' => $isstored ? (string)$file->get_mimetype() : 'audio/mpeg']];
        }
        return $parts;
    }
}
