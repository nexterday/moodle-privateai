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

namespace tool_privateai_checkup\local\check;

use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;
use tool_privateai_checkup\local\html;
use tool_privateai_checkup\local\picture;

/**
 * What makes texts hard to use for people who listen to them, for example with a screen reader.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reading implements check {
    /** @var string[] Texts of links that say nothing on their own, in some languages. */
    private const VAGUE = [
        'click', 'click here', 'here', 'link', 'this link', 'more', 'read more', 'learn more', 'see here',
        'hier', 'hier klicken', 'klicken sie hier', 'klick hier', 'mehr', 'mehr lesen', 'weiterlesen',
        'ici', 'cliquez ici', 'cliquer ici', 'lien', 'plus', 'lire la suite', 'en savoir plus',
        'qui', 'clicca qui', 'leggi tutto',
        'aquí', 'haz clic aquí', 'haga clic aquí', 'leer más', 'enlace', 'aqui', 'clique aqui', 'leia mais',
    ];

    /** @var int Longest text that is quoted. */
    private const QUOTE = 80;

    #[\Override]
    public static function run(course_scan $scan): array {
        $found = [];
        foreach ($scan->texts() as $text) {
            $html = preg_replace('~<!--.*?-->~s', '', $text['html']);
            foreach (picture::undescribed($html) as $key => $file) {
                $found[] = finding::in_text('noalt', $text, ['key' => $key, 'file' => $file]);
            }
            foreach (self::jumps($html) as $jump) {
                $found[] = finding::in_text('headingjump', $text, $jump);
            }
            foreach (self::vague_links($html) as $link) {
                $found[] = finding::in_text('vaguelink', $text, $link);
            }
            foreach (self::tables($html) as $table) {
                $found[] = finding::in_text('noheader', $text, ['begin' => $table]);
            }
        }
        return $found;
    }

    /**
     * Headings that skip a level.
     *
     * @param string $html Text.
     * @return array[] Lists of heading, from and to.
     */
    private static function jumps(string $html): array {
        preg_match_all('~<h([1-6])\b[^>]*>(.*?)</h\1>~is', $html, $matches, PREG_SET_ORDER);
        $found = [];
        $last = 0;
        foreach ($matches as [, $level, $inner]) {
            $heading = html::words($inner);
            if ($heading === '') {
                continue;
            }
            // Moodle gives the title of the page the levels above, so the first heading can have any.
            if ($last && (int)$level > $last + 1) {
                $found[] = ['heading' => shorten_text($heading, self::QUOTE), 'from' => $last, 'to' => (int)$level];
            }
            $last = (int)$level;
        }
        return $found;
    }

    /**
     * Links whose text does not say where they lead.
     *
     * @param string $html Text.
     * @return array[] Lists of link and url.
     */
    private static function vague_links(string $html): array {
        preg_match_all('~(<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)(.*?)</a>~is', $html, $matches, PREG_SET_ORDER);
        $found = [];
        foreach ($matches as [, $tag, $inner]) {
            $url = (string)html::attribute($tag, 'href');
            if ($url === '' || trim((string)html::attribute($tag, 'aria-label')) !== '') {
                continue;
            }
            $words = html::words($inner);
            if (in_array(trim(\core_text::strtolower($words), ' .:!>»→…'), self::VAGUE, true)) {
                $found[$words . $url] = ['link' => $words, 'url' => shorten_text($url, self::QUOTE, true)];
            }
        }
        return array_values($found);
    }

    /**
     * Tables with several rows and columns and no header cell.
     *
     * @param string $html Text.
     * @return string[] The first words of each.
     */
    private static function tables(string $html): array {
        preg_match_all('~(<table\b[^>]*>)((?:(?!<table\b).)*?)</table>~is', $html, $matches, PREG_SET_ORDER);
        $found = [];
        foreach ($matches as [, $tag, $inner]) {
            $rows = preg_split('~<tr\b[^>]*>~i', $inner);
            $columns = max(array_map(static fn(string $row): int => preg_match_all('~<td\b~i', $row), $rows));
            $islayout = in_array(html::attribute($tag, 'role'), ['presentation', 'none'], true);
            if (!$islayout && count($rows) > 2 && $columns > 1 && !preg_match('~<th\b~i', $inner)) {
                $found[] = shorten_text(html::words($inner), self::QUOTE);
            }
        }
        return array_values(array_unique($found));
    }
}
