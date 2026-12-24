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

/**
 * Contract for inference backends (the built-in Ollama server and additional connections).
 *
 * Messages use one neutral shape, which each backend converts to its wire format:
 * - ['role' => 'system'|'user'|'assistant', 'content' => string, 'images' => string[] (base64, optional)]
 * - ['role' => 'assistant', 'content' => '', 'tool_calls' => [['id' => string, 'name' => string, 'arguments' => array]]]
 * - ['role' => 'tool', 'tool_call_id' => string, 'name' => string, 'content' => string]
 *
 * Results of chat() and chat_stream() have the keys content, tool_calls (same shape as above), model,
 * prompttokens, completiontokens and finishreason.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface backend_interface {
    /**
     * Stable identifier, used in content hashes so vectors from different backends never mix.
     *
     * @return string
     */
    public function get_id(): string;

    /**
     * Model configured for a purpose.
     *
     * @param string $purpose chat, embed or vision.
     * @return string Model name, empty when not configured.
     */
    public function get_model(string $purpose): string;

    /**
     * Whether the endpoint is a local or private address.
     *
     * @return bool
     */
    public function is_local(): bool;

    /**
     * Installed or offered models.
     *
     * @return string[]
     */
    public function list_models(): array;

    /**
     * Round trip time in milliseconds.
     *
     * @return float
     */
    public function ping(): float;

    /**
     * Embed texts.
     *
     * @param string[] $texts Texts.
     * @param string|null $model Model, defaults to the embed model.
     * @return array<int, float[]>
     */
    public function embed(array $texts, ?string $model = null): array;

    /**
     * Chat completion.
     *
     * @param array $messages Messages.
     * @param array $options Keys: model, tools, format (JSON schema array or "json"), temperature,
     *                       longtext (make room for a long prompt, where the server allows it per request).
     * @return array
     */
    public function chat(array $messages, array $options = []): array;

    /**
     * Streaming chat completion.
     *
     * @param array $messages Messages.
     * @param callable $ontoken Receives each content fragment.
     * @param array $options See chat().
     * @return array
     */
    public function chat_stream(array $messages, callable $ontoken, array $options = []): array;
}
