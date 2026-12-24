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

namespace mod_aisimulator\local;

/**
 * Turns what people type and models write into usable text.
 *
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text {
    /**
     * Plain text of limited length, with at most one empty line in a row.
     *
     * @param mixed $value Text.
     * @param int $limit Most characters.
     * @return string Empty when it is no text.
     */
    public static function clean(mixed $value, int $limit): string {
        if (!is_string($value)) {
            return '';
        }
        $value = str_replace(["\r\n", "\r"], "\n", fix_utf8($value));
        $value = preg_replace(['/[^\P{Cc}\n\t]+/u', '/[ \t]+\n/u', '/\n{3,}/u'], ['', "\n", "\n\n"], $value) ?? '';
        return trim(\core_text::substr(trim($value), 0, $limit));
    }
}
