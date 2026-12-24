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

namespace qbank_privateai\local;

/**
 * Reads texts and lists of an answer. What was not agreed is left out.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text {
    /**
     * Plain text of limited length.
     *
     * @param mixed $value Text.
     * @param int $limit Most characters.
     * @return string Empty when it is no text.
     */
    public static function clean(mixed $value, int $limit = 2000): string {
        return is_string($value) ? trim(\core_text::substr(trim(fix_utf8($value)), 0, $limit)) : '';
    }

    /**
     * Usable texts of a list.
     *
     * @param mixed $values Texts.
     * @param int $limit Most characters of one text.
     * @return string[]
     */
    public static function clean_list(mixed $values, int $limit = 500): array {
        $texts = array_map(static fn(mixed $value): string => self::clean($value, $limit), is_array($values) ? $values : []);
        return array_values(array_filter($texts, static fn(string $text): bool => $text !== ''));
    }

    /**
     * Plain text as HTML for an editor field of a question.
     *
     * @param string $text Text.
     * @return array Keys text and format.
     */
    public static function editor(string $text): array {
        return ['text' => $text === '' ? '' : '<p>' . nl2br(s($text), false) . '</p>', 'format' => FORMAT_HTML];
    }

    /**
     * Entries of a list that have fields.
     *
     * @param mixed $values List.
     * @return array[]
     */
    public static function rows(mixed $values): array {
        return array_values(array_filter(is_array($values) ? $values : [], 'is_array'));
    }
}
