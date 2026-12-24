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

namespace local_paperexams\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\pages;
use local_paperexams\local\reviews;
use local_paperexams\local\suggestions;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\privacy\provider::class)]
/**
 * Learners get their pages, and can have them deleted.
 *
 * @covers     \local_paperexams\privacy\provider
 * @package    local_paperexams
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Export and deletion.
     */
    public function test_provider(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $users = [$gen->create_and_enrol($course, 'student'), $gen->create_and_enrol($course, 'student')];
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $exam = exam::open((int)$gen->create_module('assign', ['course' => $course->id])->cmid);
        $exam->save(1, 0);
        $stack = $DB->insert_record(pages::STACKS, (object)['cmid' => $exam->cm->id, 'userid' => $teacher->id,
            'filename' => 'a.pdf']);
        foreach ($users as $i => $user) {
            $DB->insert_record(booklets::TABLE, (object)['cmid' => $exam->cm->id, 'number' => $i + 1, 'userid' => $user->id]);
            $id = $DB->insert_record(pages::TABLE, (object)['cmid' => $exam->cm->id, 'stackid' => $stack, 'position' => $i + 1,
                'booklet' => $i + 1, 'page' => 1, 'placed' => pages::PERSON, 'content' => json_encode([['text' => "Text $i"]])]);
            get_file_storage()->create_file_from_string(['contextid' => $exam->context->id, 'component' => exam::COMPONENT,
                'filearea' => pages::AREA, 'itemid' => $id, 'filepath' => '/', 'filename' => 'page.jpg'], 'x');
            $DB->insert_record(reviews::TABLE, (object)['cmid' => $exam->cm->id, 'userid' => $user->id, 'part' => 'A',
                'reason' => "Reason $i", 'reviewerid' => $teacher->id]);
            $DB->insert_record(suggestions::TABLE, (object)['cmid' => $exam->cm->id, 'booklet' => $i + 1,
                'userid' => $teacher->id, 'state' => suggestions::DONE, 'answer' => "Answer $i",
                'content' => json_encode([5 => ['points' => 1]]), 'basis' => 'x']);
        }
        $c = exam::COMPONENT;
        $context = $exam->context;
        $this->assertCount(7, provider::get_metadata(new collection($c))->get_collection());
        foreach ([$users[0], $teacher] as $user) {
            $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$user->id)->get_contextids());
        }
        $userlist = new userlist($context, $c);
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$users[0]->id, $users[1]->id, $teacher->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($users[0], $c, [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', $c)]);
        $this->assertSame([['page' => 1, 'read' => ['Text 0']]], $data->pages);
        $this->assertSame(['Reason 0'], array_column($data->requests, 'reason'));

        $this->assertSame([null], array_column($data->requests, 'points'));
        // The points are not released, so what a model suggested is not told either.
        $this->assertNull($data->suggested);
        $this->setUser($teacher);
        marking::save($exam, (int)$teacher->id, (int)$users[0]->id, (object)['grade' => '5'], null);
        writer::reset();
        provider::export_user_data(new approved_contextlist($users[0], $c, [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', $c)]);
        $this->assertSame(['Answer 0', [['points' => 1]]], [$data->suggested['text'], $data->suggested['points']]);

        // One of two scans for the same place is from somebody else, so neither is handed out.
        $twin = $DB->insert_record(pages::TABLE, (object)['cmid' => $exam->cm->id, 'stackid' => $stack, 'position' => 3,
            'booklet' => 1, 'page' => 1, 'placed' => pages::CODE, 'content' => json_encode([['text' => 'Other']])]);
        writer::reset();
        provider::export_user_data(new approved_contextlist($users[0], $c, [$context->id]));
        $this->assertSame([], writer::with_context($context)->get_data([get_string('pluginname', $c)])->pages);
        $DB->delete_records(pages::TABLE, ['id' => $twin]);

        provider::delete_data_for_user(new approved_contextlist($users[0], $c, [$context->id]));
        $this->assertEquals(['2'], $DB->get_fieldset_select(pages::TABLE, 'booklet', '1 = 1'));
        $this->assertEquals([2], $DB->get_fieldset_select(suggestions::TABLE, 'booklet', '1 = 1'));
        $this->assertEquals([$users[1]->id], $DB->get_fieldset_select(reviews::TABLE, 'userid', '1 = 1'));
        $this->assertSame(1, $DB->count_records_select('files', "component = ? AND filename <> '.'", [$c]));
        provider::delete_data_for_users(new approved_userlist($context, $c, [$teacher->id]));
        $this->assertEquals(0, $DB->get_field(reviews::TABLE, 'reviewerid', []));
        $this->assertEquals(0, $DB->get_field(pages::STACKS, 'userid', []));
        $this->assertEquals(0, $DB->get_field(suggestions::TABLE, 'userid', []));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(pages::TABLE));
        $this->assertSame(0, $DB->count_records(suggestions::TABLE));
        $this->assertSame(0, $DB->count_records('files', ['component' => $c]));
    }
}
