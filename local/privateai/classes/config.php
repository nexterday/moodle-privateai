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

/**
 * Typed access to the plugin settings.
 *
 * Every read goes through get_config(), which Moodle caches per request, so callers can use this freely.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class config {
    /** @var string Component name. */
    public const COMPONENT = 'local_privateai';

    /** @var string[] Built-in source toggles that are on by default. */
    public const PUBLIC_SOURCES = ['courses', 'pages', 'assignments', 'forums', 'files', 'books'];

    /** @var string[] Opt-in source toggles that index private data. */
    public const PRIVATE_SOURCES = ['hidden', 'grades'];

    /** @var string Start of a value that is encrypted. */
    private const ENCRYPTED = 'enc:';

    /** @var string Answers are not shown while they are written. */
    public const STREAM_OFF = 'off';

    /** @var string Answers arrive over one open connection. */
    public const STREAM_LIVE = 'live';

    /** @var string The browser asks for the text so far once per second. */
    public const STREAM_POLL = 'poll';

    /**
     * Read a raw setting.
     *
     * @param string $name Setting name.
     * @param mixed $default Value returned when the setting is not set.
     * @return mixed
     */
    public static function get(string $name, mixed $default = null): mixed {
        $value = get_config(self::COMPONENT, $name);
        return ($value === false || $value === null) ? $default : $value;
    }

    /**
     * Read a password that set_secret() stored.
     *
     * @param string $name Setting name.
     * @return string Empty when there is none, or it was encrypted with a key that this server does not have.
     */
    public static function get_secret(string $name): string {
        $value = (string)self::get($name, '');
        if (!str_starts_with($value, self::ENCRYPTED)) {
            // Set in config.php.
            return $value;
        }
        try {
            return \core\encryption::decrypt(substr($value, strlen(self::ENCRYPTED)));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Store a password so that it cannot be read in the database or its backups.
     *
     * @param string $name Setting name.
     * @param string $value Password.
     */
    public static function set_secret(string $name, string $value): void {
        set_config($name, $value === '' ? '' : self::ENCRYPTED . \core\encryption::encrypt($value), self::COMPONENT);
    }

    /**
     * Whether the whole suite is switched on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool)self::get('enabled', 0);
    }

    /**
     * The Ollama base URL without trailing slash.
     *
     * @return string
     */
    public static function endpoint(): string {
        return rtrim(trim((string)self::get('endpoint', 'http://127.0.0.1:11434')), '/');
    }

    /**
     * Model used for chat and generation.
     *
     * @return string
     */
    public static function chat_model(): string {
        return trim((string)self::get('chatmodel', 'qwen2.5:7b'));
    }

    /**
     * Model used for embeddings.
     *
     * @return string
     */
    public static function embed_model(): string {
        return trim((string)self::get('embedmodel', 'nomic-embed-text'));
    }

    /**
     * Model used for image description. Empty when vision is not configured.
     *
     * @return string
     */
    public static function vision_model(): string {
        return trim((string)self::get('visionmodel', ''));
    }

    /**
     * Embedding vector size, which must match the embedding model.
     *
     * @return int
     */
    public static function embedding_dims(): int {
        return max(1, (int)self::get('embeddingdims', 768));
    }

    /**
     * Refuse to change a setting that config.php fixes.
     *
     * @param string $name Setting.
     * @throws \moodle_exception When it is fixed.
     */
    public static function require_not_forced(string $name): void {
        global $CFG;
        if (array_key_exists($name, $CFG->forced_plugin_settings[self::COMPONENT] ?? [])) {
            throw new \moodle_exception('error:fixedinconfig', self::COMPONENT, '', $name);
        }
    }

    /**
     * Build of the search index that answers questions, see local\index_build.
     *
     * @return int
     */
    public static function generation(): int {
        return max(0, (int)self::get('activegeneration', 0));
    }

    /**
     * Request timeout for generation calls in seconds.
     *
     * @return int
     */
    public static function timeout(): int {
        return max(5, (int)self::get('timeout', 120));
    }

    /**
     * How answers reach the browser while they are written.
     *
     * @return string One of the STREAM constants.
     */
    public static function stream_mode(): string {
        if (!self::get('streaming', 1)) {
            return self::STREAM_OFF;
        }
        return self::get('streamtransport', self::STREAM_LIVE) === self::STREAM_POLL ? self::STREAM_POLL : self::STREAM_LIVE;
    }

    /**
     * Sampling temperature.
     *
     * @return float
     */
    public static function temperature(): float {
        return min(2.0, max(0.0, (float)self::get('temperature', 0.2)));
    }

    /**
     * Number of chunks given to the model as context.
     *
     * @return int
     */
    public static function context_chunks(): int {
        return min(20, max(1, (int)self::get('contextchunks', 6)));
    }

    /**
     * Number of earlier conversation turns sent with each question.
     *
     * @return int
     */
    public static function history_turns(): int {
        return min(20, max(0, (int)self::get('historyturns', 6)));
    }

    /**
     * Maximum questions per user per hour, 0 for unlimited.
     *
     * @return int
     */
    public static function rate_limit(): int {
        return max(0, (int)self::get('ratelimit', 60));
    }

    /**
     * Maximum question length in characters.
     *
     * @return int
     */
    public static function max_question_length(): int {
        return max(100, (int)self::get('maxquestionlength', 2000));
    }

    /**
     * Whether a source toggle is switched on.
     *
     * @param string $source Source key, see PUBLIC_SOURCES and PRIVATE_SOURCES.
     * @return bool
     */
    public static function source_enabled(string $source): bool {
        $default = in_array($source, self::PUBLIC_SOURCES, true) ? 1 : 0;
        return (bool)self::get('source_' . $source, $default);
    }

    /**
     * Course ids the indexer is limited to. Empty means all courses.
     *
     * @return int[]
     */
    public static function course_allowlist(): array {
        $raw = (string)self::get('course_ids', '');
        $ids = array_filter(array_map('intval', preg_split('/[\s,;]+/', $raw) ?: []));
        return array_values(array_unique($ids));
    }

    /**
     * Hostnames allowed to run heavy work. Empty means every node.
     *
     * @return string[]
     */
    public static function worker_nodes(): array {
        $raw = (string)self::get('allowed_worker_nodes', '');
        $nodes = array_filter(array_map(fn($n) => \core_text::strtolower(trim($n)), explode(',', $raw)));
        return array_values(array_unique($nodes));
    }

    /**
     * Whether a live agent tool is switched on.
     *
     * @param string $tool Tool name.
     * @return bool
     */
    public static function tool_enabled(string $tool): bool {
        return (bool)self::get('tool_' . $tool, 1);
    }

    /**
     * Days to keep conversation history, 0 for forever.
     *
     * @return int
     */
    public static function history_retention_days(): int {
        return max(0, (int)self::get('historyretention', 90));
    }

    /**
     * Storage backend: "moodle" or "external".
     *
     * @return string
     */
    public static function backend(): string {
        return self::get('backend', 'moodle') === 'external' ? 'external' : 'moodle';
    }

    /**
     * Maximum chunks scanned per query by the portable store.
     *
     * @return int
     */
    public static function scan_limit(): int {
        return min(100000, max(500, (int)self::get('scanlimit', 5000)));
    }
}
