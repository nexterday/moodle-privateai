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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\context_settings;

#[\PHPUnit\Framework\Attributes\CoversClass(context_settings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(form\context_settings_form::class)]
/**
 * Site, course and activity settings resolve in the right order and respect admin limits.
 *
 * @covers     \local_privateai\local\context_settings
 * @covers     \local_privateai\form\context_settings_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_settings_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Activity overrides course, course overrides site, and a course switched off wins over its activities.
     */
    public function test_inheritance(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm] = $this->course_with_page();
        $coursectx = \context_course::instance($course->id);
        $modctx = \context_module::instance($cm->id);

        set_config('default_tone', 'formal', 'local_privateai');
        context_settings::reset();
        $this->assertSame('formal', context_settings::resolve($modctx)['tone']);

        context_settings::save_overrides($coursectx, ['tone' => 'encouraging']);
        $this->assertSame('encouraging', context_settings::resolve($modctx)['tone']);

        context_settings::save_overrides($modctx, ['tone' => 'neutral', 'enabled' => 1]);
        $this->assertSame('neutral', context_settings::resolve($modctx)['tone']);
        $this->assertTrue(context_settings::is_available($modctx));

        context_settings::save_overrides($coursectx, ['enabled' => 0]);
        $this->assertFalse(context_settings::is_available($modctx));

        context_settings::save_overrides($modctx, ['tone' => null]);
        $this->assertArrayNotHasKey('tone', context_settings::get_overrides((int)$modctx->id));
    }

    /**
     * Groups not opened to teachers keep the site value, site features stay off, and opt-in needs a teacher.
     */
    public function test_admin_limits(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $coursectx = \context_course::instance($course->id);
        context_settings::save_overrides($coursectx, ['grounding' => 'open', 'feature_insights' => 1]);

        set_config('teacheroverride', 'features,persona', 'local_privateai');
        set_config('sitefeatures', 'chat,socratic', 'local_privateai');
        context_settings::reset();
        $values = context_settings::resolve($coursectx);
        $this->assertSame('preferred', $values['grounding']);
        $this->assertSame(0, $values['feature_insights']);
        $this->assertTrue(context_settings::is_available($coursectx, 'chat'));

        set_config('coursepolicy', 'optin', 'local_privateai');
        context_settings::reset();
        $this->assertFalse(context_settings::is_available($coursectx));
        context_settings::save_overrides($coursectx, ['enabled' => 1]);
        $this->assertTrue(context_settings::is_available($coursectx));
    }

    /**
     * The availability window closes the assistant outside its dates.
     */
    public function test_availability_window(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course] = $this->course_with_page();
        $coursectx = \context_course::instance($course->id);
        context_settings::save_overrides($coursectx, ['availablefrom' => time() + DAYSECS]);
        $this->assertFalse(context_settings::is_available($coursectx));
        context_settings::save_overrides($coursectx, ['availablefrom' => time() - DAYSECS, 'availableuntil' => time() + DAYSECS]);
        $this->assertTrue(context_settings::is_available($coursectx));
    }

    /**
     * Saving fires an event in the right context; the form helpers turn "inherit" into null.
     */
    public function test_event_and_form_conversion(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher] = $this->course_with_page();
        $this->setUser($teacher);
        $modctx = \context_module::instance($cm->id);
        $sink = $this->redirectEvents();
        context_settings::save_overrides($modctx, ['defaultmode' => 'socratic']);
        $events = $sink->get_events();
        $this->assertInstanceOf(event\context_settings_updated::class, $events[0]);
        $this->assertSame((int)$modctx->id, (int)$events[0]->contextid);
        $this->assertSame((int)$teacher->id, (int)$events[0]->userid);

        $data = (object)['s_enabled' => '', 's_defaultmode' => 'socratic', 's_instructions' => '  ', 's_tone' => 'formal'];
        $values = form\context_settings_form::to_overrides($data, $modctx);
        $this->assertNull($values['enabled']);
        $this->assertSame('socratic', $values['defaultmode']);
        $this->assertNull($values['instructions']);
    }
}
