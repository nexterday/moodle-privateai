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

namespace local_aitranslate\local;

/**
 * Captions in the WebVTT format.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class subtitles {
    /** @var string A line with the times of a caption. */
    private const TIMES = '~^\s*[\d:.]+\s+-->\s+[\d:.]+~';

    /** @var array[] Blocks of the file: head (lines before the words) and text. */
    private array $blocks = [];

    /**
     * Constructor.
     *
     * @param string $vtt Content of the file.
     */
    public function __construct(string $vtt) {
        foreach (preg_split('~\n{2,}~', trim(str_replace(["\r\n", "\r"], "\n", $vtt))) as $block) {
            $lines = explode("\n", $block);
            $at = array_key_first(preg_grep(self::TIMES, $lines));
            $words = $at === null ? '' : implode(' ', array_slice($lines, $at + 1));
            $this->blocks[] = [
                'head' => implode("\n", $at === null ? $lines : array_slice($lines, 0, $at + 1)),
                'text' => trim(html_entity_decode(strip_tags($words), ENT_QUOTES | ENT_HTML5)),
            ];
        }
    }

    /**
     * What is said.
     *
     * @return string[] Texts by hash.
     */
    public function texts(): array {
        $texts = [];
        foreach ($this->blocks as $block) {
            if (preg_match('~\p{L}~u', $block['text'])) {
                $texts[passages::hash($block['text'])] = $block['text'];
            }
        }
        return $texts;
    }

    /**
     * The file with other words.
     *
     * @param string[] $translations Translations by hash. The others stay in the original.
     * @return string
     */
    public function render(array $translations): string {
        $blocks = array_map(static function (array $block) use ($translations): string {
            $text = ($translations[passages::hash($block['text'])] ?? '') ?: $block['text'];
            $safe = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], preg_replace('~\s+~u', ' ', $text));
            return $block['head'] . ($safe === '' ? '' : "\n" . $safe);
        }, $this->blocks);
        return implode("\n\n", $blocks) . "\n";
    }
}
