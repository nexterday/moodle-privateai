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

namespace qbank_privateai;

use qbank_privateai\form\write_form;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\navigation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\plugin_feature::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\form\write_form::class)]
/**
 * Teachers and administrators find the plugin, and the form checks what is asked for.
 *
 * @covers     \qbank_privateai\hook_callbacks
 * @covers     \qbank_privateai\navigation
 * @covers     \qbank_privateai\plugin_feature
 * @covers     \qbank_privateai\form\write_form
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Administrators find the plugin in the hub.
     */
    public function test_registered(): void {
        $this->mock();
        $this->assertTrue(\local_privateai\api::is_client_enabled('qbank_privateai'));
        $hook = new \local_privateai\hook\register_extensions();
        hook_callbacks::register_extensions($hook);
        $this->assertArrayHasKey('qbank_privateai', $hook->get_clients());
    }

    /**
     * The question bank has an entry for those who may use it.
     */
    public function test_navigation(): void {
        $node = (new plugin_feature())->get_navigation_node();
        $this->assertSame('Write questions with AI', $node->get_navigation_title());
        $this->assertSame(['qbank/privateai:generate'], $node->get_navigation_capabilities());
        $this->assertStringContainsString('write.php', $node->get_navigation_url()->out(false));
        $this->assertSame('privateai', $node->get_navigation_key());
    }

    /**
     * The menu of a quiz offers the check to teachers only.
     */
    public function test_quiz_menu(): void {
        $this->mock();
        [$context, , $page] = $this->bank();
        $this->assertTrue($this->has_entry($context->instanceid));
        $this->assertFalse($this->has_entry((int)$page->cmid));
        set_config('enabled', 0, 'local_privateai');
        $this->assertFalse($this->has_entry($context->instanceid));
        set_config('enabled', 1, 'local_privateai');
        $course = get_course($context->get_course_context()->instanceid);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->assertFalse($this->has_entry($context->instanceid));
    }

    /**
     * Whether the menu of an activity has the entry.
     *
     * @param int $cmid Course module.
     * @return bool
     */
    private function has_entry(int $cmid): bool {
        global $PAGE;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $PAGE->set_cm($cm, $course);
        \core\di::get(\core\hook\manager::class)->dispatch(
            new \core\hook\output\before_http_headers($PAGE->get_renderer('core'))
        );
        return (bool)$PAGE->secondarynav->get('qbank_privateai_check');
    }

    /**
     * Requests need material, questions and levels.
     *
     * @dataProvider requests
     * @param array $data Fields.
     * @param string[] $errors Fields with an error.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('requests')]
    public function test_form(array $data, array $errors): void {
        $this->mock();
        [, , $page] = $this->bank();
        $data += ['cmids' => [], 'topic' => '', 'count_multichoice' => 0, 'count_essay' => 0, 'level_apply' => 0];
        $form = new write_form(null, ['activities' => [(int)$page->cmid => 'Rivers'], 'types' => ['multichoice', 'essay']]);
        $this->assertEqualsCanonicalizing($errors, array_keys($form->validation($data, [])));
    }

    /**
     * Requests.
     *
     * @return array[]
     */
    public static function requests(): array {
        $good = ['topic' => 'Rivers', 'count_multichoice' => 2, 'level_apply' => 1];
        return [
            'complete' => [$good, []],
            'no material' => [['topic' => ' '] + $good, ['topic']],
            'unknown activity' => [['topic' => '', 'cmids' => [5]] + $good, ['topic']],
            'no questions' => [['count_multichoice' => 0] + $good, ['count_multichoice']],
            'too many questions' => [['count_multichoice' => 20, 'count_essay' => 11] + $good, ['count_multichoice']],
            'no levels' => [['level_apply' => 0] + $good, ['level_remember']],
        ];
    }

    /**
     * What was sent reaches the job in a clean form.
     */
    public function test_form_request(): void {
        $this->mock();
        [, , $page] = $this->bank();
        $custom = ['activities' => [(int)$page->cmid => 'Rivers'], 'types' => ['multichoice', 'essay']];
        $this->assertNull((new write_form(null, $custom))->get_request());
        write_form::mock_submit(['cmids' => [$page->cmid], 'topic' => ' Sand ', 'count_multichoice' => 3, 'count_essay' => 0,
            'level_remember' => 0, 'level_understand' => 0, 'level_apply' => 1, 'level_analyse' => 0, 'level_evaluate' => 0,
            'level_create' => 0]);
        $this->assertSame(['cmids' => [(int)$page->cmid], 'topic' => 'Sand', 'counts' => ['multichoice' => 3],
            'levels' => ['apply']], (new write_form(null, $custom))->get_request());
    }
}
