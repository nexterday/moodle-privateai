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

global $CFG;
require_once(__DIR__ . '/fixtures/testcase_trait.php');

use local_privateai\local\demo_course;
use local_privateai\local\evaluation;
use local_privateai\local\golden_set;

#[\PHPUnit\Framework\Attributes\CoversClass(demo_course::class)]
/**
 * The demo course.
 *
 * @covers     \local_privateai\local\demo_course
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class demo_course_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * The course is hidden, complete, indexed and ready for a test run, and it can be removed.
     */
    public function test_create_and_remove(): void {
        global $DB;
        // The clean-up runs after the commit, so the test must not run inside a transaction.
        $this->preventResetByRollback();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        // A course with the same short name does not get in the way.
        $this->getDataGenerator()->create_course(['shortname' => 'privateai-demo']);
        set_config('coursepolicy', 'optin', 'local_privateai');
        $sink = $this->redirectEvents();
        $id = demo_course::create();
        $this->assertSame($id, demo_course::create());
        $this->assertCount(1, array_filter($sink->get_events(), fn($e) => $e instanceof event\demo_course_changed));
        $sink->close();

        $this->assertEquals(0, demo_course::get()->visible);
        $modinfo = get_fast_modinfo($id);
        $this->assertSame([2, 1, 1, 1], array_map(
            fn($type) => count($modinfo->get_instances_of($type)),
            ['page', 'book', 'forum', 'quiz']
        ));
        $this->assertSame(4, $DB->count_records('book_chapters'));
        $quiz = array_values($modinfo->get_instances_of('quiz'))[0];
        $this->assertSame(3, $DB->count_records('quiz_slots', ['quizid' => $quiz->instance]));
        $this->assertEquals(3, $DB->get_field('quiz', 'sumgrades', ['id' => $quiz->instance]));
        $this->assertCount(5, golden_set::get_all($id));

        $this->expectOutputRegex('/.*/s');
        $this->runAdhocTasks(task\reindex_item::class);
        $this->assertTrue($DB->record_exists('local_privateai_chunks', ['courseid' => $id]));
        $run = evaluation::start($id, evaluation::current());
        $this->runAdhocTasks(task\evaluation_run::class);
        $this->assertSame([evaluation::DONE, 5], [(int)evaluation::get($run)->status, (int)evaluation::get($run)->done]);

        demo_course::remove();
        $this->assertNull(demo_course::get());
        $this->assertFalse($DB->record_exists('course', ['id' => $id]));
        $this->assertSame(0, $DB->count_records(evaluation::TABLE));
    }

    /**
     * Only people who may create courses can create it.
     */
    public function test_permissions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $roleid = create_role('AI manager', 'aimanager', '');
        assign_capability('local/privateai:manage', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $user->id, \context_system::instance());
        $this->setUser($user);
        $this->assertFalse(demo_course::can_create());
        $this->expectException(\moodle_exception::class);
        demo_course::create();
    }

    /**
     * A demo course deleted like any other course is forgotten.
     */
    public function test_deleted_elsewhere(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $id = demo_course::create();
        delete_course($id, false);
        $this->assertNull(demo_course::get());
        $this->assertNotSame($id, demo_course::create());
    }
}
