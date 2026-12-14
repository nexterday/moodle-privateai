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
 * Small shared helpers.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class helper {
    /**
     * The user to record as the actor of a change.
     *
     * Cron and CLI scripts run as the admin account, so they are recorded as 0 (automatic) instead of a person.
     * PHPUnit runs as CLI too, but tests need real user ids.
     *
     * @return int
     */
    public static function actor(): int {
        global $USER;
        $cli = CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST);
        return (isloggedin() && !isguestuser() && !$cli) ? (int)$USER->id : 0;
    }

    /**
     * Collapse whitespace and strip tags from HTML.
     *
     * @param string $html Input HTML or text.
     * @return string
     */
    public static function plain_text(string $html): string {
        // Keep block boundaries as line breaks before stripping, so words from adjacent paragraphs do not merge.
        $html = preg_replace('~<(br|/p|/div|/li|/h[1-6]|/tr)\b[^>]*>~i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t\x{00A0}]+/u", ' ', $text) ?? $text;
        $text = preg_replace("/\n\s*\n+/", "\n\n", $text) ?? $text;
        return trim($text);
    }

    /**
     * Shorten text to a maximum length on a word boundary.
     *
     * @param string $text Text.
     * @param int $length Maximum length.
     * @return string
     */
    public static function shorten(string $text, int $length): string {
        return shorten_text($text, $length, true);
    }
}
