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
use Psr\Http\Message\StreamInterface;

/**
 * A speech worker with the OpenAI audio API, for example a server with Whisper and Kokoro or Piper next to the AI server.
 *
 * Files are sent to {address}/audio/transcriptions piece by piece, so a long lecture never has to fit into the memory of
 * PHP. The worker only learns the type of a file, not its name. The same private network guard as for AI servers applies,
 * unless the administrator allowed a remote host for this connection.
 *
 * Texts are sent to {address}/audio/speech and come back as MP3.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class openai_audio implements driver_interface {
    /** @var string[] File extensions the worker is asked to read. */
    public const EXTENSIONS = ['flac', 'm4a', 'mov', 'mp3', 'mp4', 'oga', 'ogg', 'wav', 'webm'];

    /** @var int Most characters of one text to read aloud, the limit of the OpenAI API. */
    public const MAX_INPUT = 4096;

    /** @var int Seconds the worker may take to list its models. */
    private const CHECK_TIMEOUT = 10;

    /** @var int Largest answer read. */
    private const MAX_RESPONSE_BYTES = 20 * 1024 * 1024;

    /** @var int Largest sound read. */
    private const MAX_AUDIO_BYTES = 50 * 1024 * 1024;

    /** @var string Base address without trailing slash. */
    private readonly string $url;

    /**
     * Constructor.
     *
     * @param string $url Base address, usually ending in /v1.
     * @param string $model Speech recognition model, empty when the worker does not listen.
     * @param string $apikey Bearer token, empty for none.
     * @param bool $allowremote Whether a non-private host is allowed.
     * @param int $timeout Seconds the worker may take for one file.
     * @param string $id Name in the usage log.
     * @param string $speechmodel Model that reads aloud, empty when the worker does not speak.
     * @param string $voices Voices, see parse_voices().
     */
    public function __construct(
        string $url,
        /** @var string Speech recognition model. */
        private readonly string $model,
        /** @var string API key. */
        private readonly string $apikey = '',
        /** @var bool Remote hosts allowed. */
        private readonly bool $allowremote = false,
        /** @var int Seconds for one file. */
        private readonly int $timeout = HOURSECS,
        /** @var string Name in the usage log. */
        private readonly string $id = 'media',
        /** @var string Model that reads aloud. */
        private readonly string $speechmodel = '',
        /** @var string Voices, one per line. */
        private readonly string $voices = '',
    ) {
        $this->url = rtrim(trim($url), '/');
    }

    #[\Override]
    public function get_id(): string {
        return $this->id;
    }

    #[\Override]
    public function get_model(string $purpose): string {
        return match ($purpose) {
            'transcribe' => $this->model,
            'speak' => $this->speechmodel,
            default => '',
        };
    }

    #[\Override]
    public function get_models(): array {
        $speech = $this->speechmodel === '' ? [] : [$this->speechmodel, ...array_column(self::parse_voices($this->voices), 1)];
        return array_values(array_unique(array_filter([$this->model, ...$speech], 'strlen')));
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
        $data = $this->request('GET', '/models', [], self::CHECK_TIMEOUT);
        if (!isset($data['data']) || !is_array($data['data'])) {
            throw new \moodle_exception('error:mediaresponse', 'local_privateai');
        }
        return array_values(array_filter(array_map(
            fn($model): string => is_array($model) ? (string)($model['id'] ?? '') : '',
            $data['data']
        ), 'strlen'));
    }

    #[\Override]
    public function supports(\stored_file $file): bool {
        return in_array(self::extension($file), self::EXTENSIONS, true);
    }

    #[\Override]
    public function transcribe(\stored_file $file, string $language = ''): array {
        if (!$this->supports($file)) {
            throw new \moodle_exception('error:mediatype', 'local_privateai', '', s(self::extension($file)));
        }
        $fields = ['model' => $this->model, 'response_format' => 'verbose_json', 'timestamp_granularities[]' => 'segment'];
        $language = self::language_code($language);
        if ($language !== '') {
            $fields['language'] = $language;
        }
        \core_php_time_limit::raise($this->timeout + MINSECS);
        return self::read_transcript($this->request('POST', '/audio/transcriptions', $fields, $this->timeout, $file));
    }

    #[\Override]
    public function speak(string $text, string $language = ''): array {
        $text = trim(fix_utf8($text));
        if ($text === '' || \core_text::strlen($text) > self::MAX_INPUT) {
            throw new \coding_exception('A text to read aloud has 1 to ' . self::MAX_INPUT . ' characters.');
        }
        $voices = self::parse_voices($this->voices);
        [$voice, $model] = $voices[self::language_code($language)] ?? $voices[''] ?? ['', ''];
        \core_php_time_limit::raise($this->timeout + MINSECS);
        $answer = $this->send('POST', '/audio/speech', ['model' => $model === '' ? $this->speechmodel : $model,
            'input' => $text, 'voice' => $voice, 'response_format' => 'mp3'], $this->timeout);
        return mp3::read(base::read_body($answer, self::MAX_AUDIO_BYTES))
            ?? throw new \moodle_exception('error:speechformat', 'local_privateai');
    }

    /**
     * Read the list of voices. Each line is "voice" for all languages without their own, "de = voice", or
     * "de = voice | model" when the voice needs another model.
     *
     * @param string $voices List.
     * @return array[] Voice and model (empty for the usual one) by language code, with an empty code for the usual voice.
     */
    public static function parse_voices(string $voices): array {
        $parsed = [];
        foreach (preg_split('/\R/', $voices, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            [$language, $voice] = str_contains($line, '=') ? explode('=', $line, 2) : ['', $line];
            [$name, $model] = array_map('trim', explode('|', $voice, 2) + [1 => '']);
            if ($name !== '') {
                $parsed[self::language_code($language)] = [$name, $model];
            }
        }
        return $parsed;
    }

    /**
     * Language code for the worker: "pt_br" and "de-AT" become "pt" and "de".
     *
     * @param string $language Moodle or browser language code.
     * @return string Empty when it is not a language code.
     */
    public static function language_code(string $language): string {
        $code = strtolower(preg_split('/[_-]/', trim($language))[0]);
        return preg_match('/^[a-z]{2,3}$/', $code) ? $code : '';
    }

    /**
     * Extension of a file in lower case.
     *
     * @param \stored_file $file File.
     * @return string
     */
    private static function extension(\stored_file $file): string {
        return strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
    }

    /**
     * Bring the answer of the worker into one form.
     *
     * @param array $data Decoded answer.
     * @return array Keys text, language, duration and segments.
     */
    private static function read_transcript(array $data): array {
        if (!isset($data['text']) && !isset($data['segments'])) {
            throw new \moodle_exception('error:mediaresponse', 'local_privateai');
        }
        $segments = [];
        foreach ((array)($data['segments'] ?? []) as $segment) {
            $text = is_array($segment) ? trim((string)($segment['text'] ?? '')) : '';
            if ($text !== '') {
                $start = max(0.0, round((float)($segment['start'] ?? 0), 3));
                $segments[] = ['start' => $start, 'end' => max($start, round((float)($segment['end'] ?? 0), 3)), 'text' => $text];
            }
        }
        $duration = max(0.0, (float)($data['duration'] ?? 0), $segments ? max(array_column($segments, 'end')) : 0.0);
        $text = trim((string)($data['text'] ?? implode(' ', array_column($segments, 'text'))));
        if (!$segments && $text !== '') {
            // Some workers return the text without times.
            $segments[] = ['start' => 0.0, 'end' => $duration, 'text' => $text];
        }
        return ['text' => $text, 'language' => (string)($data['language'] ?? ''), 'duration' => $duration,
            'segments' => $segments];
    }

    /**
     * Send a request that is answered with JSON.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array $fields Form fields.
     * @param int $timeout Seconds.
     * @param \stored_file|null $file File to send.
     * @return array Decoded answer.
     */
    private function request(string $method, string $path, array $fields, int $timeout, ?\stored_file $file = null): array {
        $answer = $this->send($method, $path, $fields, $timeout, $file);
        $data = json_decode(base::read_body($answer, self::MAX_RESPONSE_BYTES), true);
        if (!is_array($data)) {
            throw new \moodle_exception('error:mediaresponse', 'local_privateai');
        }
        return $data;
    }

    /**
     * Send a request to the worker: a form when there is a file, otherwise JSON.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array $fields Fields.
     * @param int $timeout Seconds.
     * @param \stored_file|null $file File to send.
     * @return StreamInterface Answer.
     */
    private function send(
        string $method,
        string $path,
        array $fields,
        int $timeout,
        ?\stored_file $file = null
    ): StreamInterface {
        $filename = $file ? 'media.' . self::extension($file) : '';
        $mock = transport::get_mock();
        if ($mock) {
            // The address is still checked, so tests cover the network guard.
            $this->allowremote ? base::host_of($this->url) : base::validate_local_endpoint($this->url);
            return $mock->handle($method, '/media' . $path, $file ? $fields + ['file' => $filename] : $fields)->getBody();
        }
        $headers = ['Accept' => $path === '/audio/speech' ? 'audio/mpeg, */*' : 'application/json'];
        if ($this->apikey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apikey;
        }
        $body = null;
        if ($file) {
            $parts = [];
            foreach ($fields as $name => $value) {
                $parts[] = ['name' => $name, 'contents' => (string)$value];
            }
            $parts[] = ['name' => 'file', 'filename' => $filename, 'contents' => $file->get_content_file_handle(),
                'headers' => ['Content-Type' => (string)$file->get_mimetype()]];
            $body = new MultipartStream($parts);
            $headers['Content-Type'] = 'multipart/form-data; boundary=' . $body->getBoundary();
        } else if ($fields) {
            $body = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $headers['Content-Type'] = 'application/json';
        }
        return base::guarded_request($method, $this->url . $path, $headers, $body, $timeout, $this->allowremote)->getBody();
    }
}
