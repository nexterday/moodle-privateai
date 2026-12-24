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

namespace local_aivideo;

use local_aivideo\local\spoken_text;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\spoken_text::class)]
/**
 * What a voice says of a text.
 *
 * @covers     \local_aivideo\local\spoken_text
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class spoken_text_test extends \advanced_testcase {
    /**
     * Headings, lists, tables and pictures become sentences.
     */
    public function test_structure(): void {
        $html = '<h3>Clouds</h3><p>They are <b>white</b>&nbsp;or grey.<br>Is it raining?</p>'
            . '<ul><li>Cirrus</li><li>Stratus;</li></ul>'
            . '<table><tr><th>Cloud</th><th>Height</th></tr><tr><td>Cirrus</td><td>8 km</td></tr></table>'
            . '<p><img src="a.png" alt="A cloud over the sea"><img src="b.png" alt=""></p>';
        $this->assertSame(
            ['The sky. Clouds. They are white or grey. Is it raining? Cirrus. Stratus; Cloud, Height. Cirrus, 8 km. '
                . 'A cloud over the sea.'],
            spoken_text::pieces('The sky', $html)
        );
    }

    /**
     * What makes no sense without seeing it is left out.
     */
    public function test_left_out(): void {
        $html = '<p>Energy is \(E = mc^2\) as you know. $$\int x$$</p><pre>print(1)</pre><script>alert(1)</script>'
            . '<video><a href="a.mp4">a.mp4</a></video><form>Your answer<button>Send</button></form>'
            . '<div class="filter-privateai card">Question</div><p><img class="emoticon" alt="smile"> * * * </p>'
            . '<p>The end – für heute</p>';
        $this->assertSame(['T. Energy is as you know. The end – für heute.'], spoken_text::pieces('T', $html));
        $this->assertSame([], spoken_text::pieces('Only a picture', '<p><img src="a.png"></p>'));
        $this->assertSame([], spoken_text::pieces('Nothing', ''));
    }

    /**
     * Pieces end with a sentence, stay below the limit and lose nothing.
     */
    public function test_pieces(): void {
        $sentence = 'The vapour rises, cools down and forms small drops around dust.';
        $pieces = spoken_text::pieces('Rain', '<p>' . str_repeat($sentence . ' ', 60) . '</p>');
        $this->assertSame('Rain. ' . trim(str_repeat($sentence . ' ', 60)), implode(' ', $pieces));
        $this->assertGreaterThan(3, count($pieces));
        foreach ($pieces as $piece) {
            $this->assertStringEndsWith('.', $piece);
            $this->assertLessThanOrEqual(spoken_text::PIECE, \core_text::strlen($piece));
        }
    }

    /**
     * Endless sentences and languages without spaces are cut as well.
     */
    public function test_long_sentences(): void {
        foreach ([trim(str_repeat('word ', 500)), str_repeat('雲', 2000), str_repeat('雲が出る。', 400)] as $text) {
            $pieces = spoken_text::pieces('T', "<p>$text</p>");
            $this->assertGreaterThan(2, count($pieces));
            $this->assertLessThanOrEqual(spoken_text::PIECE, max(array_map([\core_text::class, 'strlen'], $pieces)));
            $squeezed = fn(string $value): string => str_replace([' ', '.'], '', $value);
            $this->assertSame($squeezed('T' . $text), $squeezed(implode('', $pieces)));
        }
    }
}
