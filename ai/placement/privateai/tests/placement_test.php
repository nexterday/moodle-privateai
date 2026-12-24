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

namespace aiplacement_privateai;

use aiplacement_privateai\local\gate;
use core_ai\aiactions\explain_text;
use core_ai\aiactions\summarise_text;
use core_ai\manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/privateai/tests/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(placement::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(gate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\study::class)]
/**
 * Study buttons: who sees them, where, and what the server refuses.
 *
 * @covers     \aiplacement_privateai\placement
 * @covers     \aiplacement_privateai\hook_callbacks
 * @covers     \aiplacement_privateai\local\gate
 * @covers     \aiplacement_privateai\external\study
 * @package    aiplacement_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placement_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /** @var string[] Every button. */
    private const ALL = ['summary', 'explain', 'flashcards', 'practice'];

    /** @var \local_privateai\local\mock_backend Stand-in for the AI server. */
    private $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \cm_info Page in the course. */
    private \cm_info $cm;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Learner. */
    private \stdClass $student;

    /**
     * A course with a page that is in the search index, and the placement switched on.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
        [$this->course, $this->cm, $this->teacher, $this->student] = $this->course_with_page();
        $this->pai()->create_chunk(['courseid' => $this->course->id, 'cmid' => $this->cm->id, 'sourcetype' => 'page',
            'chunktext' => 'The median is robust against outliers.']);
        \core\plugininfo\aiplacement::enable_plugin('privateai', 1);
    }

    /**
     * Ask for study material.
     *
     * @param string $tool Study tool.
     * @param \context|null $context Activity, the page by default.
     * @return array Response.
     */
    private function study(string $tool, ?\context $context = null): array {
        return $this->ws('aiplacement_privateai_study', ['contextid' => ($context ?? $this->cm->context)->id, 'tool' => $tool]);
    }

    /**
     * Learners and teachers of the course get the buttons, nobody else.
     */
    public function test_people(): void {
        $context = $this->cm->context;
        $this->assertSame(self::ALL, gate::tools($context, (int)$this->student->id));
        $this->assertSame(self::ALL, gate::tools($context, (int)$this->teacher->id));
        $this->assertSame([], gate::tools($context, (int)$this->getDataGenerator()->create_user()->id));
        $this->assertSame([], gate::tools($context, (int)guest_user()->id));
        // Each of the two capabilities is needed.
        $role = (int)$GLOBALS['DB']->get_field('role', 'id', ['shortname' => 'student']);
        foreach (['aiplacement/privateai:use', 'local/privateai:use'] as $capability) {
            assign_capability($capability, CAP_PROHIBIT, $role, $context->id, true);
            $this->assertSame([], gate::tools($context, (int)$this->student->id), $capability);
            $this->assertSame(self::ALL, gate::tools($context, (int)$this->teacher->id));
            unassign_capability($capability, $role, $context->id);
        }
        $this->assertSame(self::ALL, gate::tools($context, (int)$this->student->id));
    }

    /**
     * Only activities people read have buttons, and only on their main page.
     */
    public function test_places(): void {
        $userid = (int)$this->student->id;
        foreach (['quiz', 'assign', 'forum'] as $name) {
            $module = $this->getDataGenerator()->create_module($name, ['course' => $this->course->id]);
            $this->assertSame([], gate::tools(\context_module::instance($module->cmid), $userid), $name);
        }
        $this->assertSame([], gate::tools(\context_course::instance($this->course->id), $userid));

        $this->setUser($this->student);
        $page = new \moodle_page();
        $page->set_cm($this->cm);
        $page->set_pagelayout('incourse');
        $page->set_pagetype('mod-page-view');
        $data = hook_callbacks::bar_data($page, $userid);
        $this->assertSame(self::ALL, array_column($data['tools'], 'tool'));
        $this->assertSame('', $data['resting']);
        // A pause shows its message in place of the buttons.
        \local_privateai\local\policy::set('pause', true);
        $this->assertNotSame('', hook_callbacks::bar_data($page, $userid)['resting']);
        if (method_exists($page, 'set_ai_visibility_hint')) {
            $page->set_ai_visibility_hint(false);
            $this->assertNull(hook_callbacks::bar_data($page, $userid));
            $page->set_ai_visibility_hint(true);
        }
        $page->set_pagetype('mod-page-mod');
        $this->assertNull(hook_callbacks::bar_data($page, $userid));
        $page->set_pagetype('mod-page-view');
        $page->set_pagelayout('embedded');
        $this->assertNull(hook_callbacks::bar_data($page, $userid));
    }

    /**
     * Every switch works, on the page and for a request from elsewhere.
     */
    public function test_switches(): void {
        global $DB;
        $context = $this->cm->context;
        $userid = (int)$this->student->id;
        $manager = \core\di::get(manager::class);
        manager::user_policy_accepted($userid, $context->id);
        $this->setUser($this->student);

        // Moodle 6.0 wants the class, earlier versions its short name.
        $action = $GLOBALS['CFG']->branch >= 600 ? \core_ai\aiactions\summarise_text::class : 'summarise_text';
        $manager->set_action_state(gate::COMPONENT, $action, 0);
        set_config('practice', 0, gate::COMPONENT);
        $this->assertSame(['explain', 'flashcards'], gate::tools($context, $userid));
        foreach (['summary', 'practice', 'map'] as $tool) {
            $this->assertSame('error:notavailable', $this->study($tool)['exception']->errorcode, $tool);
        }
        $this->assertFalse($this->study('explain')['error']);
        $manager->set_action_state(gate::COMPONENT, $action, 1);
        set_config('practice', 1, gate::COMPONENT);

        if (method_exists($manager, 'is_action_enabled_in_context')) {
            $actions = json_encode([$action => 1, str_replace('summarise', 'explain', $action) => 0]);
            $DB->set_field('course_modules', 'enabledaiactions', $actions, ['id' => $this->cm->id]);
            $this->assertSame(['summary'], gate::tools($context, $userid));
            $DB->set_field('course_modules', 'enabledaiactions', null, ['id' => $this->cm->id]);
            $DB->set_field('course', 'enableaitools', 0, ['id' => $this->course->id]);
            $this->assertSame([], gate::tools($context, $userid));
            $DB->set_field('course', 'enableaitools', 1, ['id' => $this->course->id]);
        }

        \local_privateai\local\clients::set_policy(gate::COMPONENT, ['enabled' => 0]);
        $this->assertSame([], gate::tools($context, $userid));
        \local_privateai\local\clients::set_policy(gate::COMPONENT, ['enabled' => 1]);
        $this->assertSame(self::ALL, gate::tools($context, $userid));

        \core\plugininfo\aiplacement::enable_plugin('privateai', 0);
        $this->assertSame([], gate::tools($context, $userid));
        $this->assertSame('error:notavailable', $this->study('explain')['exception']->errorcode);
    }

    /**
     * The result holds the text and its source, and counts for this plugin.
     */
    public function test_study(): void {
        global $DB;
        $this->setUser($this->student);
        // Nothing happens before the person accepted the policy.
        $this->assertSame('error:policy', $this->study('summary')['exception']->errorcode);
        $this->assertSame(0, $DB->count_records('local_privateai_usage', ['component' => gate::COMPONENT]));

        manager::user_policy_accepted((int)$this->student->id, $this->cm->context->id);
        $this->mock->answer = 'The **median** resists outliers [1].<script>alert(1)</script>';
        $response = $this->study('summary');
        $this->assertFalse($response['error'], json_encode($response));
        $html = $response['data']['html'];
        $this->assertStringContainsString('<strong>median</strong>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('>Test source</a>', $html);
        $this->assertTrue($DB->record_exists('local_privateai_usage', ['component' => gate::COMPONENT,
            'userid' => $this->student->id]));

        $this->mock->structured = [
            ['cards' => [['front' => 'Is n<30 small?', 'back' => 'Yes, <b>small']]],
            ['questions' => [['question' => 'Is 2<3?', 'options' => ['<i>Yes', 'No', 'Maybe', 'Never'], 'correct' => 0,
                'explanation' => 'Because 2<3.']]],
        ];
        $html = $this->study('flashcards')['data']['html'];
        $this->assertStringContainsString('Is n&lt;30 small?', $html);
        $this->assertStringContainsString('Yes, &lt;b&gt;small', $html);
        $html = $this->study('practice')['data']['html'];
        $this->assertStringContainsString('Is 2&lt;3?', $html);
        $this->assertStringContainsString('&lt;i&gt;Yes', $html);
    }

    /**
     * What a learner cannot open gives no material, and an open quiz attempt stops everything.
     */
    public function test_refused(): void {
        $userid = (int)$this->student->id;
        manager::user_policy_accepted($userid, $this->cm->context->id);
        $this->setUser($this->student);

        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $response = $this->study('summary', \context_module::instance($quiz->cmid));
        $this->assertSame('error:notavailable', $response['exception']->errorcode);
        $this->insert_open_attempt((int)$quiz->id, $userid);
        $this->assertSame('error:assessmentactive', $this->study('summary')['exception']->errorcode);
        $GLOBALS['DB']->delete_records('quiz_attempts');
        $this->assertFalse($this->study('summary')['error']);

        set_coursemodule_visible($this->cm->id, 0);
        $this->assertTrue($this->study('summary')['error']);

        $other = $this->getDataGenerator()->create_user();
        manager::user_policy_accepted((int)$other->id, $this->cm->context->id);
        $this->setUser($other);
        $this->assertTrue($this->study('summary')['error']);
    }

    /**
     * Moodle learns about the two actions it knows. The editor must not get a button from here, and the form of an activity
     * no field twice.
     */
    public function test_actions_for_moodle(): void {
        $this->assertSame([summarise_text::class, explain_text::class], placement::get_action_list());
        $context = $this->cm->context;
        $this->assertTrue(placement::is_available_in_context($context));
        $this->assertFalse(placement::is_available_in_context(\context_system::instance()));
        $this->setUser($this->teacher);
        $actions = placement::get_actions_available($context, false);
        $this->assertSame(['summarise_text', 'explain_text'], array_column($actions, 'action'));

        if (!method_exists(\core_ai\placement::class, 'get_actions_available')) {
            return;
        }
        \core\plugininfo\aiplacement::enable_plugin('courseassist', 1);
        \core\di::get(manager::class)->create_provider_instance(
            classname: \aiprovider_openai\provider::class,
            name: 'Provider of core',
            enabled: true,
            config: ['apikey' => 'none']
        );
        $names = array_column(manager::get_placement_actions_available($context, false), 'action');
        $this->assertSame($names, array_values(array_unique($names)));
        $this->assertContains('summarise_text', $names);
    }
}
