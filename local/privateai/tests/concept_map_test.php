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

namespace local_privateai;

use local_privateai\local\concept_map;
use local_privateai\local\mock_engine;

#[\PHPUnit\Framework\Attributes\CoversClass(concept_map::class)]
/**
 * Concept maps: codes, clean-up and drawing.
 *
 * @covers     \local_privateai\local\concept_map
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class concept_map_test extends \advanced_testcase {
    /**
     * A map survives as a code, and signs with a meaning in codes are taken out of the names.
     */
    public function test_codes(): void {
        $code = concept_map::to_code([
            ['from' => 'Sun', 'label' => 'warms', 'to' => 'Water'],
            ['from' => 'water', 'label' => 'be]comes; "now"', 'to' => 'Vapour <b>'],
        ]);
        $this->assertSame('[privateai mode="map" map="Sun > warms > Water; Water > be comes now > Vapour b"]', $code);
        $links = concept_map::from_code('Sun > warms > Water; Water > Vapour; ; Broken');
        $this->assertSame([
            ['from' => 'Sun', 'label' => 'warms', 'to' => 'Water'],
            ['from' => 'Water', 'label' => '', 'to' => 'Vapour'],
        ], $links);
    }

    /**
     * Useless links are dropped, two ideas are joined once, and a map has a limit.
     */
    public function test_clean(): void {
        $this->assertSame([], concept_map::clean(null));
        $this->assertSame([], concept_map::clean(['x', ['from' => 'A'], ['from' => 'A', 'to' => 'a'],
            ['from' => [], 'to' => 'B']]));
        $links = concept_map::clean([['from' => 'A', 'label' => 'x', 'to' => 'B'], ['from' => 'b', 'label' => 'y', 'to' => 'a']]);
        $this->assertSame([['from' => 'A', 'label' => 'x', 'to' => 'B']], $links);
        $many = array_map(fn(int $i): array => ['from' => 'Hub', 'label' => '', 'to' => 'Idea ' . $i], range(1, 40));
        $this->assertCount(concept_map::MAX_LINKS, concept_map::clean($many));
    }

    /**
     * Boxes do not overlap, the most connected idea comes first, and names are escaped.
     */
    public function test_drawing(): void {
        $links = concept_map::from_code(
            'Sun > warms > Sea; Sea > feeds > Cloud; Sea > holds > Salt; Cloud > near > Salt; X > Y & Z'
        );
        $map = concept_map::export($links, 'Weather');
        $this->assertSame('Weather', $map['title']);
        $central = array_filter($map['ideas'], fn(array $idea): bool => $idea['central']);
        $this->assertSame(['Sea'], array_column($central, 'name'));
        $places = array_map(fn(array $idea): string => $idea['x'] . '/' . $idea['y'], $map['ideas']);
        $this->assertCount(6, array_unique($places));
        foreach ($map['ideas'] as $idea) {
            $this->assertGreaterThanOrEqual(0, $idea['y']);
            $this->assertLessThanOrEqual($map['height'], $idea['y'] + $map['boxheight']);
            $this->assertLessThanOrEqual($map['width'], $idea['x'] + $map['boxwidth']);
        }
        $html = concept_map::render($links);
        $this->assertStringContainsString('Y &amp; Z', $html);
        $this->assertStringContainsString('<svg', $html);
    }

    /**
     * An answer without a usable link is an error, not an empty picture.
     */
    public function test_create(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->tasks = [concept_map::TASK];
        $mock->engine->results = [concept_map::TASK => ['links' => [['from' => 'Sun', 'label' => 'warms', 'to' => 'Sea']]]];
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_engine_connection();
        $input = ['material' => 'The sun warms the sea.', 'focus' => 'Sun'];
        $this->assertCount(1, concept_map::create($input, []));
        $this->assertContains($input, array_column($mock->engine->requests, 'input'));
        $mock->engine->results = [concept_map::TASK => ['links' => []]];
        $this->expectExceptionMessage(get_string('map:failed', 'local_privateai'));
        concept_map::create($input, []);
    }
}
