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

namespace local_aitranslate\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_aitranslate\local\translations;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aitranslate\privacy\provider::class)]
/**
 * Teachers are named in translations, and can be forgotten.
 *
 * @covers     \local_aitranslate\privacy\provider
 * @package    local_aitranslate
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
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        [$one, $two] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        $DB->insert_record(translations::ITEMS, (object)['courseid' => $course->id, 'cmid' => $page->cmid, 'lang' => 'de',
            'status' => 'draft', 'userid' => $one->id, 'approvedby' => $two->id, 'timeapproved' => 5, 'timecreated' => 4,
            'timemodified' => 5]);
        $c = translations::COMPONENT;
        $this->assertCount(1, provider::get_metadata(new collection($c))->get_collection());
        $context = \context_module::instance($page->cmid);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid((int)$two->id)->get_contextids());
        $userlist = new userlist($context, $c);
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$one->id, $two->id], $userlist->get_userids());
        provider::export_user_data(new approved_contextlist($two, $c, [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('translations', $c)]);
        $this->assertNull($data->translations[0]['asked']);
        $this->assertNotNull($data->translations[0]['approved']);

        provider::delete_data_for_users(new approved_userlist($context, $c, [$one->id]));
        $item = $DB->get_record(translations::ITEMS, []);
        $this->assertEquals([0, $two->id], [$item->userid, $item->approvedby]);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertEquals(0, $DB->get_field(translations::ITEMS, 'approvedby', []));
    }
}
