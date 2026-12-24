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
use assignfeedback_privateai\local\form_drafter;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\local\form_drafter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\assignfeedback_privateai\event\grading_form_drafted::class)]
/**
 * Rubrics and marking guides are drafted into the editors of Moodle.
 *
 * @covers     \assignfeedback_privateai\local\form_drafter
 * @covers     \assignfeedback_privateai\event\grading_form_drafted
 * @package    assignfeedback_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class form_drafter_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A rubric is stored as a draft with points counted from zero.
     */
    public function test_rubric(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher] = $this->assignment();
        $mock->engine->results['draft_grading_form'] = ['criteria' => [
            ['name' => 'Erosion <b>explained</b>', 'levels' => ['Not named', 'Named', 'Explained with examples']],
            ['name' => 'Language', 'levels' => ['Unclear']],
            ['name' => 'Sources', 'levels' => ['None', 'Some', 'Many']],
        ]];
        $criteria = form_drafter::write($assign, criterion::RUBRIC, 'Erosion matters.', 3, 3, (int)$teacher->id);
        $this->assertSame(['Erosion explained', 'Sources'], array_column($criteria, 'description'));
        $this->assertSame(['rubric', 'Erosion matters.', 3, 3], array_values(array_intersect_key(
            self::input($mock),
            array_flip(['form', 'notes', 'criteria', 'levels'])
        )));
        $sink = $this->redirectEvents();
        $url = form_drafter::store($assign, criterion::RUBRIC, $criteria, (int)$teacher->id);
        $this->assertStringContainsString('/grade/grading/form/rubric/edit.php', $url->out(false));

        $controller = get_grading_manager($assign->get_context(), 'mod_assign', 'submissions')->get_controller('rubric');
        $definition = $controller->get_definition();
        $this->assertEquals(\gradingform_controller::DEFINITION_STATUS_DRAFT, $definition->status);
        $first = reset($definition->rubric_criteria);
        $this->assertSame('Erosion explained', $first['description']);
        $this->assertEquals([0, 1, 2], array_values(array_column($first['levels'], 'score')));
        $events = array_filter($sink->get_events(), static fn($e): bool => $e instanceof event\grading_form_drafted);
        $this->assertCount(1, $events);
        $this->assertStringContainsString("'{$definition->id}'", reset($events)->get_description());

        // A draft form is not used for grading or for feedback yet.
        $this->assertSame([0], array_keys(criterion::all($assign)));
        $this->assertNull(form_drafter::free_controller($assign->get_context(), criterion::RUBRIC));
        $this->expectExceptionMessage(get_string('error:formexists', 'assignfeedback_privateai'));
        form_drafter::store($assign, criterion::RUBRIC, $criteria, (int)$teacher->id);
    }

    /**
     * A marking guide keeps its points within limits.
     */
    public function test_guide(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher] = $this->assignment();
        $mock->engine->results['draft_grading_form'] = ['criteria' => [
            ['name' => 'Erosion', 'learners' => 'Explain it.', 'markers' => 'One point each.', 'points' => 500],
            ['name' => 'Language', 'learners' => 'Write clearly.', 'markers' => '', 'points' => 0],
            ['name' => ' ', 'learners' => '', 'markers' => '', 'points' => 5],
        ]];
        $criteria = form_drafter::write($assign, criterion::GUIDE, '', 3, 0, (int)$teacher->id);
        $this->assertSame([100, 1], array_column($criteria, 'maxscore'));
        form_drafter::store($assign, criterion::GUIDE, $criteria, (int)$teacher->id);
        $controller = get_grading_manager($assign->get_context(), 'mod_assign', 'submissions')->get_controller('guide');
        $this->assertSame(
            ['Erosion', 'Language'],
            array_values(array_column($controller->get_definition()->guide_criteria, 'shortname'))
        );
    }

    /**
     * An unusable answer changes nothing.
     */
    public function test_unusable_answer(): void {
        $this->resetAfterTest();
        $mock = $this->mock();
        [$assign, $teacher] = $this->assignment();
        $mock->engine->results['draft_grading_form'] = ['criteria' => ['nothing']];
        $this->expectExceptionMessage(get_string('error:noanswer', 'assignfeedback_privateai'));
        form_drafter::write($assign, criterion::RUBRIC, '', 4, 4, (int)$teacher->id);
    }
}
