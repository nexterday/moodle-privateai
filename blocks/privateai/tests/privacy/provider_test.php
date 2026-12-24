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

namespace block_privateai\privacy;

use block_privateai\local\tickets;
use block_privateai\local\warmup;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\privacy\provider::class)]
/**
 * Tests of the privacy provider.
 *
 * @package    block_privateai
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_privateai\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Export and delete what a teacher and two learners left.
     */
    public function test_provider(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $learners = [$gen->create_and_enrol($course, 'student'), $gen->create_and_enrol($course, 'student')];
        $context = \context_course::instance($course->id);
        $this->setAdminUser();
        $id = tickets::open($course, (int)$teacher->id, 'Median', [
            ['text' => 'What is it?', 'options' => ['A', 'B'], 'right' => 1],
        ], HOURSECS, 0);
        foreach ($learners as $learner) {
            tickets::answer(tickets::get($id, (int)$course->id), (int)$learner->id, [0]);
            $DB->insert_record(warmup::TABLE, (object)['userid' => $learner->id, 'courseid' => $course->id, 'quizid' => 1,
                'questionid' => 5, 'step' => 2, 'timemodified' => time()]);
        }
        $this->assertSame([(int)$context->id], array_map('intval', provider::get_contexts_for_userid((int)$learners[0]->id)
            ->get_contextids()));
        $users = new userlist($context, 'block_privateai');
        provider::get_users_in_context($users);
        $this->assertCount(3, $users->get_userids());

        provider::export_user_data(new approved_contextlist($learners[0], 'block_privateai', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'block_privateai')]);
        $this->assertSame('A', $data->answers[0]['answers'][0]['answer']);
        $this->assertSame([5, 2], [$data->warmup[0]['question'], $data->warmup[0]['known']]);
        $this->assertSame([], $data->tickets);

        provider::delete_data_for_user(new approved_contextlist($learners[0], 'block_privateai', [$context->id]));
        $this->assertSame([1, 1], [$DB->count_records(tickets::ANSWERS), $DB->count_records(warmup::TABLE)]);
        provider::delete_data_for_users(new approved_userlist($context, 'block_privateai', [$teacher->id]));
        $this->assertSame(0, (int)$DB->get_field(tickets::TABLE, 'userid', ['id' => $id]));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame([0, 0], [$DB->count_records(tickets::TABLE), $DB->count_records(warmup::TABLE)]);
    }
}
