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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\ai_log;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\ai_log::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\event\log_entry_created::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\event\log_entry_deleted::class)]
/**
 * Learners say how they used AI.
 *
 * @covers     \assignfeedback_privateai\local\ai_log
 * @covers     \assignfeedback_privateai\event\log_entry_created
 * @covers     \assignfeedback_privateai\event\log_entry_deleted
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_log_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Entries can be added and removed by their owner.
     */
    public function test_add_and_delete(): void {
        $this->resetAfterTest();
        [$assign, , $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1]);
        $other = $this->getDataGenerator()->create_and_enrol($assign->get_course(), 'student');
        $id = (int)$assign->get_instance()->id;
        $sink = $this->redirectEvents();
        $entryid = ai_log::add($assign, (int)$learner->id, ' Course assistant ', 'ideas', 'Asked for topics.');
        ai_log::add($assign, (int)$learner->id, 'Other', 'made up', 'Something.');
        $entries = ai_log::export(ai_log::entries($id, [(int)$learner->id]));
        $this->assertSame(['Course assistant', 'Other'], array_column($entries, 'tool'));
        $this->assertSame(['Finding ideas', 'Something else'], array_column($entries, 'purpose'));
        ai_log::delete($assign, (int)$other->id, $entryid);
        $this->assertCount(2, ai_log::entries($id, [(int)$learner->id]));
        ai_log::delete($assign, (int)$learner->id, $entryid);
        $this->assertCount(1, ai_log::entries($id, [(int)$learner->id]));
        $this->assertCount(0, ai_log::entries($id, []));
        $this->assertSame(
            [event\log_entry_created::class, event\log_entry_created::class, event\log_entry_deleted::class],
            array_map(static fn($e): string => get_class($e), $sink->get_events())
        );
        foreach ($sink->get_events() as $event) {
            $this->assertStringContainsString("'{$learner->id}'", $event->get_description());
        }
    }

    /**
     * Assignments that do not ask take no entries.
     */
    public function test_off(): void {
        $this->resetAfterTest();
        [$assign, , $learner] = $this->assignment();
        $this->assertFalse(ai_log::is_on($assign));
        $this->expectExceptionMessage(get_string('error:logclosed', 'assignfeedback_privateai'));
        ai_log::add($assign, (int)$learner->id, 'Tool', 'ideas', 'Note');
    }

    /**
     * After the cut-off date the list stays as it is.
     */
    public function test_closed(): void {
        $this->resetAfterTest();
        [$assign, $teacher, $learner] = $this->assignment(['assignfeedback_privateai_transparency' => 1,
            'cutoffdate' => time() - DAYSECS]);
        $this->assertTrue(ai_log::is_on($assign));
        $this->assertFalse(ai_log::is_open($assign, (int)$learner->id));
        $this->assertFalse(ai_log::is_open($assign, (int)$teacher->id));
    }
}
