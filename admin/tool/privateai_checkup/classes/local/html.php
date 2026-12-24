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

namespace tool_privateai_checkup\local;

/**
 * Reads and changes single tags of a text and leaves everything else as it is.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class html {
    /** @var string An opening tag. Its values can hold a sign for the end of a tag. */
    private const TAG = '~<%s\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i';

    /**
     * Opening tags of one kind.
     *
     * @param string $html Text.
     * @param string $name Name of the tag, as a regular expression.
     * @return string[]
     */
    public static function tags(string $html, string $name): array {
        preg_match_all(sprintf(self::TAG, $name), $html, $matches);
        return $matches[0];
    }

    /**
     * Value of an attribute.
     *
     * @param string $tag Opening tag.
     * @param string $name Attribute.
     * @return string|null Null when the tag does not have it.
     */
    public static function attribute(string $tag, string $name): ?string {
        foreach (self::attributes($tag) as $found) {
            if (strcasecmp($found[1], $name) === 0) {
                return html_entity_decode($found[2] ?? '', ENT_QUOTES | ENT_HTML5);
            }
        }
        return null;
    }

    /**
     * Change attributes of a tag.
     *
     * @param string $tag Opening tag.
     * @param array $values New values by name. Null takes the attribute away.
     * @return string
     */
    public static function change(string $tag, array $values): string {
        foreach (array_reverse(self::attributes($tag, PREG_OFFSET_CAPTURE)) as $found) {
            if (array_key_exists(strtolower($found[1][0]), $values)) {
                $tag = substr($tag, 0, $found[0][1]) . substr($tag, $found[0][1] + strlen($found[0][0]));
            }
        }
        $new = '';
        foreach ($values as $name => $value) {
            $new .= $value === null ? '' : " $name=\"" . s($value) . '"';
        }
        return preg_replace_callback('~^<\w+~', static fn(array $match): string => $match[0] . $new, $tag);
    }

    /**
     * Change the opening tags of one kind.
     *
     * @param string $html Text.
     * @param string $name Name of the tag.
     * @param callable $change Gets a tag and returns the new one.
     * @return string
     */
    public static function replace(string $html, string $name, callable $change): string {
        $pattern = sprintf(self::TAG, $name);
        return preg_replace_callback($pattern, static fn(array $match): string => $change($match[0]), $html) ?? $html;
    }

    /**
     * The words of a piece of HTML.
     *
     * @param string $html Text.
     * @return string
     */
    public static function words(string $html): string {
        $text = strip_tags(preg_replace('~<(?:br|/p|/div|/li|/h\d|/td|/th)\b[^>]*>~i', ' ', $html));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
        return trim(preg_replace('~[\s\x{a0}]+~u', ' ', $text) ?? '');
    }

    /**
     * Attributes of a tag.
     *
     * @param string $tag Opening tag.
     * @param int $flags Flags of preg_match_all().
     * @return array[] Matches: the attribute with the space before it, its name and its value.
     */
    private static function attributes(string $tag, int $flags = 0): array {
        $pattern = '~\s+([a-z][\w:.-]*)(?:\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~i';
        // Names inside a value are no attributes, so the values are read along with them.
        preg_match_all($pattern, $tag, $matches, PREG_SET_ORDER | $flags);
        return $matches;
    }
}
