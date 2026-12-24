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

namespace local_aivideo;

use local_aivideo\local\job_log;
use local_aivideo\local\jobs;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\event\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\task\cleanup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\task\recover_jobs::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\hook_callbacks::class)]
/**
 * Schema, events, housekeeping and the connection to the hub.
 *
 * @covers     \local_aivideo\event\base
 * @covers     \local_aivideo\task\cleanup
 * @covers     \local_aivideo\task\recover_jobs
 * @covers     \local_aivideo\hook_callbacks
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class plugin_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * The installed tables match install.xml.
     */
    public function test_schema(): void {
        global $DB;
        $xmldb = new \xmldb_file(__DIR__ . '/../db/install.xml');
        $this->assertTrue($xmldb->loadXMLStructure());
        $tables = $xmldb->getStructure()->getTables();
        $this->assertCount(8, $tables);
        foreach ($tables as $table) {
            $fields = array_map(fn($field) => $field->getName(), $table->getFields());
            $this->assertEqualsCanonicalizing($fields, array_keys($DB->get_columns($table->getName())));
        }
    }

    /**
     * Every event has a name, a description and an address.
     */
    public function test_events(): void {
        $this->resetAfterTest();
        [$course, , $teacher] = $this->course();
        $job = $this->generator()->create_job(['courseid' => $course->id, 'userid' => $teacher->id]);
        $names = ['job_created', 'job_cancelled', 'job_restarted', 'job_finished', 'job_deleted', 'storyboard_ready',
            'storyboard_reopened', 'storyboard_updated', 'video_requested'];
        foreach ($names as $name) {
            $class = '\\local_aivideo\\event\\' . $name;
            $sink = $this->redirectEvents();
            $class::create_from_job($job, (int)$teacher->id, ['success' => true])->trigger();
            $event = $sink->get_events()[0];
            $sink->close();
            $this->assertStringNotContainsString('[[', $class::get_name());
            $this->assertStringContainsString("The user with id '{$teacher->id}'", $event->get_description());
            $address = preg_match('/^(storyboard|video)/', $name) ? 'storyboard.php?id=' . $job->id : 'courseid=' . $course->id;
            $this->assertStringContainsString($address, $event->get_url()->out(false));
            $this->assertEquals($teacher->id, $event->relateduserid);
        }
        $this->assertTrue(event\job_created::create_from_job($job, 0)->other['automatic']);
    }

    /**
     * Old notes and unsuccessful jobs go, results stay.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        [$course] = $this->course();
        $old = ['courseid' => $course->id, 'timemodified' => time() - 100 * DAYSECS];
        $ready = $this->generator()->create_job($old + ['status' => jobs::READY]);
        $failed = $this->generator()->create_job($old + ['status' => jobs::FAILED]);
        $recent = $this->generator()->create_job(['courseid' => $course->id, 'status' => jobs::FAILED]);
        $lost = $this->generator()->create_job(['courseid' => $course->id, 'status' => jobs::READY]);
        $DB->set_field(jobs::TABLE, 'contextid', 999999, ['id' => $lost->id]);
        job_log::add($ready->id, 'ready', 'old');
        $DB->set_field('local_aivideo_logs', 'timecreated', time() - 100 * DAYSECS);
        job_log::add($ready->id, 'ready', 'new');

        $this->expectOutputRegex('/removed 1 old jobs and 1 jobs without.*0 interrupted jobs/s');
        (new task\cleanup())->execute();
        (new task\recover_jobs())->execute();
        $this->assertEquals([$ready->id, $recent->id], $DB->get_fieldset_select(jobs::TABLE, 'id', '1 = 1 ORDER BY id'));
        $this->assertSame(['new'], $DB->get_fieldset_select('local_aivideo_logs', 'message', '1 = 1'));
        $this->assertNull(jobs::get($failed->id));
    }

    /**
     * The hub knows the plugin.
     */
    public function test_registered_with_hub(): void {
        \local_privateai\hook\register_extensions::reset();
        $clients = \local_privateai\hook\register_extensions::dispatch_once()->get_clients();
        $this->assertSame(get_string('client:about', 'local_aivideo'), $clients['local_aivideo']);
    }
}
