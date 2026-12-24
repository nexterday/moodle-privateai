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
 * Decides which records of a repository become papers of the library.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class selection {
    /** @var string Reason: no description to answer from. */
    public const NODESCRIPTION = 'nodescription';

    /** @var string Reason: the description may not be used. */
    public const LICENCE = 'licence';

    /** @var string Reason: another topic, year or language. */
    public const OTHER = 'other';

    /** @var string[] Topics, lower case. */
    private readonly array $topics;

    /** @var string[] Two-letter language codes. */
    private readonly array $languages;

    /**
     * Constructor.
     *
     * @param array $rules Mapping of the connection: topics, yearfrom, yearto, languages, licences, licensedonly.
     */
    public function __construct(
        /** @var array Rules. */
        private readonly array $rules,
    ) {
        $this->topics = self::words(\core_text::strtolower((string)($rules['topics'] ?? '')));
        $this->languages = array_filter(array_map([parser::class, 'language'], self::words((string)($rules['languages'] ?? ''))));
    }

    /**
     * Why a record is left out.
     *
     * @param array $record Record, see parser::page().
     * @return string One of the reasons, or an empty string for a paper that belongs in the library.
     */
    public function reason(array $record): string {
        return match (true) {
            $record['title'] === '' || $record['description'] === '' => self::NODESCRIPTION,
            !empty($this->rules['licensedonly']) && !$this->allows($record['licence']) => self::LICENCE,
            !$this->fits($record) => self::OTHER,
            default => '',
        };
    }

    /**
     * Whether a licence is on the administrator's list.
     *
     * @param string $licence Licence.
     * @return bool
     */
    public function allows(string $licence): bool {
        return $licence !== '' && in_array($licence, (array)($this->rules['licences'] ?? []), true);
    }

    /**
     * Whether the paper itself may be read, not only its description.
     *
     * @param string $licence Licence.
     * @param string $fileurl Address of the PDF.
     * @return bool
     */
    public function wants_file(string $licence, string $fileurl): bool {
        return !empty($this->rules['papertext']) && $fileurl !== '' && $this->allows($licence);
    }

    /**
     * Whether year, language and topic fit.
     *
     * @param array $record Record.
     * @return bool
     */
    private function fits(array $record): bool {
        $from = (int)($this->rules['yearfrom'] ?? 0);
        $to = (int)($this->rules['yearto'] ?? 0);
        // A paper without a year or language does not fit a rule that asks for one.
        if (($from && $record['year'] < $from) || ($to && (!$record['year'] || $record['year'] > $to))) {
            return false;
        }
        if ($this->languages && !in_array($record['language'], $this->languages, true)) {
            return false;
        }
        if (!$this->topics) {
            return true;
        }
        $text = \core_text::strtolower($record['title'] . ' ' . $record['subjects'] . ' ' . $record['description']);
        return (bool)array_filter($this->topics, fn(string $topic): bool => str_contains($text, $topic));
    }

    /**
     * Split a list written with commas or line breaks.
     *
     * @param string $text List.
     * @return string[]
     */
    private static function words(string $text): array {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $text) ?: []), fn($word) => $word !== ''));
    }
}
