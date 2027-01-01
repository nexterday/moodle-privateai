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

namespace block_privateai_welcome;

use block_privateai_welcome\local\welcome;
use block_privateai_welcome\privacy\provider;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai_welcome\local\welcome::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai_welcome\privacy\provider::class)]
/**
 * Tests of the welcome block.
 *
 * @package    block_privateai_welcome
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_privateai_welcome\local\welcome
 * @covers     \block_privateai_welcome\privacy\provider
 */
final class welcome_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /**
     * What the block shows to the current user.
     *
     * @return array
     */
    private function export(): array {
        return welcome::export(new \moodle_url('/my/'));
    }

    /**
     * A learner sees the assistant and the first steps until a question was asked, and nothing for teachers.
     */
    public function test_learner(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Tides & salt']);
        $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($user);
        $data = $this->export();
        $this->assertTrue($data['any']);
        $this->assertSame(['Tides & salt'], array_column($data['courses'], 'name'));
        $this->assertStringContainsString('courseid=' . $course->id, $data['steps']['assistant']);
        $this->assertSame('/my/', $data['from']);
        $this->assertStringEndsWith('/local/privateai/index.php', $data['desk']);
        $this->assertSame([false, null], [$data['hasteaching'], $data['admin']]);
        set_user_preference(welcome::HIDDEN, 1);
        $data = $this->export();
        $this->assertSame([null, true], [$data['steps'], $data['canshow']]);
        $DB->insert_record('local_privateai_messages', (object)['userid' => $user->id, 'courseid' => $course->id, 'role' => 'user',
            'mode' => 'tutor', 'content' => 'Why?', 'timecreated' => time()]);
        $data = $this->export();
        $this->assertSame([null, false], [$data['steps'], $data['canshow']]);
        $this->assertCount(1, $data['courses']);
    }

    /**
     * The link to the desk needs the desk and a course with the assistant. A deadline alone is shown without it.
     */
    public function test_desk_link(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertNotSame('', $this->export()['desk']);
        set_config('desk', 0, 'local_privateai');
        $this->assertSame('', $this->export()['desk']);
        set_config('desk', 1, 'local_privateai');
        \local_privateai\local\context_settings::save_overrides(\context_course::instance((int)$course->id), ['feature_chat' => 0]);
        $this->assertSame('', $this->export()['desk']);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame('', $this->export()['desk']);
    }

    /**
     * A course that has switched the assistant off, and a site without Private AI, offer nothing.
     */
    public function test_switched_off(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        \local_privateai\local\context_settings::save_overrides(\context_course::instance((int)$course->id), ['feature_chat' => 0]);
        $data = $this->export();
        $this->assertSame([false, null], [$data['hascourses'], $data['steps']]);
        set_config('enabled', 0, 'local_privateai');
        $this->assertFalse($this->export()['any']);
    }

    /**
     * An exam lockdown takes the links to the assistant away.
     */
    public function test_locked(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setAdminUser();
        \local_privateai\local\policy::set(\local_privateai\local\policy::LOCKDOWN, true);
        $this->setUser($user);
        $data = $this->export();
        $this->assertNotSame('', $data['locked']);
        $this->assertSame([false, null, ''], [$data['hascourses'], $data['steps'], $data['desk']]);
    }

    /**
     * Teachers see their tools, with open questions only of groups they may see.
     */
    public function test_teacher(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $context = \context_course::instance((int)$course->id);
        \local_privateai\local\context_settings::save_overrides($context, ['feature_askteacher' => 1]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $tutor = $gen->create_and_enrol($course, 'teacher');
        $learner = $gen->create_and_enrol($course, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
        $this->setUser($learner);
        \local_privateai\local\teacher_questions::ask($context, (int)$learner->id, 'What is a tide?');

        $this->setUser($teacher);
        $links = array_column($this->export()['teaching'][0]['links'], 'count', 'label');
        $this->assertSame(1, $links['Questions of learners']);
        $this->assertArrayHasKey('Draft quiz questions', $links);
        $this->assertArrayHasKey('Plan a course or a section', $links);
        $this->setUser($tutor);
        $links = array_column($this->export()['teaching'][0]['links'], 'count', 'label');
        $this->assertSame(0, $links['Questions of learners']);
        $this->assertArrayNotHasKey('Plan a course or a section', $links);
    }

    /**
     * Administrators see the state of the site, also when Private AI is off, and no AI server is asked for it.
     */
    public function test_admin(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        set_config('setupcomplete', 1, 'local_privateai');
        $this->setAdminUser();
        $admin = $this->export()['admin'];
        $this->assertTrue($admin['isok']);
        $this->assertSame([], $mock->requests);
        set_config('setupcomplete', 0, 'local_privateai');
        $this->assertFalse($this->export()['admin']['isok']);
        set_config('enabled', 0, 'local_privateai');
        $data = $this->export();
        $this->assertSame([true, false], [$data['any'], $data['on']]);
    }

    /**
     * The block itself renders for a learner and stays empty for a guest.
     */
    public function test_block(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $course = $this->getDataGenerator()->create_course(['fullname' => '<b>Tides</b> n<30']);
        $PAGE->set_url('/my/');
        $PAGE->set_context(\context_system::instance());
        $this->setGuestUser();
        $block = block_instance('privateai_welcome', null, $PAGE);
        $block->page = $PAGE;
        $this->assertSame('', $block->get_content()->text);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $block->content = null;
        $html = $block->get_content()->text;
        $this->assertStringContainsString('First steps', $html);
        $this->assertStringNotContainsString('<b>Tides', $html);
        $this->assertSame(['all' => false, 'my' => true, 'site-index' => true], $block->applicable_formats());
    }

    /**
     * The preference is declared and exported.
     */
    public function test_privacy(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        provider::export_user_preferences((int)$user->id);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
        set_user_preference(welcome::HIDDEN, 1, $user);
        provider::export_user_preferences((int)$user->id);
        $stored = writer::with_context(\context_system::instance())->get_user_preferences('block_privateai_welcome');
        $this->assertSame(get_string('yes'), $stored->{welcome::HIDDEN}->value);
        $collection = provider::get_metadata(new \core_privacy\local\metadata\collection('block_privateai_welcome'));
        $this->assertCount(1, $collection->get_collection());
    }
}
