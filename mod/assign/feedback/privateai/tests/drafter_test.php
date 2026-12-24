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

namespace assignfeedback_privateai;

use assignfeedback_privateai\local\criterion;
use assignfeedback_privateai\local\drafter;
use assignfeedback_privateai\local\drafts;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\drafter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\drafts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\event\draft_created::class)]
/**
 * Drafts are made per criterion and stored for graders.
 *
 * @covers     \assignfeedback_privateai\local\drafter
 * @covers     \assignfeedback_privateai\local\drafts
 * @covers     \assignfeedback_privateai\event\draft_created
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class drafter_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A draft for a criterion of a rubric.
     */
    public function test_rubric(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher, $learner] = $this->assignment(
            ['assignfeedback_privateai_guidance' => 'Look for erosion.'],
            criterion::RUBRIC
        );
        $submission = $this->submit($assign, $learner);
        $criteria = criterion::all($assign);
        $criterion = reset($criteria);
        $mock->engine->results['draft_feedback'] = self::feedback(['quote' => 'As Miller shows', 'level' => 2, 'points' => null,
            'feedback' => ' You use one source. ']);
        $sink = $this->redirectEvents();
        $draft = (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft($criterion);

        $this->assertSame('You use one source.', $draft->draft);
        $this->assertSame('As Miller shows', $draft->evidence);
        $this->assertSame('One source', $criterion->levels[$draft->suggestedlevel]['text']);
        $this->assertNull($draft->suggestedscore);
        $this->assertSame(drafts::DRAFT, $draft->status);
        $this->assertSame((int)$teacher->id, $draft->draftedby);

        $input = self::input($mock);
        $this->assertSame(['rubric', 'Rivers', 'Look for erosion.', 'As Miller shows, rivers move sand and stones.'], [
            $input['method'], $input['title'], $input['notes'], $input['work']]);
        $this->assertStringContainsString('Explain how rivers shape a valley.', $input['task']);
        $this->assertSame(['No sources', 'One source', 'Three fitting sources'], $input['levels']);
        $this->assertStringNotContainsString('Zauber', json_encode($mock->engine->requests));
        $events = array_values(array_filter($sink->get_events(), static fn($e): bool => $e instanceof event\draft_created));
        $this->assertCount(1, $events);
        $this->assertEquals($teacher->id, $events[0]->userid);
        $this->assertEquals($learner->id, $events[0]->relateduserid);
        $this->assertStringContainsString("'{$submission->id}'", $events[0]->get_description());
    }

    /**
     * What the engine sends is checked again: impossible levels and points are dropped.
     */
    public function test_answers_are_checked(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher, $learner] = $this->assignment([], criterion::GUIDE);
        $submission = $this->submit($assign, $learner);
        $criteria = criterion::all($assign);
        $drafter = new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id);
        $mock->engine->results['draft_feedback'] = self::feedback(['points' => 6.5]);
        $draft = $drafter->draft(reset($criteria));
        $this->assertEquals(8, self::input($mock)['points']);
        $this->assertStringContainsString('One point for each reason.', self::input($mock)['description']);
        $this->assertNull($draft->evidence);
        $this->assertSame([6.5, null], [$draft->suggestedscore, $draft->suggestedlevel]);
        foreach ([null, 9, -1, 'many'] as $points) {
            $mock->engine->results['draft_feedback'] = self::feedback(['points' => $points]);
            $again = $drafter->draft(reset($criteria));
            $this->assertSame($draft->id, $again->id);
            $this->assertNull($again->suggestedscore);
        }
    }

    /**
     * An empty answer is an error, not a draft.
     */
    public function test_empty_answer(): void {
        global $DB;
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        $mock->engine->results['draft_feedback'] = self::feedback(['feedback' => ' ']);
        try {
            (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft(criterion::all($assign)[0]);
            $this->fail('Exception expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:noanswer', $e->errorcode);
        }
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }

    /**
     * Drafts are outdated once the work changes, and are removed when they are old.
     */
    public function test_outdated_and_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->mock();
        [$assign, $teacher, $learner] = $this->assignment();
        $submission = $this->submit($assign, $learner);
        $criteria = criterion::all($assign);
        $this->assertCount(1, drafts::missing($submission, $criteria));
        $draft = (new drafter($assign, $submission, (int)$learner->id, (int)$teacher->id))->draft($criteria[0]);
        $this->assertCount(0, drafts::missing($submission, $criteria));
        $submission->timemodified = $draft->timemodified + 1;
        $this->assertTrue(drafts::is_outdated($draft, $submission));
        $this->assertCount(1, drafts::missing($submission, $criteria));

        $this->assertSame(0, drafts::clean_up());
        $DB->set_field(drafts::TABLE, 'timemodified', time() - drafts::KEEP - 1);
        $this->expectOutputRegex('/removed 1 old drafts/');
        (new task\cleanup())->execute();
        $this->assertSame(0, $DB->count_records(drafts::TABLE));
    }
}
