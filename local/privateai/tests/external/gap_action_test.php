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

namespace local_privateai\external;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(gap_action::class)]
/**
 * The gap radar action through its web service.
 *
 * @covers     \local_privateai\external\gap_action
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gap_action_test extends \advanced_testcase {
    use \local_privateai\testcase_trait;

    /**
     * Managers run the action and see what happened; others are refused.
     */
    public function test_gap_action(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [, , $teacher] = $this->course_with_page();
        $this->setAdminUser();

        $sink = $this->redirectEvents();
        $response = $this->ws('local_privateai_gap_action', ['kind' => 'unindexed']);
        $this->assertFalse($response['error'], json_encode($response));
        $this->assertTrue($response['data']['ok']);
        $this->assertSame(get_string('gap:unindexed_done', 'local_privateai', 1), $response['data']['message']);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_privateai\event\index_sync_requested);
        $this->assertSame('gapunindexed', reset($events)->other['action']);

        $this->assertTrue($this->ws('local_privateai_gap_action', ['kind' => 'connection'])['error']);
        $this->setUser($teacher);
        $this->assertTrue($this->ws('local_privateai_gap_action', ['kind' => 'unindexed'])['error']);
    }
}
