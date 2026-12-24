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

namespace mod_aisimulator\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_aisimulator\local\attempts;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\privacy\provider::class)]
/**
 * Privacy provider.
 *
 * @covers     \mod_aisimulator\privacy\provider
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \context_module Context of the simulation. */
    private \context_module $context;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass[] Two learners. */
    private array $learners;

    /** @var \stdClass[] An attempt of each learner. */
    private array $attempts;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $this->teacher = $gen->create_and_enrol($course, 'editingteacher');
        $plugin = $gen->get_plugin_generator('mod_aisimulator');
        $record = $plugin->create_instance(['course' => $course->id]);
        $this->context = \context_module::instance($record->cmid);
        foreach (['First words', 'Other words'] as $text) {
            $learner = $gen->create_and_enrol($course, 'student');
            $this->learners[] = $learner;
            $this->attempts[] = $plugin->create_attempt(['aisimulator' => $record->id, 'userid' => $learner->id, 'text' => $text,
                'state' => attempts::RELEASED, 'gradedby' => $this->teacher->id]);
        }
    }

    /**
     * Everything stored about people is described.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('mod_aisimulator'))->get_collection();
        $this->assertCount(5, $items);
        foreach ($items as $item) {
            foreach ([$item->get_summary(), ...array_values($item->get_privacy_fields() ?? [])] as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'mod_aisimulator'), $string);
            }
        }
    }

    /**
     * Learners and graders are found by context, and contexts by person.
     */
    public function test_contexts_and_users(): void {
        $people = [$this->teacher, ...$this->learners];
        foreach ($people as $user) {
            $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        }
        $list = new userlist($this->context, 'mod_aisimulator');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing(array_column($people, 'id'), $list->get_userids());
    }

    /**
     * Learners get all of their attempt, graders only the dates of their work.
     */
    public function test_export(): void {
        $writer = writer::with_context($this->context);
        $path = [get_string('attempts', 'mod_aisimulator'), 1];
        $this->export_context_data_for_user((int)$this->learners[0]->id, $this->context, 'mod_aisimulator');
        $data = $writer->get_data($path);
        $this->assertSame('First words', $data->turns[1]['text']);
        $this->assertSame(50.0, $data->percent);
        $this->assertStringNotContainsString('Other words', json_encode($data));
        // A suggestion nobody has released is not the learner's mark yet.
        global $DB;
        $DB->set_field(attempts::TABLE, 'state', attempts::SUBMITTED, ['id' => $this->attempts[0]->id]);
        writer::reset();
        $this->export_context_data_for_user((int)$this->learners[0]->id, $this->context, 'mod_aisimulator');
        $data = writer::with_context($this->context)->get_data($path);
        $this->assertSame([null, null, null], [$data->assessment, $data->result, $data->percent]);
        $this->assertSame('First words', $data->turns[1]['text']);
        writer::reset();
        $writer = writer::with_context($this->context);
        $this->export_context_data_for_user((int)$this->teacher->id, $this->context, 'mod_aisimulator');
        $this->assertEmpty($writer->get_data($path));
        $this->assertCount(2, $writer->get_data([get_string('privacy:graded', 'mod_aisimulator')])->graded);
    }

    /**
     * Deleting a learner removes the attempt. Deleting a teacher leaves the results of learners.
     */
    public function test_delete(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist($this->learners[0], 'mod_aisimulator', [$this->context->id]));
        $this->assertNull(attempts::get($this->attempts[0]->id));
        $this->assertSame(2, $DB->count_records(attempts::TURNS));
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_aisimulator', [(int)$this->teacher->id]));
        $this->assertSame(0, attempts::get($this->attempts[1]->id)->gradedby);
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame([0, 0], [$DB->count_records(attempts::TABLE), $DB->count_records(attempts::TURNS)]);
    }
}
