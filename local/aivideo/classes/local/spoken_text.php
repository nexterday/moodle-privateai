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

namespace local_aivideo\local;

/**
 * Turns the text of a page into what a voice should say, in pieces the media worker can read.
 *
 * Left out is what makes no sense without seeing it: formulas, program code, players and forms. Pictures are replaced by their
 * description.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class spoken_text {
    /** @var int Characters of one piece, about a minute. */
    public const PIECE = 900;

    /** @var string What is not read aloud. */
    private const SKIPPED = '//script | //style | //template | //pre | //audio | //video | //iframe | //object | //svg | //math
        | //form | //button | //input | //select | //textarea
        | //*[@aria-hidden="true"] | //*[contains(@class, "filter-privateai")] | //*[contains(@class, "MathJax")]
        | //img[contains(@class, "texrender") or contains(@class, "icon") or contains(@class, "emoticon")]';

    /** @var string[] Elements that belong to the sentence around them. All others start a new one. */
    private const INLINE = ['a', 'abbr', 'b', 'bdi', 'bdo', 'cite', 'code', 'data', 'del', 'dfn', 'em', 'font', 'i', 'ins', 'kbd',
        'label', 'mark', 'nolink', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr'];

    /** @var string Formulas in the notation MathJax looks for. */
    private const FORMULA = '/\\\\\(.*?\\\\\)|\\\\\[.*?\\\\\]|\$\$.*?\$\$/su';

    /**
     * Cut a text into pieces.
     *
     * @param string $title Title, read first.
     * @param string $html Formatted text.
     * @return string[] Empty when there is nothing to read besides the title.
     */
    public static function pieces(string $title, string $html): array {
        $sentences = self::sentences($html);
        if (!$sentences) {
            return [];
        }
        $pieces = [];
        $piece = '';
        foreach ([self::closed(trim($title)), ...$sentences] as $sentence) {
            foreach (self::split($sentence) as $part) {
                if ($piece !== '' && \core_text::strlen($piece) + \core_text::strlen($part) >= self::PIECE) {
                    $pieces[] = $piece;
                    $piece = '';
                }
                $piece = ltrim($piece . ' ' . $part);
            }
        }
        return $piece === '' ? $pieces : [...$pieces, $piece];
    }

    /**
     * The sentences of a text.
     *
     * @param string $html Formatted text.
     * @return string[]
     */
    private static function sentences(string $html): array {
        $html = preg_replace(self::FORMULA, ' ', $html) ?? $html;
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><html><body>' . fix_utf8($html) . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        foreach (iterator_to_array((new \DOMXPath($document))->query(self::SKIPPED)) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $sentences = [];
        foreach (explode("\n", $body ? self::text_of($body) : '') as $block) {
            $block = trim(preg_replace('/\s+/u', ' ', $block) ?? '');
            if (preg_match('/[\p{L}\p{N}]/u', $block)) {
                // Languages without spaces after a full stop are cut there as well.
                $parts = preg_split('/(?<=[.!?…])\s+|(?<=[。！？])/u', self::closed($block), -1, PREG_SPLIT_NO_EMPTY);
                array_push($sentences, ...$parts);
            }
        }
        return $sentences;
    }

    /**
     * Text of an element. Every block is on a line of its own.
     *
     * @param \DOMNode $node Element.
     * @return string
     */
    private static function text_of(\DOMNode $node): string {
        $text = '';
        foreach ($node->childNodes as $child) {
            $name = strtolower($child->nodeName);
            $text .= match (true) {
                $child instanceof \DOMText => strtr($child->data, "\r\n", '  '),
                !$child instanceof \DOMElement => '',
                $name === 'img' => "\n" . strtr($child->getAttribute('alt'), "\r\n", '  ') . "\n",
                in_array($name, ['td', 'th'], true) => self::cell(self::text_of($child)),
                in_array($name, self::INLINE, true) => self::text_of($child),
                default => "\n" . self::text_of($child) . "\n",
            };
        }
        return $text;
    }

    /**
     * A cell of a table: the voice pauses after it.
     *
     * @param string $text Text of the cell.
     * @return string
     */
    private static function cell(string $text): string {
        $text = trim($text);
        return $text === '' || preg_match('/[\p{Po}]$/u', $text) ? $text . ' ' : $text . ', ';
    }

    /**
     * End headings and list items like a sentence, so the voice pauses.
     *
     * @param string $text Text.
     * @return string
     */
    private static function closed(string $text): string {
        $text = rtrim($text, ', ');
        return $text === '' || preg_match('/[.!?…:;。！？][\p{Pe}\p{Pf}"\']*$/u', $text) ? $text : $text . '.';
    }

    /**
     * Cut a very long sentence between words, or anywhere when it has no spaces.
     *
     * @param string $sentence Sentence.
     * @return string[]
     */
    private static function split(string $sentence): array {
        if (\core_text::strlen($sentence) <= self::PIECE) {
            return $sentence === '' ? [] : [$sentence];
        }
        $parts = [''];
        foreach (explode(' ', $sentence) as $word) {
            foreach (mb_str_split($word, self::PIECE) as $chunk) {
                $last = array_key_last($parts);
                if (\core_text::strlen($parts[$last]) + \core_text::strlen($chunk) < self::PIECE) {
                    $parts[$last] = ltrim($parts[$last] . ' ' . $chunk);
                } else {
                    $parts[] = $chunk;
                }
            }
        }
        return array_values(array_filter($parts, 'strlen'));
    }
}
