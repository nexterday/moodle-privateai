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

use local_aivideo\local\passages;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\passages::class)]
/**
 * Transcripts are cut into passages with times.
 *
 * @covers     \local_aivideo\local\passages
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class passages_test extends \advanced_testcase {
    /**
     * Records as they come from the database.
     *
     * @param array[] $rows List of start, end and text.
     * @return \stdClass[]
     */
    private function records(array $rows): array {
        $records = [];
        foreach ($rows as $i => [$start, $end, $text]) {
            $id = 100 + $i;
            $records[$id] = (object)['id' => (string)$id, 'starttime' => (string)$start, 'endtime' => (string)$end,
                'segmenttext' => $text];
        }
        return $records;
    }

    /**
     * Sentences that belong together stay together.
     */
    public function test_short_transcript(): void {
        $records = $this->records([[0.4, 3.2, ' Water evaporates. '], [3.2, 7.5, 'Then it rains.']]);
        $expected = [['id' => 100, 'start' => 0, 'text' => 'Water evaporates. Then it rains.']];
        $this->assertSame($expected, passages::from_segments($records));
        $this->assertSame([], passages::from_segments([]));
    }

    /**
     * A passage ends after a minute, or when it is as long as the hub likes it. A short last sentence is repeated.
     */
    public function test_limits(): void {
        $rows = [];
        for ($i = 0; $i < 60; $i++) {
            $rows[] = [$i * 5, $i * 5 + 5, 'Sentence ' . $i . ' ' . str_repeat('w', $i < 30 ? 5 : 80)];
        }
        $passages = passages::from_segments($this->records($rows));
        $this->assertCount(count($passages), array_unique(array_column($passages, 'id')));
        $all = implode(' ', array_column($passages, 'text'));
        foreach ($rows as [, , $text]) {
            $this->assertStringContainsString($text, $all);
        }
        foreach ($passages as $i => $passage) {
            $this->assertLessThanOrEqual(passages::LENGTH, \core_text::strlen($passage['text']));
            if ($i) {
                $this->assertGreaterThan($passages[$i - 1]['start'], $passage['start']);
                $this->assertLessThanOrEqual(passages::DURATION, $passage['start'] - $passages[$i - 1]['start']);
            }
        }
        $this->assertSame([0, 55], array_column(array_slice($passages, 0, 2), 'start'));
        $this->assertStringEndsWith('Sentence 11 wwwww', $passages[0]['text']);
        $this->assertStringStartsWith('Sentence 11 wwwww', $passages[1]['text']);
    }

    /**
     * Nothing is repeated after a long sentence or a long silence, and a very long sentence is not lost.
     */
    public function test_no_repetition(): void {
        $long = str_repeat('word ', 119) . 'word';
        $passages = passages::from_segments($this->records([[0, 30, $long], [30, 32, 'Short.'], [500, 501, 'After the break.']]));
        $this->assertSame([[0, $long], [30, 'Short.'], [500, 'After the break.']], array_map(
            fn(array $passage): array => [$passage['start'], $passage['text']],
            $passages
        ));
    }

    /**
     * Without times there is no time to cite.
     */
    public function test_without_times(): void {
        $passages = passages::from_segments($this->records([[0, 0, 'Everything in one piece.']]));
        $this->assertNull($passages[0]['start']);
    }
}
