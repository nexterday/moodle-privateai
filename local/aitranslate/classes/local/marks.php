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
 * Text in which numbered marks stand for links, bold words, formulas, pictures and code.
 *
 * A mark like <1>words</1> holds words, <2/> stands for something nobody translates.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class marks {
    /** @var string Pattern of a mark. */
    public const PATTERN = '~<(/?)(\d{1,3})(/?)>~';

    /**
     * Whether a translation has the marks of its original.
     *
     * @param string $original Original.
     * @param string $translation Translation.
     * @return bool
     */
    public static function match(string $original, string $translation): bool {
        $marks = static function (string $text): array {
            preg_match_all(self::PATTERN, $text, $found);
            sort($found[0]);
            return $found[0];
        };
        return $marks($original) === $marks($translation);
    }

    /**
     * Put the parts of the original back into a translation. Words of a translation are only ever text, never markup. What an
     * original shows and a translation lost, such as a formula, comes at the end instead of being left out.
     *
     * @param \DOMDocument $dom Document.
     * @param string $text Text with marks.
     * @param \DOMNode[] $nodes Parts of the original by number.
     * @return \DOMDocumentFragment
     */
    public static function build(\DOMDocument $dom, string $text, array $nodes): \DOMDocumentFragment {
        $fragment = $dom->createDocumentFragment();
        $open = [[0, $fragment]];
        $used = [];
        $rest = 0;
        preg_match_all(self::PATTERN, $text, $marks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($marks as $mark) {
            [$whole, $offset] = $mark[0];
            $number = (int)$mark[2][0];
            self::append($dom, end($open)[1], substr($text, $rest, $offset - $rest));
            $rest = $offset + strlen($whole);
            if (!isset($nodes[$number])) {
                continue;
            }
            if ($mark[3][0] !== '') {
                if (!isset($used[$number])) {
                    end($open)[1]->appendChild($nodes[$number]->cloneNode(true));
                    $used[$number] = true;
                }
            } else if ($mark[1][0] === '') {
                if (!isset($used[$number]) && $nodes[$number] instanceof \DOMElement) {
                    $open[] = [$number, end($open)[1]->appendChild($nodes[$number]->cloneNode(false))];
                    $used[$number] = true;
                }
            } else if (count($open) > 1 && end($open)[0] === $number) {
                array_pop($open);
            }
        }
        self::append($dom, end($open)[1], substr($text, $rest));
        foreach (array_diff_key($nodes, $used) as $node) {
            // Links and bold words that are gone cannot be placed. The teacher is told.
            if (passages::is_solid($node)) {
                $fragment->appendChild($dom->createTextNode(' '));
                $fragment->appendChild($node->cloneNode(true));
            }
        }
        return $fragment;
    }

    /**
     * Add words.
     *
     * @param \DOMDocument $dom Document.
     * @param \DOMNode $parent Where to.
     * @param string $words Words.
     */
    private static function append(\DOMDocument $dom, \DOMNode $parent, string $words): void {
        if ($words !== '') {
            $parent->appendChild($dom->createTextNode($words));
        }
    }
}
