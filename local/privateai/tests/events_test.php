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

#[\PHPUnit\Framework\Attributes\CoversClass(event\base::class)]
/**
 * Every event can be created, described, named and linked.
 *
 * @covers     \local_privateai\event\base
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class events_test extends \advanced_testcase {
    /**
     * Create each event with its required data and check it.
     */
    public function test_all_events(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($course->id);
        $dir = \core_component::get_component_directory('local_privateai') . '/classes/event';
        $count = 0;
        foreach (glob($dir . '/*.php') as $file) {
            $name = basename($file, '.php');
            if ($name === 'base') {
                continue;
            }
            $class = '\\local_privateai\\event\\' . $name;
            $other = [];
            foreach ((new \ReflectionClassConstant($class, 'REQUIRED_OTHER'))->getValue() as $key) {
                $other[$key] = 'x';
            }
            $sink = $this->redirectEvents();
            $data = ['context' => $context, 'userid' => $user->id, 'relateduserid' => $user->id, 'other' => $other];
            $objecttable = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $init = new \ReflectionMethod($class, 'init');
            $init->invoke($objecttable);
            if (!empty((new \ReflectionProperty(\core\event\base::class, 'data'))->getValue($objecttable)['objecttable'])) {
                $data['objectid'] = 1;
            }
            $event = $class::create($data);
            $event->trigger();
            $this->assertCount(1, $sink->get_events(), $name);
            $sink->close();
            $this->assertNotEmpty($class::get_name(), $name);
            $this->assertStringNotContainsString('[[', $class::get_name(), $name);
            $this->assertNotEmpty($event->get_description(), $name);
            $event->get_url();
            $count++;
        }
        $this->assertSame(17, $count);
    }
}
