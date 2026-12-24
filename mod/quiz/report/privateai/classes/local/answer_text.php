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

namespace quiz_privateai\local;

/**
 * When two answers are the same.
 *
 * Only capitals, the number of spaces and a mark at the end are ignored. Everything inside an answer counts: a minus, a
 * decimal point, a missing "not". An answer that is not plain text, or too long to compare at a glance, never joins others.
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_text {
    /** @var int Longest answer that is compared. Longer texts are read one by one. */
    public const MOST_CHARACTERS = 300;

    /** @var string Tags without a meaning of their own. Attributes can hold one, such as a line through the text. */
    private const PLAIN_TAGS = '~<(?:p|br|div|span)(?: dir="(?:ltr|rtl)"| class="text_to_html")?\s*/?>|</(?:p|div|span)>~i';

    /**
     * Text of an answer that was written in an editor.
     *
     * @param string $answer Answer as stored.
     * @param int $format Its format.
     * @return string|null Null when it holds more than plain text, such as a raised digit or a picture.
     */
    public static function plain(string $answer, int $format): ?string {
        if ($format === (int)FORMAT_PLAIN) {
            return trim($answer);
        }
        $text = preg_replace(self::PLAIN_TAGS, "\n", $answer);
        if (preg_match('/<[a-z!\/]/i', $text)) {
            return null;
        }
        $text = str_replace("\u{a0}", ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim(preg_replace('/\s*\n\s*/u', "\n", $text));
    }

    /**
     * Key that the same answers share.
     *
     * @param string $text Text.
     * @param bool $matchcase Whether capitals count, because the question says so.
     * @return string
     */
    public static function key(string $text, bool $matchcase = false): string {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        // No exclamation mark, because 5! is not 5.
        $text = preg_replace('/[\s.,;:?…]+$/u', '', $text) ?: $text;
        // With digits, capitals can be units: 5 mW is not 5 MW.
        return $matchcase || preg_match('/\d/', $text) ? $text : \core_text::strtolower($text);
    }
}
