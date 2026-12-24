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

use PHPUnit\Framework\Attributes\CoversNothing;

#[CoversNothing]
/**
 * Tests for the German and French texts that come with the plugins.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class translations_test extends \advanced_testcase {
    /** @var string[] Plugins of the suite with another kind of name. */
    private const OTHERS = ['local_aitranslate', 'local_aivideo', 'local_paperexams', 'mod_aisimulator', 'tiny_aivideo'];

    /**
     * A translation has the same placeholders and the same markup as the English text, and none is left over.
     */
    public function test_texts(): void {
        $checked = 0;
        foreach (\core_component::get_component_list() as $components) {
            foreach ($components as $component => $dir) {
                if (!$dir || !str_contains($component, 'privateai') && !in_array($component, self::OTHERS, true)) {
                    continue;
                }
                $file = str_starts_with($component, 'mod_') ? substr($component, 4) : $component;
                $english = self::texts("$dir/lang/en/$file.php");
                foreach (['de', 'fr'] as $language) {
                    $texts = self::texts("$dir/lang/$language/$file.php");
                    $this->assertSame([], array_diff_key($texts, $english), "$component $language");
                    foreach ($texts as $name => $text) {
                        $this->assertSame(self::marks($english[$name]), self::marks($text), "$component $language $name");
                        $checked++;
                    }
                }
            }
        }
        $this->assertGreaterThan(1000, $checked);
    }

    /**
     * Texts of a language file.
     *
     * @param string $path Path.
     * @return string[]
     */
    private static function texts(string $path): array {
        $string = [];
        if (is_readable($path)) {
            include($path);
        }
        return $string;
    }

    /**
     * Placeholders and tags of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    private static function marks(string $text): array {
        preg_match_all('~\{\$a(?:->\w+)?\}|</?\w+~', $text, $found);
        sort($found[0]);
        return $found[0];
    }
}
