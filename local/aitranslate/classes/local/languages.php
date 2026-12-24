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
 * Languages a text can be translated into.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class languages {
    /** @var string[] Languages in which a speaker has checked a sample. All others carry a warning. */
    public const CHECKED = [];

    /** @var string[] Languages written from right to left, when their language pack is not installed. */
    private const RIGHT_TO_LEFT = ['ar', 'dv', 'fa', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi'];

    /**
     * All languages, those of this site first.
     *
     * @return string[] Names in the current language by code.
     */
    public static function menu(): array {
        $all = get_string_manager()->get_list_of_languages(null, 'iso6391');
        \core_collator::asort($all);
        $installed = [];
        foreach (array_keys(get_string_manager()->get_list_of_translations()) as $code) {
            $installed[self::tag($code)] = true;
        }
        return array_intersect_key($all, $installed) + $all;
    }

    /**
     * Two-letter code of a language of Moodle, for example de for de_ch.
     *
     * @param string $code Code.
     * @return string
     */
    public static function tag(string $code): string {
        return explode('_', $code)[0];
    }

    /**
     * Whether a text can be translated into a language.
     *
     * @param string $code Code.
     * @return bool
     */
    public static function exists(string $code): bool {
        return isset(get_string_manager()->get_list_of_languages('en', 'iso6391')[$code]);
    }

    /**
     * Name of a language.
     *
     * @param string $code Code.
     * @param string|null $lang Language of the name, null for the current one.
     * @return string
     */
    public static function name(string $code, ?string $lang = null): string {
        return get_string_manager()->get_list_of_languages($lang, 'iso6391')[$code] ?? $code;
    }

    /**
     * Name of a language in the language itself when its language pack is installed, so that its speakers find it.
     *
     * @param string $code Code.
     * @return string
     */
    public static function own_name(string $code): string {
        return self::is_installed($code) ? self::name($code, $code) : self::name($code);
    }

    /**
     * Direction of the writing.
     *
     * @param string $code Code.
     * @return string ltr or rtl.
     */
    public static function direction(string $code): string {
        return in_array($code, self::RIGHT_TO_LEFT, true) ? 'rtl' : 'ltr';
    }

    /**
     * Whether a language pack is installed.
     *
     * @param string $code Code.
     * @return bool
     */
    private static function is_installed(string $code): bool {
        return get_string_manager()->translation_exists($code, false);
    }
}
