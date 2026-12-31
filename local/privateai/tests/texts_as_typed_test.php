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

namespace local_privateai;

use core_external\external_api;
use local_privateai\form\golden_question_form;
use local_privateai\form\quizgen_form;
use local_privateai\local\teacher_questions;
use local_privateai\local\teacher_questions_page;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/testcase_trait.php');
require_once($CFG->libdir . '/formslib.php');

#[\PHPUnit\Framework\Attributes\CoversNothing]
/**
 * What people write arrives the way they wrote it. A "less than" is no HTML, and HTML is only text.
 *
 * @coversNothing
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class texts_as_typed_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string A question from statistics, and an attack. */
    private const TEXT = 'Is p<0.05 & n>30 enough? <script>alert(1)</script>';

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Learner. */
    private \stdClass $learner;

    /** @var local\mock_backend Stand-in for the model server. */
    private local\mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
        [$this->course, , $this->teacher, $this->learner] = $this->course_with_page();
        (new indexer())->index_course($this->course);
    }

    /**
     * A question to the teacher, from the learner to the page of the teacher.
     */
    public function test_question_to_the_teacher(): void {
        global $DB, $OUTPUT;
        $this->redirectMessages();
        $this->setUser($this->learner);
        $this->ws('local_privateai_ask_teacher', ['courseid' => $this->course->id, 'question' => self::TEXT]);
        $this->assertSame(self::TEXT, $DB->get_field(teacher_questions::TABLE, 'question', []));
        $context = \context_course::instance($this->course->id);
        $mine = teacher_questions_page::learner($context, (int)$this->learner->id);
        $html = $OUTPUT->render_from_template('local_privateai/questions_learner', $mine);
        $this->assertStringContainsString('p&lt;0.05 &amp; n&gt;30 enough? &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->setUser($this->teacher);
        $html = $OUTPUT->render_from_template(
            'local_privateai/questions_teacher',
            teacher_questions_page::teacher($context, (int)$this->teacher->id)
        );
        $this->assertStringContainsString('p&lt;0.05 &amp; n&gt;30 enough? &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    /**
     * Web services take such a text, and hand on material that contains one.
     */
    public function test_web_services(): void {
        $this->setUser($this->teacher);
        $courseid = (int)$this->course->id;
        $result = $this->ws('local_privateai_improve_try', ['courseid' => $courseid, 'question' => self::TEXT]);
        $this->assertFalse($result['error'], json_encode($result));
        $result = $result['data'];
        $this->assertNotSame('', $result['answerhtml']);
        $this->assertStringNotContainsString('<script', $result['answerhtml']);
        $result = $this->ws('local_privateai_improve_change', [
            'courseid' => $courseid, 'question' => self::TEXT, 'kind' => 'answer', 'value' => 'Only if n<100.']);
        $this->assertFalse($result['error'], json_encode($result));
        $answers = teacher_questions::current($courseid);
        $this->assertSame([self::TEXT, 'Only if n<100.'], [reset($answers)->question, reset($answers)->answer]);
        $result = $this->ws('local_privateai_study_tool', ['tool' => 'summary', 'courseid' => $courseid, 'topic' => self::TEXT]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertStringContainsString(self::TEXT, json_encode($this->mock->requests, JSON_UNESCAPED_SLASHES));

        $card = ['title' => 'Points for x<y', 'result' => '<20', 'possible' => true,
            'rows' => [['label' => 'a<b', 'value' => '<1']],
            'wording' => 'Reports that are <4 days late lose 10 points.', 'source' => 'Rules for p<0.05', 'url' => ''];
        $this->assertSame([$card], external_api::clean_returnvalue(external\ask::cards_structure(), [$card]));
    }

    /**
     * Forms do not cut the text of a question.
     */
    public function test_forms(): void {
        $this->setUser($this->teacher);
        $forms = [
            [golden_question_form::class, ['courseid' => $this->course->id, 'activities' => [], 'editing' => false],
                ['question' => self::TEXT, 'cmid' => 0]],
            [quizgen_form::class, ['courseid' => $this->course->id, 'activities' => []],
                ['topic' => self::TEXT, 'types' => ['truefalse' => 1]]],
        ];
        foreach ($forms as [$class, $custom, $data]) {
            $class::mock_submit($data);
            $form = new $class(null, $custom);
            $sent = $form->get_data();
            $this->assertNotNull($sent, $class);
            $this->assertSame(self::TEXT, $sent->question ?? $sent->topic);
            $this->assertStringNotContainsString('<script>alert', $form->render());
        }
    }
}
