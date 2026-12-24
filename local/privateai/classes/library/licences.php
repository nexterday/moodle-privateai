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

namespace local_privateai\library;

/**
 * Recognises the licence of a paper from the rights statements in its record.
 *
 * Repositories write licences as addresses, short names or full names. "Open access" alone says who may read a paper, not
 * how it may be used, so it counts as no licence.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class licences {
    /** @var string[] Licences an administrator can allow. */
    public const CODES = ['cc0', 'by', 'by-sa', 'by-nc', 'by-nc-sa', 'by-nd', 'by-nc-nd', 'inc-nc'];

    /** @var string[] Allowed at first: free for every use, also in a school that charges fees. */
    public const DEFAULTS = ['cc0', 'by', 'by-sa'];

    /**
     * Licence of a record.
     *
     * @param string[] $statements Rights statements.
     * @return string One of CODES, or an empty string when none is stated, known or clear.
     */
    public static function code(array $statements): string {
        $codes = array_unique(array_filter(array_map([self::class, 'read'], $statements)));
        // Statements that contradict each other allow nothing.
        return count($codes) === 1 ? reset($codes) : '';
    }

    /**
     * Name of a licence for people.
     *
     * @param string $code Licence, empty for none.
     * @return string
     */
    public static function label(string $code): string {
        return get_string('licence:' . (in_array($code, self::CODES, true) ? $code : 'none'), 'local_privateai');
    }

    /**
     * All licences for a form.
     *
     * @return string[] Names by code.
     */
    public static function options(): array {
        return array_combine(self::CODES, array_map([self::class, 'label'], self::CODES));
    }

    /**
     * Licence in one statement.
     *
     * @param string $statement Statement.
     * @return string One of CODES or an empty string.
     */
    private static function read(string $statement): string {
        $text = strtolower(trim($statement));
        if (preg_match('~creativecommons\.org/publicdomain/|^cc[ -]?0\b|public domain dedication~', $text)) {
            return 'cc0';
        }
        if (
            preg_match('~creativecommons\.org/licen[cs]es/([a-z-]+)~', $text, $m)
                || preg_match('~^cc[ -](by(?:-(?:nc|sa|nd))*)\b~', $text, $m)
        ) {
            return in_array($m[1], self::CODES, true) ? $m[1] : '';
        }
        if (str_starts_with($text, 'creative commons attribution')) {
            $parts = ['nc' => 'noncommercial', 'sa' => 'sharealike', 'nd' => 'noderiv'];
            $plain = str_replace(['-', ' '], '', $text);
            $code = implode('-', array_merge(['by'], array_keys(array_filter($parts, fn($p) => str_contains($plain, $p)))));
            return in_array($code, self::CODES, true) ? $code : '';
        }
        $inc = preg_match('~rightsstatements\.org/(?:page|vocab)/inc-nc/|^in copyright ?- ?non-commercial use permitted~', $text);
        return $inc ? 'inc-nc' : '';
    }
}
