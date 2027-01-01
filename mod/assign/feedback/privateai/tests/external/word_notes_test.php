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

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\external\word_notes::class)]
/**
 * Drafting through the web service.
 *
 * @covers     \assignfeedback_privateai\external\word_notes
 * @package    assignfeedback_privateai
 * @copyright  2027 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class word_notes_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Notes become sentences, the engine never gets the work, and nothing is stored.
     */
    public function test_execute(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, , $learner] = $this->assignment([], criterion::RUBRIC);
        $this->submit($assign, $learner);
        $criterionid = array_key_first(criterion::all($assign));
        $mock->engine->results['word_notes'] = ['sentences' => [
            ['note' => 'p<0.05 ok', 'text' => 'Your test with p<0.05 & more is fine.', 'check' => false],
            ['note' => 'graph?', 'text' => 'The graph is unclear.'],
            ['note' => 'empty', 'text' => ' ', 'check' => false],
            'nonsense',
        ], 'missing' => ['who?', 3]];
        $result = word_notes::execute(
            (int)$assign->get_course_module()->id,
            (int)$learner->id,
            " p<0.05 ok, graph? ",
            $criterionid
        );
        $result = external_api::clean_returnvalue(word_notes::execute_returns(), $result);
        $this->assertSame([
            ['note' => 'p<0.05 ok', 'text' => 'Your test with p<0.05 & more is fine.', 'check' => false],
            // Without a clear answer the teacher is asked to look.
            ['note' => 'graph?', 'text' => 'The graph is unclear.', 'check' => true],
        ], $result['sentences']);
        $this->assertSame(['who?'], $result['missing']);
        $this->assertSame(
            ['notes' => 'p<0.05 ok, graph?', 'title' => 'Rivers', 'criterion' => 'Use of sources', 'language' => 'en'],
            self::input($mock)
        );
        $this->assertSame(0, $DB->count_records(\assignfeedback_privateai\local\drafts::TABLE));
    }

    /**
     * The language of the course decides, and notes need no submission.
     */
    public function test_language(): void {
        global $SESSION;
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, , $learner] = $this->assignment();
        $SESSION->lang = 'de_du';
        word_notes::execute((int)$assign->get_course_module()->id, (int)$learner->id, 'gut');
        $this->assertContains(self::input($mock)['language'], ['de', 'en']);
        $this->assertSame('', self::input($mock)['criterion']);
        $assign->get_course()->lang = 'fr_ca';
        \assignfeedback_privateai\local\word_notes::write($assign, criterion::all($assign)[0], 'bien', 2);
        $this->assertSame('fr', self::input($mock)['language']);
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
            'no notes' => ['empty', 'error:nonotes'],
            'too long' => ['long', 'error:longnotes'],
            'unknown criterion' => ['criterion', 'error:nocriterion'],
            'switched off in the assignment' => ['disabled', 'error:notenabled'],
            'AI off' => ['off', 'error:resting'],
            'older engine' => ['oldengine', 'error:resting'],
            'no usable answer' => ['noanswer', 'error:noanswer'],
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
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, , $learner] = $this->assignment($case === 'disabled' ? ['assignfeedback_privateai_enabled' => 0] : []);
        if ($case === 'learner') {
            $this->setUser($learner);
        } else if ($case === 'off') {
            set_config('enabled', 0, 'local_privateai');
        } else if ($case === 'oldengine') {
            $this->connect_older_engine($mock);
        } else if ($case === 'noanswer') {
            $mock->engine->results['word_notes'] = ['sentences' => [], 'missing' => ['good']];
        }
        $userid = $case === 'outsider' ? (int)$this->getDataGenerator()->create_user()->id : (int)$learner->id;
        $notes = match ($case) {
            'empty' => " \n ",
            'long' => str_repeat('ä', 4001),
            default => 'good',
        };
        try {
            word_notes::execute((int)$assign->get_course_module()->id, $userid, $notes, $case === 'criterion' ? 999 : 0);
            $this->fail('Exception expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Teachers without access to all groups write for their own groups only.
     */
    public function test_separate_groups(): void {
        $this->resetAfterTest();
        $this->mock();
        [$assign, , $learner] = $this->assignment(['groupmode' => SEPARATEGROUPS]);
        $generator = $this->getDataGenerator();
        $course = ['courseid' => $assign->get_course()->id];
        $marker = $generator->create_and_enrol($assign->get_course(), 'teacher');
        $generator->create_group_member(['groupid' => $generator->create_group($course)->id, 'userid' => $learner->id]);
        $generator->create_group_member(['groupid' => $generator->create_group($course)->id, 'userid' => $marker->id]);
        $this->setUser($marker);
        $this->expectExceptionMessage(get_string('error:notyourlearner', 'assignfeedback_privateai'));
        word_notes::execute((int)$assign->get_course_module()->id, (int)$learner->id, 'good');
    }
}
