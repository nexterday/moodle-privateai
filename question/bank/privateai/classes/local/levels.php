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
 * The six levels of Bloom's taxonomy, and the tags that carry them.
 *
 * The tags are the same in every language, so they are still understood when a course moves to another site.
 *
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class levels {
    /** @var string[] Levels from the lowest to the highest. */
    public const ALL = ['remember', 'understand', 'apply', 'analyse', 'evaluate', 'create'];

    /** @var string Beginning of the tags. */
    private const PREFIX = 'Bloom: ';

    /**
     * Names of the levels in the language of the user.
     *
     * @return string[] Name by level.
     */
    public static function names(): array {
        $names = [];
        foreach (self::ALL as $level) {
            $names[$level] = get_string('level:' . $level, gate::COMPONENT);
        }
        return $names;
    }

    /**
     * Tag of a level.
     *
     * @param string $level Level.
     * @return string
     */
    public static function tag(string $level): string {
        return self::PREFIX . $level;
    }

    /**
     * Level in a list of tags.
     *
     * @param string[] $tags Names of tags.
     * @return string Empty when there is none.
     */
    public static function from_tags(array $tags): string {
        foreach ($tags as $tag) {
            $name = \core_text::strtolower(trim($tag));
            $level = trim(substr($name, strlen(self::PREFIX) - 1));
            if (str_starts_with($name, strtolower(rtrim(self::PREFIX))) && in_array($level, self::ALL, true)) {
                return $level;
            }
        }
        return '';
    }
}
