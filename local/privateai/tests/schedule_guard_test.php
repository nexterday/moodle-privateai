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

use local_privateai\local\schedule_guard;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(schedule_guard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(node_guard::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(task\batch_worker::class)]
/**
 * Night-Shift: heavy work waits for the window, and "Run now" lets it go.
 *
 * @covers     \local_privateai\local\schedule_guard
 * @covers     \local_privateai\node_guard
 * @covers     \local_privateai\task\batch_worker
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule_guard_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A time on 21 December 2026 in UTC.
     *
     * @param int $hour Hour.
     * @param int $day Day of the month.
     * @return int
     */
    private static function utc(int $hour, int $day = 21): int {
        return gmmktime($hour, 0, 0, 12, $day, 2026);
    }

    /**
     * Night-Shift on, 22:00 to 06:00 in UTC.
     */
    private function night(): void {
        $this->setTimezone('UTC', 'UTC');
        set_config('nightshift', 1, 'local_privateai');
        set_config('nightshiftstart', 22, 'local_privateai');
        set_config('nightshiftend', 6, 'local_privateai');
    }

    /**
     * The window runs over midnight; switched off, the gate is always open.
     */
    public function test_window(): void {
        $this->resetAfterTest();
        $this->assertTrue(schedule_guard::is_open(self::utc(12)));
        $this->night();
        $this->assertFalse(schedule_guard::is_open(self::utc(12)));
        $this->assertFalse(schedule_guard::is_open(self::utc(6)));
        $this->assertTrue(schedule_guard::is_open(self::utc(22)));
        $this->assertTrue(schedule_guard::is_open(self::utc(5)));
        $this->assertSame(self::utc(22), schedule_guard::next_start(self::utc(12)));
        $this->assertSame(self::utc(23), schedule_guard::next_start(self::utc(23)));
        $this->assertSame('from 22:00 to 06:00', schedule_guard::describe());

        set_config('nightshiftstart', 1, 'local_privateai');
        set_config('nightshiftend', 4, 'local_privateai');
        $this->assertTrue(schedule_guard::is_open(self::utc(2)));
        $this->assertFalse(schedule_guard::is_open(self::utc(4)));
        $this->assertSame(self::utc(1, 22), schedule_guard::next_start(self::utc(4)));
        set_config('nightshiftend', 1, 'local_privateai');
        $this->assertTrue(schedule_guard::is_open(self::utc(12)));
    }

    /**
     * Heavy work outside the window waits for it; "Run now" releases it until the next window.
     */
    public function test_defer_and_run_now(): void {
        global $DB;
        $this->resetAfterTest();
        $this->night();
        $this->expectOutputRegex('/waits for Night-Shift at 2026-12-21 22:00/');
        $task = new task\ocr_run();
        $task->set_custom_data(['x' => 1]);
        $this->assertFalse(schedule_guard::enforce_or_defer($task, 'ocr', self::utc(12)));
        $queued = $DB->get_record('task_adhoc', ['classname' => '\\' . task\ocr_run::class]);
        $this->assertEquals(self::utc(22), $queued->nextruntime);
        $this->assertEquals(['x' => 1, 'nightshift' => self::utc(12)], json_decode($queued->customdata, true));
        $this->assertSame(1, schedule_guard::waiting(self::utc(12)));

        $this->assertSame(1, schedule_guard::run_now(self::utc(13)));
        $this->assertEquals(self::utc(13), $DB->get_field('task_adhoc', 'nextruntime', ['id' => $queued->id]));
        $this->assertSame(0, schedule_guard::waiting(self::utc(13)));
        $this->assertTrue(schedule_guard::is_open(self::utc(20)));
        $this->assertTrue(schedule_guard::enforce_or_defer($task, 'ocr', self::utc(20)));
        // The next day the gate is closed again.
        $this->assertFalse(schedule_guard::is_open(self::utc(12, 22)));

        $task->set_custom_data(['runnow' => true]);
        $this->assertTrue(schedule_guard::enforce_or_defer($task, 'modelpull', self::utc(12, 22)));
        $this->expectException(\coding_exception::class);
        schedule_guard::enforce_or_defer($task, 'unknown');
    }

    /**
     * Jobs that spokes mark as heavy wait; other jobs run at once.
     */
    public function test_heavy_jobs(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->setAdminUser();
        set_config('nightshift', 1, 'local_privateai');
        // A window of one hour that is not now.
        $hour = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('G');
        set_config('nightshiftstart', ($hour + 2) % 24, 'local_privateai');
        set_config('nightshiftend', ($hour + 3) % 24, 'local_privateai');

        $this->expectOutputRegex('/heavy work \(grading\) waits for Night-Shift/');
        $heavy = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Grade this'], null, ['heavy' => 'grading']);
        $light = api::enqueue_job('local_privateai', 'complete', ['prompt' => 'Say hi']);
        $this->runAdhocTasks(task\batch_worker::class);
        $this->assertSame(api::JOB_DONE, api::get_job($light)->status);
        $this->assertSame(api::JOB_QUEUED, api::get_job($heavy)->status);
        $this->assertSame(1, schedule_guard::waiting());

        schedule_guard::run_now();
        $this->runAdhocTasks(task\batch_worker::class);
        $this->assertSame(api::JOB_DONE, api::get_job($heavy)->status);

        $this->expectException(\coding_exception::class);
        api::enqueue_job('local_privateai', 'complete', [], null, ['heavy' => 'party']);
    }

    /**
     * Tasks of other plugins ask the API whether they may run, and wait for a pause, a worker node or Night-Shift.
     */
    public function test_may_run(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        $this->expectOutputRegex('/task queued again/');
        $task = new task\ocr_run();
        $task->set_component('mod_example');
        $task->set_custom_data(['x' => 1]);
        $this->assertTrue(api::may_run($task));
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => 'mod_example']));

        local\policy::set('pause', true);
        $this->assertFalse(api::may_run($task));
        $copy = $DB->get_record('task_adhoc', ['component' => 'mod_example'], '*', MUST_EXIST);
        $this->assertSame('{"x":1}', $copy->customdata);
        local\policy::set('pause', false);

        set_config('allowed_worker_nodes', 'some-other-node', 'local_privateai');
        $this->assertFalse(api::may_run($task));
        set_config('allowed_worker_nodes', '', 'local_privateai');

        $hour = (int)(new \DateTimeImmutable('now', \core_date::get_server_timezone_object()))->format('G');
        set_config('nightshift', 1, 'local_privateai');
        set_config('nightshiftstart', ($hour + 2) % 24, 'local_privateai');
        set_config('nightshiftend', ($hour + 3) % 24, 'local_privateai');
        $this->assertTrue(api::may_run($task), 'Light work does not wait.');
        $this->assertFalse(api::may_run($task, ['heavy' => 'video']));
        $this->assertSame(3, $DB->count_records('task_adhoc', ['component' => 'mod_example']));
    }
}
