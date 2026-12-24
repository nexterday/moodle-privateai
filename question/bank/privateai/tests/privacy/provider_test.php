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

namespace qbank_privateai\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use qbank_privateai\local\jobs;
use qbank_privateai\testcase_trait;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\privacy\provider::class)]
/**
 * Privacy requests for questions that were written and checks.
 *
 * @covers     \qbank_privateai\privacy\provider
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    use testcase_trait;

    /**
     * A question bank with a job of each kind.
     *
     * @return array Context and teacher.
     */
    private function filled(): array {
        $this->mock();
        [$context, $teacher] = $this->bank();
        $this->write_job($context, $teacher, ['topic' => 'Sand']);
        jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        return [$context, $teacher];
    }

    /**
     * Everything stored is declared.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new collection('qbank_privateai'))->get_collection();
        $this->assertCount(4, $items);
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'qbank_privateai'));
            foreach ($item->get_privacy_fields() ?? [] as $name) {
                $this->assertTrue(get_string_manager()->string_exists($name, 'qbank_privateai'));
            }
        }
    }

    /**
     * People see what they asked for.
     */
    public function test_export(): void {
        [$context, $teacher] = $this->filled();
        $userlist = new userlist($context, 'qbank_privateai');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$teacher->id], $userlist->get_userids());
        $contexts = provider::get_contexts_for_userid((int)$teacher->id)->get_contextids();
        $this->assertEquals([$context->id], $contexts);
        provider::export_user_data(new approved_contextlist($teacher, 'qbank_privateai', $contexts));
        $data = writer::with_context($context)->get_data(['Private AI questions']);
        $this->assertSame(['write', 'check'], array_column($data->jobs, 'kind'));
        $this->assertStringContainsString('Sand', $data->jobs[0]['params']);
    }

    /**
     * Data can be deleted by person and by context.
     */
    public function test_delete(): void {
        global $DB;
        [$context, $teacher] = $this->filled();
        $other = $this->getDataGenerator()->create_user();
        provider::delete_data_for_user(new approved_contextlist($other, 'qbank_privateai', [$context->id]));
        provider::delete_data_for_users(new approved_userlist($context, 'qbank_privateai', [$other->id]));
        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame(2, $DB->count_records(jobs::TABLE));
        provider::delete_data_for_user(new approved_contextlist($teacher, 'qbank_privateai', [$context->id]));
        $this->assertSame(0, $DB->count_records(jobs::TABLE));
        jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        provider::delete_data_for_users(new approved_userlist($context, 'qbank_privateai', [$teacher->id]));
        $this->assertSame(0, $DB->count_records(jobs::TABLE));
        jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records(jobs::TABLE));
    }
}
