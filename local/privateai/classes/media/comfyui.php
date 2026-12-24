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

use local_privateai\backend\base;
use local_privateai\local\transport;
use local_privateai\server_exception;
use Psr\Http\Message\ResponseInterface;

/**
 * ComfyUI, a server for picture and video models. It films short clips with one of a few open models.
 *
 * The workflows are part of this class, so nobody has to export or edit one: the administrator chooses a model, and the health
 * check names the files that are missing. ComfyUI gets a description of the clip and nothing about people or the course.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class comfyui implements clip_interface {
    /**
     * Models that can be chosen: the files ComfyUI needs (by the node that loads them), and the size, number and speed of
     * the pictures each of them was trained for.
     */
    public const PRESETS = [
        'wan21' => [
            'files' => [
                'UNETLoader' => 'wan2.1_t2v_1.3B_fp16.safetensors',
                'CLIPLoader' => 'umt5_xxl_fp8_e4m3fn_scaled.safetensors',
                'VAELoader' => 'wan_2.1_vae.safetensors',
            ],
            'width' => 832, 'height' => 480, 'frames' => 81, 'fps' => 16, 'steps' => 30, 'cfg' => 6.0,
        ],
        'wan22' => [
            'files' => [
                'UNETLoader' => 'wan2.2_ti2v_5B_fp16.safetensors',
                'CLIPLoader' => 'umt5_xxl_fp8_e4m3fn_scaled.safetensors',
                'VAELoader' => 'wan2.2_vae.safetensors',
            ],
            'width' => 1280, 'height' => 704, 'frames' => 121, 'fps' => 24, 'steps' => 20, 'cfg' => 5.0,
        ],
        'ltxv' => [
            'files' => [
                'CheckpointLoaderSimple' => 'ltx-video-2b-v0.9.5.safetensors',
                'CLIPLoader' => 't5xxl_fp16.safetensors',
            ],
            'width' => 768, 'height' => 512, 'frames' => 121, 'fps' => 24, 'steps' => 30, 'cfg' => 3.0,
        ],
    ];

    /** @var string The model used unless the connection names another one. It needs the least memory. */
    public const DEFAULT_PRESET = 'wan21';

    /** @var string[] Input that holds the file name, by the node that loads the file. */
    private const FILE_INPUTS = ['UNETLoader' => 'unet_name', 'CLIPLoader' => 'clip_name', 'VAELoader' => 'vae_name',
        'CheckpointLoaderSimple' => 'ckpt_name'];

    /** @var string What clips must not show. Video models draw letters that cannot be read. */
    private const NEGATIVE = 'text, letters, numbers, subtitles, watermark, logo, low quality, blurry, distorted, deformed, '
        . 'extra fingers, flickering, still picture';

    /** @var string Node that saves the clip. */
    private const SAVE_NODE = 'save';

    /** @var int Seconds the server may take for a short answer. */
    private const SHORT_TIMEOUT = 15;

    /** @var int Seconds for fetching a clip. */
    private const TRANSFER_TIMEOUT = 5 * MINSECS;

    /** @var int Largest answer read. */
    private const MAX_RESPONSE_BYTES = 4 * 1024 * 1024;

    /** @var string Base address without trailing slash. */
    private readonly string $url;

    /** @var array Chosen model, see PRESETS. */
    private readonly array $preset;

    /**
     * Constructor.
     *
     * @param string $url Base address.
     * @param string $preset Key of PRESETS.
     * @param string $apikey Bearer token for a web server in front of ComfyUI, empty for none.
     * @param bool $allowremote Whether a non-private host is allowed.
     * @param string $id Name in the usage log.
     */
    public function __construct(
        string $url,
        string $preset = self::DEFAULT_PRESET,
        /** @var string API key. */
        private readonly string $apikey = '',
        /** @var bool Remote hosts allowed. */
        private readonly bool $allowremote = false,
        /** @var string Name in the usage log. */
        private readonly string $id = 'media',
    ) {
        $this->url = rtrim(trim($url), '/');
        $this->preset = self::PRESETS[$preset] ?? self::PRESETS[self::DEFAULT_PRESET];
    }

    #[\Override]
    public function get_id(): string {
        return $this->id;
    }

    #[\Override]
    public function get_model(string $purpose): string {
        return $purpose === 'clip' ? $this->get_models()[0] : '';
    }

    #[\Override]
    public function get_models(): array {
        return array_values($this->preset['files']);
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
    public function get_seconds(): float {
        return round($this->preset['frames'] / $this->preset['fps'], 2);
    }

    #[\Override]
    public function list_models(): array {
        $models = [];
        foreach (array_keys($this->preset['files']) as $node) {
            $input = $this->node($node)['input']['required'][self::FILE_INPUTS[$node]] ?? [];
            // Older versions list the choices themselves, newer ones under "options".
            $names = is_array($input[0] ?? null) ? $input[0] : ($input[1]['options'] ?? []);
            array_push($models, ...array_filter((array)$names, 'is_string'));
        }
        // An old ComfyUI has the models but cannot save a video.
        foreach (array_unique(array_column($this->workflow(''), 'class_type')) as $node) {
            if (!isset($this->preset['files'][$node])) {
                $this->node($node);
            }
        }
        return array_values(array_unique($models));
    }

    #[\Override]
    public function submit(string $prompt): string {
        $data = self::decode($this->require_ok($this->send('POST', '/prompt', ['prompt' => $this->workflow($prompt)])));
        $id = $data['prompt_id'] ?? null;
        if (!is_string($id) || !self::is_id($id)) {
            throw new \moodle_exception('error:clipresponse', 'local_privateai');
        }
        return $id;
    }

    #[\Override]
    public function state(string $id): array {
        $state = static fn(string $status, int $progress = 0, string $error = ''): array =>
            ['status' => $status, 'progress' => $progress, 'error' => $error];
        $entry = $this->history($id);
        if (!$entry) {
            $queue = $this->queue();
            if (in_array($id, $queue['running'], true)) {
                return $state(self::WORKING, 50);
            }
            if (in_array($id, $queue['pending'], true)) {
                return $state(self::QUEUED);
            }
            // It may have finished between the two questions.
            $entry = $this->history($id);
        }
        if (!$entry) {
            return $state(self::GONE);
        }
        return self::output($entry) ? $state(self::DONE, 100) : $state(self::FAILED, 0, self::reason($entry));
    }

    #[\Override]
    public function fetch(string $id): string {
        \core_php_time_limit::raise(self::TRANSFER_TIMEOUT + MINSECS);
        $file = self::output($this->history($id)) ?? throw new \moodle_exception('error:clipresponse', 'local_privateai');
        $path = '/view?' . http_build_query($file, '', '&');
        $answer = $this->require_ok($this->send('GET', $path, null, self::TRANSFER_TIMEOUT, true));
        return download::mp4($answer->getBody(), 'error:clipresponse');
    }

    #[\Override]
    public function remove(string $id): void {
        self::require_id($id);
        // Older versions stop whatever is running, so only ask when it is this clip.
        if (in_array($id, $this->queue()['running'], true)) {
            $this->require_ok($this->send('POST', '/interrupt', ['prompt_id' => $id]));
        }
        foreach (['/queue', '/history'] as $path) {
            $this->require_ok($this->send('POST', $path, ['delete' => [$id]]));
        }
    }

    /**
     * What ComfyUI knows about a node.
     *
     * @param string $name Name of the node.
     * @return array
     * @throws \moodle_exception When this version does not have it.
     */
    private function node(string $name): array {
        $node = self::decode($this->require_ok($this->send('GET', '/object_info/' . $name)))[$name] ?? null;
        return is_array($node) ? $node : throw new \moodle_exception('error:clipversion', 'local_privateai', '', $name);
    }

    /**
     * What ComfyUI remembers about a clip that ended.
     *
     * @param string $id Id.
     * @return array Empty when it does not know the clip or has not finished it.
     */
    private function history(string $id): array {
        self::require_id($id);
        $entry = self::decode($this->require_ok($this->send('GET', '/history/' . $id)))[$id] ?? [];
        return is_array($entry) ? $entry : [];
    }

    /**
     * The clips ComfyUI is working on and those that wait.
     *
     * @return array[] Keys running and pending, each with a list of ids.
     */
    private function queue(): array {
        $data = self::decode($this->require_ok($this->send('GET', '/queue')));
        return ['running' => array_column((array)($data['queue_running'] ?? []), 1),
            'pending' => array_column((array)($data['queue_pending'] ?? []), 1)];
    }

    /**
     * The file a finished clip was saved in.
     *
     * @param array $entry Entry of the history.
     * @return string[]|null Keys filename, subfolder and type.
     */
    private static function output(array $entry): ?array {
        $file = $entry['outputs'][self::SAVE_NODE]['images'][0] ?? null;
        if (!is_array($file) || !is_string($file['filename'] ?? null)) {
            return null;
        }
        return ['filename' => $file['filename'], 'subfolder' => (string)($file['subfolder'] ?? ''),
            'type' => (string)($file['type'] ?? 'output')];
    }

    /**
     * Why a clip failed.
     *
     * @param array $entry Entry of the history.
     * @return string Technical text.
     */
    private static function reason(array $entry): string {
        foreach ((array)($entry['status']['messages'] ?? []) as $message) {
            if (($message[0] ?? '') === 'execution_error') {
                return shorten_text(clean_param((string)($message[1]['exception_message'] ?? ''), PARAM_TEXT), 500);
            }
        }
        return '';
    }

    /**
     * The workflow for a clip in the format of the ComfyUI interface. Links to other nodes are pairs of node and output.
     *
     * @param string $prompt What the clip shows.
     * @return array[]
     */
    private function workflow(string $prompt): array {
        $islatent = isset($this->preset['files']['CheckpointLoaderSimple']);
        $nodes = $islatent ? $this->ltxv_nodes() : $this->wan_nodes();
        return $nodes + [
            'positive' => self::make_node('CLIPTextEncode', ['text' => $prompt, 'clip' => ['clip', 0]]),
            'negative' => self::make_node('CLIPTextEncode', ['text' => self::NEGATIVE, 'clip' => ['clip', 0]]),
            'decode' => self::make_node('VAEDecode', ['samples' => ['sample', 0], 'vae' => $islatent ? ['model', 2] : ['vae', 0]]),
            'video' => self::make_node('CreateVideo', ['images' => ['decode', 0], 'fps' => $this->preset['fps']]),
            // The codec moved below the format in newer versions. Each version ignores the input it does not know.
            self::SAVE_NODE => self::make_node('SaveVideo', ['video' => ['video', 0], 'filename_prefix' => 'privateai/clip',
                'format' => 'mp4', 'codec' => 'auto', 'format.codec' => 'auto']),
        ];
    }

    /**
     * The nodes that differ for Wan models.
     *
     * @return array[]
     */
    private function wan_nodes(): array {
        $size = ['width' => $this->preset['width'], 'height' => $this->preset['height'], 'length' => $this->preset['frames'],
            'batch_size' => 1];
        $isnew = $this->preset === self::PRESETS['wan22'];
        return [
            'model' => self::make_node('UNETLoader', $this->file('UNETLoader') + ['weight_dtype' => 'default']),
            'clip' => self::make_node('CLIPLoader', $this->file('CLIPLoader') + ['type' => 'wan', 'device' => 'default']),
            'vae' => self::make_node('VAELoader', $this->file('VAELoader')),
            'shift' => self::make_node('ModelSamplingSD3', ['model' => ['model', 0], 'shift' => 8.0]),
            'latent' => $isnew ? self::make_node('Wan22ImageToVideoLatent', ['vae' => ['vae', 0]] + $size)
                : self::make_node('EmptyHunyuanLatentVideo', $size),
            'sample' => self::make_node('KSampler', ['model' => ['shift', 0], 'seed' => self::seed(),
                'steps' => $this->preset['steps'], 'cfg' => $this->preset['cfg'], 'sampler_name' => 'uni_pc',
                'scheduler' => 'simple', 'positive' => ['positive', 0], 'negative' => ['negative', 0],
                'latent_image' => ['latent', 0], 'denoise' => 1.0]),
        ];
    }

    /**
     * The nodes that differ for LTX-Video.
     *
     * @return array[]
     */
    private function ltxv_nodes(): array {
        return [
            'model' => self::make_node('CheckpointLoaderSimple', $this->file('CheckpointLoaderSimple')),
            'clip' => self::make_node('CLIPLoader', $this->file('CLIPLoader') + ['type' => 'ltxv', 'device' => 'default']),
            'latent' => self::make_node('EmptyLTXVLatentVideo', ['width' => $this->preset['width'],
                'height' => $this->preset['height'], 'length' => $this->preset['frames'], 'batch_size' => 1]),
            'condition' => self::make_node('LTXVConditioning', ['positive' => ['positive', 0], 'negative' => ['negative', 0],
                'frame_rate' => (float)$this->preset['fps']]),
            'sigmas' => self::make_node('LTXVScheduler', ['steps' => $this->preset['steps'], 'max_shift' => 2.05,
                'base_shift' => 0.95, 'stretch' => true, 'terminal' => 0.1, 'latent' => ['latent', 0]]),
            'sampler' => self::make_node('KSamplerSelect', ['sampler_name' => 'euler']),
            'sample' => self::make_node('SamplerCustom', ['model' => ['model', 0], 'add_noise' => true,
                'noise_seed' => self::seed(), 'cfg' => $this->preset['cfg'], 'positive' => ['condition', 0],
                'negative' => ['condition', 1], 'sampler' => ['sampler', 0], 'sigmas' => ['sigmas', 0],
                'latent_image' => ['latent', 0]]),
        ];
    }

    /**
     * A node of a workflow.
     *
     * @param string $type Type.
     * @param array $inputs Inputs.
     * @return array
     */
    private static function make_node(string $type, array $inputs): array {
        return ['class_type' => $type, 'inputs' => $inputs];
    }

    /**
     * The input that names the file a node loads.
     *
     * @param string $node Node.
     * @return string[]
     */
    private function file(string $node): array {
        return [self::FILE_INPUTS[$node] => $this->preset['files'][$node]];
    }

    /**
     * A number that makes every clip different. ComfyUI does not repeat work it has done before.
     *
     * @return int
     */
    private static function seed(): int {
        return random_int(0, 2 ** 53 - 1);
    }

    /**
     * Whether a text can be the id of a clip. It becomes part of an address.
     *
     * @param string $id Text.
     * @return bool
     */
    private static function is_id(string $id): bool {
        return (bool)preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $id);
    }

    /**
     * Refuse anything that is not the id of a clip.
     *
     * @param string $id Id.
     */
    private static function require_id(string $id): void {
        if (!self::is_id($id)) {
            throw new \coding_exception('Not the id of a clip.');
        }
    }

    /**
     * Read an answer in JSON.
     *
     * @param ResponseInterface $answer Answer.
     * @return array
     */
    private static function decode(ResponseInterface $answer): array {
        $data = json_decode(base::read_body($answer->getBody(), self::MAX_RESPONSE_BYTES), true);
        return is_array($data) ? $data : throw new \moodle_exception('error:clipresponse', 'local_privateai');
    }

    /**
     * Turn an answer that is not a success into an error. The reason ComfyUI gives is kept for administrators.
     *
     * @param ResponseInterface $answer Answer.
     * @return ResponseInterface The same answer.
     */
    private function require_ok(ResponseInterface $answer): ResponseInterface {
        $status = $answer->getStatusCode();
        if ($status >= 200 && $status < 300) {
            return $answer;
        }
        $error = json_decode(base::read_body($answer->getBody(), 64 * 1024), true)['error'] ?? '';
        $reason = is_array($error) ? ($error['message'] ?? '') : $error;
        $reason = is_string($reason) && $reason !== '' ? ': ' . shorten_text($reason, 300) : '';
        throw new server_exception('cliprefused', "HTTP $status$reason");
    }

    /**
     * Send a request to ComfyUI.
     *
     * @param string $method HTTP method.
     * @param string $path Path below the base address.
     * @param array|null $data Data, sent as JSON.
     * @param int $timeout Seconds.
     * @param bool $stream Whether to read the answer piece by piece.
     * @return ResponseInterface
     */
    private function send(
        string $method,
        string $path,
        ?array $data = null,
        int $timeout = self::SHORT_TIMEOUT,
        bool $stream = false
    ): ResponseInterface {
        $mock = transport::get_mock();
        if ($mock) {
            // The address is still checked, so tests cover the network guard.
            $this->allowremote ? base::host_of($this->url) : base::validate_local_endpoint($this->url);
            return $mock->handle($method, '/clip' . $path, $data);
        }
        $headers = ['Accept' => $stream ? 'video/mp4' : 'application/json'];
        if ($this->apikey !== '') {
            $headers['Authorization'] = 'Bearer ' . $this->apikey;
        }
        $body = null;
        if ($data !== null) {
            $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $headers['Content-Type'] = 'application/json';
        }
        return base::guarded_send($method, $this->url . $path, $headers, $body, $timeout, $this->allowremote, $stream);
    }
}
