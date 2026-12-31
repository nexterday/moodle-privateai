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

namespace local_privateai;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(tool\missing_submissions::class)]
/**
 * Who has not handed in: only what the teacher who asks could look up in the assignment.
 *
 * @covers     \local_privateai\tool\missing_submissions
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class missing_submissions_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass[] People by first name. */
    private array $people = [];

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['fullname' => 'Statistics A & B']);
        $roles = ['Emma' => 'student', 'James' => 'student', 'Ann' => 'student', 'Olga' => 'editingteacher', 'Theo' => 'teacher'];
        foreach ($roles as $name => $role) {
            $this->people[$name] = $generator->create_and_enrol($this->course, $role, ['firstname' => $name, 'lastname' => 'Test']);
        }
        // Names from an outside directory can hold anything.
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->people['Ann']->id]);
    }

    /**
     * An assignment that Emma has handed in, and James has only begun.
     *
     * @param array $data More settings.
     * @return \stdClass
     */
    private function assignment(array $data = []): \stdClass {
        global $DB;
        $assign = $this->getDataGenerator()->create_module('assign', $data + ['course' => $this->course->id,
            'name' => 'Report A & B', 'submissiondrafts' => 1, 'assignsubmission_onlinetext_enabled' => 1]);
        foreach (['Emma' => 'submitted', 'James' => 'draft'] as $name => $status) {
            $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission(['cmid' => $assign->cmid,
                'userid' => $this->people[$name]->id, 'onlinetext' => 'My report']);
            $DB->set_field('assign_submission', 'status', $status, ['assignment' => $assign->id,
                'userid' => $this->people[$name]->id]);
        }
        return $assign;
    }

    /**
     * What somebody gets to hear.
     *
     * @param string $name Who asks.
     * @param array $arguments Arguments of the model.
     * @return array
     */
    private function ask(string $name, array $arguments = []): array {
        $user = $this->people[$name];
        $this->setUser($user);
        return (new tool\missing_submissions())->execute($arguments, (int)$user->id, (int)$this->course->id);
    }

    /**
     * A draft does not count as handed in.
     */
    public function test_teacher(): void {
        $this->assignment();
        $result = $this->ask('Olga');
        $this->assertSame('Statistics A & B', $result['course']);
        $this->assertSame(['Report A & B', 3, 2], [$result['assignments'][0]['assignment'],
            $result['assignments'][0]['students'], $result['assignments'][0]['missing']]);
        $this->assertEqualsCanonicalizing(['James Test', '<b>Ann</b> Test'], $result['assignments'][0]['missing_names']);
    }

    /**
     * Learners get nothing, whatever the model asks for them.
     */
    public function test_learner(): void {
        $this->assignment();
        $this->assertSame(['error' => 'not allowed'], $this->ask('Emma'));
        $this->assertFalse((new tool\missing_submissions())->is_available((int)$this->people['Emma']->id, (int)$this->course->id));
        $this->assertFalse((new tool\missing_submissions())->is_available((int)get_admin()->id, (int)SITEID));
        set_config('tool_missing', 0, 'local_privateai');
        $this->assertSame(['error' => 'not allowed'], $this->ask('Olga'));
    }

    /**
     * Anonymous work stays anonymous: the names of the others would give the writers away. Teams are not counted as people.
     */
    public function test_anonymous_and_teams(): void {
        $this->assignment(['blindmarking' => 1]);
        $result = $this->ask('Olga')['assignments'][0];
        $this->assertSame([2, []], [$result['missing'], $result['missing_names']]);
        $this->assignment(['name' => 'Team work', 'teamsubmission' => 1]);
        $result = $this->ask('Olga', ['assignment' => 'TEAM'])['assignments'];
        $this->assertCount(1, $result);
        $this->assertSame(['unknown (team submission)', []], [$result[0]['missing'], $result[0]['missing_names']]);
    }

    /**
     * In separate groups, an assistant hears about the own group. A group that is only for messages is none.
     */
    public function test_separate_groups(): void {
        $this->assignment(['groupmode' => SEPARATEGROUPS]);
        $this->assertSame([], $this->ask('Theo')['assignments']);
        $chat = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        foreach ($this->people as $user) {
            groups_add_member($chat, $user);
        }
        $this->assertSame([], $this->ask('Theo')['assignments']);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $this->people['Theo']);
        groups_add_member($group, $this->people['James']);
        $this->assertSame(['James Test'], $this->ask('Theo')['assignments'][0]['missing_names']);
        $this->assertCount(2, $this->ask('Olga')['assignments'][0]['missing_names']);
    }

    /**
     * Only what is due, only what can be seen, and nobody whose place in the course has ended.
     */
    public function test_what_counts(): void {
        global $DB;
        $this->assignment(['name' => 'Without a date']);
        $this->assignment(['name' => 'Next week', 'duedate' => time() + WEEKSECS]);
        $late = $this->assignment(['name' => 'Last week', 'duedate' => time() - WEEKSECS]);
        $names = fn(string $who, array $arguments): array =>
            array_column($this->ask($who, $arguments)['assignments'], 'assignment');
        $this->assertSame(['Last week'], $names('Olga', ['only_past_due' => true]));
        $this->assertCount(3, $names('Olga', []));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->people['James']->id]);
        $this->assertSame(
            ['<b>Ann</b> Test'],
            $this->ask('Olga', ['only_past_due' => true])['assignments'][0]['missing_names']
        );
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $role, \context_module::instance($late->cmid)->id, true);
        $this->assertSame([], $names('Theo', ['only_past_due' => true]));
        $this->assertCount(2, $names('Theo', []));
    }
}
