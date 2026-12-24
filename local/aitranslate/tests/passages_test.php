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

namespace local_aitranslate;

use local_aitranslate\local\marks;
use local_aitranslate\local\passages;
use local_aitranslate\local\subtitles;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\marks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\passages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\local\subtitles::class)]
/**
 * Texts are divided into passages and put together again.
 *
 * @covers     \local_aitranslate\local\marks
 * @covers     \local_aitranslate\local\passages
 * @covers     \local_aitranslate\local\subtitles
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class passages_test extends \basic_testcase {
    /**
     * Translate a text with a function.
     *
     * @param string $html Text.
     * @param callable $translate Gets a passage and returns its translation.
     * @return string
     */
    private static function translate(string $html, callable $translate): string {
        $passages = new passages($html);
        return $passages->render(array_map($translate, $passages->texts()));
    }

    /**
     * Texts and their passages.
     *
     * @return array[]
     */
    public static function text_provider(): array {
        return [
            'paragraphs' => ['<h3>Title</h3><p>One <b>two</b>.</p>', ['Title', 'One <1>two</1>.']],
            'text beside a list' => ['Read <a href="a.html">this <i>now</i></a>:<ul><li>A</li><li><p>B</p></li></ul>',
                ['Read <1>this <2>now</2></1>:', 'A', 'B']],
            'bold as a whole' => ['<p><strong>Note</strong></p>', ['Note']],
            'lines' => ['<p>One<br>Two</p>', ['One', 'Two']],
            'formulas and code' => ['<p>If \\(x^2\\) and $$y$$, run <code>ls -l</code> on http://a.b/c.</p>',
                ['If <1/> and <2/>, run <3/> on <4/>']],
            'nothing to translate' => ['<p>12.5</p><pre>echo</pre><p>\\[a+b\\]</p><script>go()</script><p>&nbsp;</p>', []],
            'picture' => ['<p>See <img src="a.png" alt="A polyp"> here.</p>', ['See <1/> here.', 'A polyp']],
            'looks like a mark' => ['<p>Type &lt;1&gt; first.</p>', ['Type <1/> first.']],
            'not for translation' => ['<p>The <span translate="no">Aare</span> flows.</p>', ['The <1/> flows.']],
            'other alphabets' => ['<p>Größe — 日本</p>', ['Größe — 日本']],
        ];
    }

    /**
     * Passages are found, and without a change the text stays the same.
     *
     * @dataProvider text_provider
     * @param string $html Text.
     * @param string[] $expected Passages.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('text_provider')]
    public function test_passages(string $html, array $expected): void {
        $this->assertSame($expected, array_values((new passages($html))->texts()));
        $same = self::translate($html, static fn(string $text): string => $text);
        $this->assertSame((new passages($html))->texts(), (new passages($same))->texts());
    }

    /**
     * Links, formulas and pictures are where the marks say, and words of a translation never become markup.
     */
    public function test_render(): void {
        $html = '<p class="a">The <a href="b.html?x=1&amp;y=2">big reef</a> has \\(n\\) fish <img src="c.png" alt="Fish">.</p>';
        $this->assertSame(
            '<p class="a"><img src="c.png" alt="Fisch"> und \\(n\\) im <a href="b.html?x=1&amp;y=2">Riff &lt;script&gt;</a></p>',
            self::translate($html, static fn(string $text): string => $text === 'Fish' ? 'Fisch'
                : '<3/> und <2/> im <1>Riff <script></1>')
        );
        // What a translation lost comes at the end, and marks that make no sense do nothing.
        $this->assertSame(
            '<p class="a">Riff  \\(n\\) <img src="c.png" alt="x"></p>',
            self::translate($html, static fn(string $text): string => $text === 'Fish' ? 'x' : '</2>Riff<9/> ')
        );
        $this->assertStringContainsString(
            '<p><span class="local-aitranslate-original">One <b>two</b></span></p>',
            (new passages('<p>One <b>two</b></p>'))->render([])
        );
    }

    /**
     * Marks of a translation are compared with the original.
     */
    public function test_marks(): void {
        $this->assertTrue(marks::match('<1>a</1> <2/>', '<2/> <1>b</1>'));
        $this->assertFalse(marks::match('<1>a</1> <2/>', '<1>b</1>'));
        $this->assertTrue(passages::is_multilang('<span lang="en" class="x multilang">a</span>'));
        $this->assertTrue(passages::is_multilang('{mlang en}a{mlang}'));
        $this->assertFalse(passages::is_multilang('<p>multilang</p>'));
    }

    /**
     * Captions keep their times.
     */
    public function test_subtitles(): void {
        $file = new subtitles("WEBVTT\r\n\r\n1\r\n00:01.000 --> 00:02.000 align:start\r\nCorals &amp;\r\n<i>fish</i>\r\n\r\n"
            . "00:03.000 --> 00:04.000\r\n12\r\n");
        $texts = $file->texts();
        $this->assertSame(['Corals & fish'], array_values($texts));
        $this->assertSame(
            "WEBVTT\n\n1\n00:01.000 --> 00:02.000 align:start\nKorallen &lt;b&gt;\n\n00:03.000 --> 00:04.000\n12\n",
            $file->render(array_map(static fn(): string => 'Korallen <b>', $texts))
        );
    }
}
