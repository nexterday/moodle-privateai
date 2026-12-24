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

use local_aivideo\local\captions;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\captions::class)]
/**
 * Writing captions.
 *
 * @covers     \local_aivideo\local\captions
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class captions_test extends \advanced_testcase {
    /**
     * A transcript becomes a valid WebVTT file, and no text can end up as markup.
     */
    public function test_vtt(): void {
        $this->assertSame(
            "WEBVTT\n\n00:00:00.000 --> 00:00:03.200\nWater evaporates.\n\n"
                . "01:01:01.500 --> 01:01:04.000\na &lt; b &amp;&amp; c --&gt; d\n",
            captions::vtt([
                ['start' => 0.0, 'end' => 3.2, 'text' => 'Water evaporates.'],
                ['start' => 3661.5, 'end' => 3664.0, 'text' => "a < b\n\n&& c --> d"],
            ])
        );
    }

    /**
     * Long sentences are cut into captions of two short lines that follow each other without a gap.
     */
    public function test_long_sentences(): void {
        $vtt = captions::vtt([['start' => 10.0, 'end' => 40.0, 'text' => trim(str_repeat('Clouds carry water. ', 20))]]);
        preg_match_all('/^(\S+) --> (\S+)\n((?:.+\n)+)/m', $vtt, $cues, PREG_SET_ORDER);
        $this->assertGreaterThan(3, count($cues));
        $this->assertSame('00:00:10.000', $cues[0][1]);
        $this->assertSame('00:00:40.000', end($cues)[2]);
        foreach ($cues as $i => $cue) {
            $lines = explode("\n", trim($cue[3]));
            $this->assertLessThanOrEqual(2, count($lines));
            $this->assertLessThanOrEqual(42, max(array_map('mb_strlen', $lines)));
            $this->assertSame($cues[$i - 1][2] ?? '00:00:10.000', $cue[1]);
        }
    }

    /**
     * Languages without spaces are cut too, and nothing is lost.
     */
    public function test_text_without_spaces(): void {
        $text = str_repeat('水が蒸発して雲になります', 10);
        $vtt = captions::vtt([['start' => 0.0, 'end' => 20.0, 'text' => $text]]);
        preg_match_all('/[^\x00-\x7F]+/u', $vtt, $parts);
        $this->assertSame($text, implode('', $parts[0]));
        $this->assertGreaterThan(1, count($parts[0]));
    }

    /**
     * Missing end times are filled in. Without any times there are no captions, because they would be wrong.
     */
    public function test_missing_times(): void {
        $vtt = captions::vtt([
            ['start' => 5.0, 'end' => 5.0, 'text' => str_repeat('a', 40)],
            ['start' => 6.0, 'end' => 6.0, 'text' => 'Short'],
        ]);
        $this->assertStringContainsString('00:00:05.000 --> 00:00:06.000', $vtt);
        $this->assertStringContainsString('00:00:06.000 --> 00:00:07.000', $vtt);
        $this->assertSame('', captions::vtt([['start' => 0.0, 'end' => 0.0, 'text' => 'No times']]));
        $this->assertSame('', captions::vtt([]));
    }

    /**
     * Workers name languages in different ways.
     */
    public function test_languages(): void {
        $this->assertSame(
            ['en', 'pt', 'de', 'en', 'es', '', ''],
            array_map([captions::class, 'language_code'], ['en', 'pt-BR', 'DE_at', 'English', 'spanish', 'klingonese', ''])
        );
        $this->assertSame(['German', '', ''], array_map([captions::class, 'language_name'], ['de', 'xx', null]));
    }

    /**
     * Times for people.
     */
    public function test_short_time(): void {
        $this->assertSame(
            ['0:00', '1:05', '18:45', '1:01:01'],
            array_map([captions::class, 'short_time'], [0.4, 65.9, 1125.0, 3661.0])
        );
    }
}
