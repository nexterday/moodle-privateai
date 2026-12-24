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

namespace assignfeedback_privateai\external;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\testcase_trait;
use core_external\external_api;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\external\draft_criterion::class)]
/**
 * Drafting through the web service.
 *
 * @covers     \assignfeedback_privateai\external\draft_criterion
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class draft_criterion_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A grader gets a draft for a criterion.
     */
    public function test_execute(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, , $learner] = $this->assignment([], criterion::GUIDE);
        $this->submit($assign, $learner);
        $criterionid = array_key_first(criterion::all($assign));
        $mock->engine->results['draft_feedback'] = self::feedback(['quote' => 'rivers move sand', 'points' => 4.5,
            'feedback' => 'Give more reasons.']);
        $cmid = (int)$assign->get_course_module()->id;
        $result = draft_criterion::execute($cmid, (int)$learner->id, -1, $criterionid);
        $result = external_api::clean_returnvalue(draft_criterion::execute_returns(), $result);
        $this->assertSame('Give more reasons.', $result['text']);
        $this->assertSame('rivers move sand', $result['evidence']);
        $this->assertSame('4.5', $result['points']);
        $this->assertSame('4.5 of 8 points', $result['suggestion']);
        $this->assertFalse($result['approved']);
    }

    /**
     * Who and what is refused.
     *
     * @return array[]
     */
    public static function refused_provider(): array {
        return [
            'learner' => ['learner', 'nopermissions'],
            'somebody else' => ['outsider', 'error:notyourlearner'],
            'no submission' => ['nosubmission', 'error:nosubmission'],
            'unknown criterion' => ['criterion', 'error:nocriterion'],
            'AI off' => ['off', 'error:resting'],
            'no engine' => ['noengine', 'error:resting'],
        ];
    }

    /**
     * Requests that make no sense or are not allowed.
     *
     * @dataProvider refused_provider
     * @param string $case Case.
     * @param string $errorcode Error.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused_provider')]
    public function test_refused(string $case, string $errorcode): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment();
        if ($case !== 'nosubmission') {
            $this->submit($assign, $learner);
        }
        if ($case === 'learner') {
            $this->setUser($learner);
        } else if ($case === 'off') {
            set_config('enabled', 0, 'local_privateai');
        } else if ($case === 'noengine') {
            $DB->delete_records('local_privateai_conns');
            \local_privateai\local\engine::reset();
        }
        $userid = $case === 'outsider' ? (int)$this->getDataGenerator()->create_user()->id : (int)$learner->id;
        try {
            draft_criterion::execute((int)$assign->get_course_module()->id, $userid, -1, $case === 'criterion' ? 999 : 0);
            $this->fail('Exception expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Teachers without access to all groups draft for their own groups only.
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment(['groupmode' => SEPARATEGROUPS]);
        $generator = $this->getDataGenerator();
        $courseid = $assign->get_course()->id;
        $marker = $generator->create_and_enrol($assign->get_course(), 'teacher');
        $this->submit($assign, $learner);
        $generator->create_group_member(['groupid' => $generator->create_group(['courseid' => $courseid])->id,
            'userid' => $learner->id]);
        $generator->create_group_member(['groupid' => $generator->create_group(['courseid' => $courseid])->id,
            'userid' => $marker->id]);
        $this->setUser($marker);
        $this->expectExceptionMessage(get_string('error:notyourlearner', 'assignfeedback_privateai'));
        draft_criterion::execute((int)$assign->get_course_module()->id, (int)$learner->id);
    }
}
