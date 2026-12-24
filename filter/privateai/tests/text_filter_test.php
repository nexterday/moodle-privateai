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

namespace filter_privateai;

#[\PHPUnit\Framework\Attributes\CoversClass(text_filter::class)]
/**
 * Checkpoint codes in course text.
 *
 * @covers     \filter_privateai\text_filter
 * @package    filter_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text_filter_test extends \advanced_testcase {
    /**
     * Attributes are read from editor-encoded text.
     */
    public function test_parse_attributes(): void {
        $attrs = text_filter::parse_attributes(' prompt=&quot;Warum ist der Median robust?&quot; label=\'Prüfen\'');
        $this->assertSame('checkpoint', $attrs['mode']);
        $this->assertSame('Warum ist der Median robust?', $attrs['prompt']);
        $this->assertSame('Prüfen', $attrs['label']);
        $this->assertSame('socratic', text_filter::parse_attributes('')['mode']);
        $this->assertSame('tutor', text_filter::parse_attributes(" mode=\u{201C}tutor\u{201D}")['mode']);
    }

    /**
     * Learners see the widget; guests and switched-off courses see nothing.
     */
    public function test_filter(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_privateai');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $filter = new text_filter($context, []);
        $text = '<p>Before [privateai prompt="Explain the median."] after</p>';

        $this->setUser($student);
        $html = $filter->filter($text);
        $this->assertStringContainsString('data-filter-privateai', $html);
        $this->assertStringContainsString('Explain the median.', $html);
        $this->assertStringNotContainsString('[privateai', $html);

        \local_privateai\local\policy::set('pause', true);
        $html = $filter->filter($text);
        $this->assertStringContainsString(\local_privateai\api::get_policy_state($context)['message'], $html);
        $this->assertStringNotContainsString('data-filter-privateai', $html);
        $this->assertStringNotContainsString('<form', $html);
        \local_privateai\local\policy::set('pause', false);

        \local_privateai\local\context_settings::save_overrides(
            \context_course::instance($course->id),
            ['feature_checkpoints' => 0]
        );
        $this->assertSame('<p>Before  after</p>', $filter->filter($text));

        $this->setGuestUser();
        $this->assertSame('<p>Before  after</p>', $filter->filter($text));
        $this->assertSame('no code here', $filter->filter('no code here'));
    }

    /**
     * Boxes for flashcards and maps need the study tools. A map a teacher wrote is always drawn, also for guests.
     */
    public function test_study_codes(): void {
        $this->resetAfterTest();
        set_config('enabled', 1, 'local_privateai');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $context = \context_course::instance($course->id);
        $filter = new text_filter($context, []);
        $map = '<p>[privateai mode="map" label="Weather" map="Sun &gt; warms &gt; Sea; Sea &gt; Cloud"]</p>';

        $this->setUser($student);
        $cards = $filter->filter('[privateai mode="flashcards" prompt="Median"]');
        $this->assertStringContainsString('data-tool="flashcards"', $cards);
        $this->assertStringContainsString('data-topic="Median"', $cards);
        // A map made on the spot needs an engine, a map in the text does not.
        $box = $filter->filter('[privateai mode="map"]');
        $this->assertStringContainsString('data-tool="map"', $box);
        $this->assertStringContainsString(get_string('engine:missing', 'local_privateai'), $box);
        $html = $filter->filter($map);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('Weather', $html);
        $this->assertStringContainsString('Cloud', $html);

        \local_privateai\local\context_settings::save_overrides($context, ['feature_studytools' => 0]);
        $this->assertSame('', $filter->filter('[privateai mode="flashcards"]'));
        $this->setGuestUser();
        set_config('enabled', 0, 'local_privateai');
        $this->assertStringContainsString('<svg', $filter->filter($map));
    }
}
