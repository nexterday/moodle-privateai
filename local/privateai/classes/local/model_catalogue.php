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

/**
 * Models that are known to work well, with what an administrator needs to choose one: purpose, size, memory, licence.
 *
 * Sizes are those of the default download of the Ollama library. The memory is what the whole server should have, so
 * that the model runs next to the system and Moodle.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_catalogue {
    /**
     * @var array[] Keys: purposes, size (MB), memory (GB of the server, 0 when a graphics card is needed), licence, tags
     *              (string keys "modeltag:..."), dims (vector size of search models).
     */
    public const MODELS = [
        'qwen2.5:1.5b' => ['purposes' => ['chat'], 'size' => 986, 'memory' => 8, 'licence' => 'Apache 2.0',
            'tags' => ['multilingual', 'fast']],
        'qwen2.5:3b' => ['purposes' => ['chat'], 'size' => 1900, 'memory' => 16, 'licence' => 'Qwen Research',
            'tags' => ['multilingual', 'noncommercial']],
        'llama3.2:3b' => ['purposes' => ['chat'], 'size' => 2000, 'memory' => 16, 'licence' => 'Llama 3.2 Community',
            'tags' => ['multilingual']],
        'phi4-mini' => ['purposes' => ['chat'], 'size' => 2500, 'memory' => 16, 'licence' => 'MIT',
            'tags' => ['maths']],
        'gemma3:4b' => ['purposes' => ['chat', 'vision'], 'size' => 3300, 'memory' => 16, 'licence' => 'Gemma',
            'tags' => ['multilingual']],
        'mistral:7b' => ['purposes' => ['chat'], 'size' => 4400, 'memory' => 32, 'licence' => 'Apache 2.0', 'tags' => []],
        'qwen2.5:7b' => ['purposes' => ['chat'], 'size' => 4700, 'memory' => 32, 'licence' => 'Apache 2.0',
            'tags' => ['multilingual']],
        'qwen2.5-coder:7b' => ['purposes' => ['chat'], 'size' => 4700, 'memory' => 32, 'licence' => 'Apache 2.0',
            'tags' => ['code']],
        'qwen2.5:14b' => ['purposes' => ['chat'], 'size' => 9000, 'memory' => 0, 'licence' => 'Apache 2.0',
            'tags' => ['multilingual']],
        'phi4' => ['purposes' => ['chat'], 'size' => 9100, 'memory' => 0, 'licence' => 'MIT', 'tags' => ['maths', 'code']],
        'all-minilm' => ['purposes' => ['embed'], 'size' => 46, 'memory' => 4, 'licence' => 'Apache 2.0',
            'tags' => ['english', 'fast'], 'dims' => 384],
        'nomic-embed-text' => ['purposes' => ['embed'], 'size' => 274, 'memory' => 4, 'licence' => 'Apache 2.0',
            'tags' => ['english', 'fast'], 'dims' => 768],
        'mxbai-embed-large' => ['purposes' => ['embed'], 'size' => 670, 'memory' => 8, 'licence' => 'Apache 2.0',
            'tags' => ['english'], 'dims' => 1024],
        'bge-m3' => ['purposes' => ['embed'], 'size' => 1200, 'memory' => 8, 'licence' => 'MIT',
            'tags' => ['multilingual'], 'dims' => 1024],
        'snowflake-arctic-embed2' => ['purposes' => ['embed'], 'size' => 1200, 'memory' => 8, 'licence' => 'Apache 2.0',
            'tags' => ['multilingual'], 'dims' => 1024],
        'moondream' => ['purposes' => ['vision'], 'size' => 1700, 'memory' => 16, 'licence' => 'Apache 2.0',
            'tags' => ['english', 'fast']],
        'granite3.2-vision' => ['purposes' => ['vision'], 'size' => 2400, 'memory' => 16, 'licence' => 'Apache 2.0',
            'tags' => ['documents']],
        'qwen2.5vl:7b' => ['purposes' => ['vision'], 'size' => 6000, 'memory' => 32, 'licence' => 'Apache 2.0',
            'tags' => ['documents', 'multilingual']],
    ];

    /**
     * What is known about a model.
     *
     * @param string $model Model, with or without ":latest".
     * @return array|null See MODELS.
     */
    public static function get(string $model): ?array {
        return self::MODELS[model_manager::short_name($model)] ?? null;
    }

    /**
     * Vector size of a search model.
     *
     * @param string $model Model.
     * @return int 0 when unknown.
     */
    public static function dims(string $model): int {
        return self::get($model)['dims'] ?? 0;
    }

    /**
     * What a model can be used for.
     *
     * @param string $model Model.
     * @param string $family Family reported by the server.
     * @return string[] Purposes. For unknown models a guess that leaves the choice to the administrator.
     */
    public static function purposes(string $model, string $family = ''): array {
        $known = self::get($model);
        if ($known) {
            return $known['purposes'];
        }
        $embeds = stripos($model, 'embed') !== false || stripos($family, 'bert') !== false;
        return $embeds ? ['embed'] : ['chat', 'vision'];
    }

    /**
     * Whether a model needs more memory than a server has.
     *
     * @param array $entry Entry of MODELS.
     * @param int $memory Memory of the server in GB, 0 when unknown.
     * @param bool $gpu Whether the server uses a graphics card.
     * @return bool
     */
    public static function is_too_large(array $entry, int $memory, bool $gpu): bool {
        if ($gpu || !$memory) {
            return false;
        }
        // The system keeps some memory for itself, so a 16 GB machine reports a little less.
        return !$entry['memory'] || $memory < $entry['memory'] * 7 / 8;
    }
}
