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

namespace quiz_privateai;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use quiz_privateai\local\answer_set;
use quiz_privateai\local\answer_text;
use quiz_privateai\local\marker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_privateai\local\answer_text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_privateai\local\answer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_privateai\local\answer_group::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_privateai\local\answer_set::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\quiz_privateai\local\marker::class)]
/**
 * The same answers together: which belong together, and that points arrive in the quiz.
 *
 * @covers     \quiz_privateai\local\answer_text
 * @covers     \quiz_privateai\local\answer
 * @covers     \quiz_privateai\local\answer_group
 * @covers     \quiz_privateai\local\answer_set
 * @covers     \quiz_privateai\local\marker
 *
 * @package    quiz_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_test extends \advanced_testcase {
    /** @var quiz_settings Quiz. */
    private quiz_settings $quiz;

    /** @var \question_definition Question. */
    private \question_definition $question;

    /** @var array Learners by answer. */
    private array $users = [];

    /**
     * What is the same, and what is not.
     *
     * @dataProvider same_provider
     * @param string $one Answer.
     * @param string $other Other answer.
     * @param bool $issame Whether they are the same.
     * @param bool $matchcase Whether capitals count.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('same_provider')]
    public function test_key(string $one, string $other, bool $issame, bool $matchcase = false): void {
        $this->assertSame($issame, answer_text::key($one, $matchcase) === answer_text::key($other, $matchcase));
    }

    /**
     * Pairs of answers.
     *
     * @return array[]
     */
    public static function same_provider(): array {
        return [
            'capitals and full stop' => ['Photosynthesis', ' photosynthesis. ', true],
            'spaces' => ["the  cell\nwall", 'the cell wall', true],
            'umlaut written in two ways' => ["Mu\u{308}ller", 'Müller', true],
            'capitals that count' => ['Paris', 'paris', false, true],
            'negation' => ['It is alive', 'It is not alive', false],
            'minus' => ['-5', '5', false],
            'decimal point' => ['1.5', '15', false],
            'decimal comma' => ['1,5', '1.5', false],
            'units' => ['5 mW', '5 MW', false],
            'percent' => ['5 %', '5', false],
            'factorial' => ['5!', '5', false],
            'space inside a number' => ['1 000', '1000', false],
            'only marks' => ['...', '???', false],
            'accent' => ['ou', 'où', false],
        ];
    }

    /**
     * Text of an editor, or nothing when more than text matters.
     */
    public function test_plain(): void {
        $html = (int)FORMAT_HTML;
        $this->assertSame('5 < 6 & more', answer_text::plain('<p>5 &lt; 6&nbsp;&amp; more</p>', $html));
        $this->assertSame("one\ntwo", answer_text::plain('<p dir="ltr">one<br></p><p>two</p>', $html));
        $this->assertSame('one', answer_text::plain(text_to_html('one', null, false), $html));
        $this->assertSame('<b>x</b>', answer_text::plain('<b>x</b>', (int)FORMAT_PLAIN));
        $this->assertNull(answer_text::plain('<p>x<sup>2</sup></p>', $html));
        $this->assertNull(answer_text::plain('<p>x <img src="a.png" alt=""></p>', $html));
        $this->assertNull(answer_text::plain('<span style="text-decoration: line-through">x</span>', $html));
    }

    /**
     * A quiz with one question and finished attempts.
     *
     * @param string $type Question type.
     * @param string|null $which Example of the question type.
     * @param array $answers Answers.
     */
    private function make_quiz(string $type, ?string $which, array $answers): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'sumgrades' => 2, 'grade' => 100]);
        $questions = $gen->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question($type, $which, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz, 0, 2);
        $this->quiz = quiz_settings::create((int)$quiz->id);
        $this->quiz->get_grade_calculator()->recompute_quiz_sumgrades();
        $this->question = \question_bank::load_question($question->id);
        foreach ($answers as $i => $answer) {
            $user = $gen->create_and_enrol($course, 'student');
            $this->users[$i] = (int)$user->id;
            $this->setUser($user);
            $this->attempt($answer);
        }
        $this->setAdminUser();
    }

    /**
     * Finish an attempt of the current user.
     *
     * @param string $answer Answer.
     */
    private function attempt(string $answer): void {
        global $USER;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $generator->create_attempt($this->quiz->get_quizid(), $USER->id);
        $response = ['answer' => $answer];
        if ($this->question->get_type_name() === 'essay') {
            $response['answerformat'] = FORMAT_HTML;
        }
        quiz_attempt::create((int)$attempt->id)->process_submitted_actions(time(), false, [1 => $response]);
        $generator->submit_responses((int)$attempt->id, [], false, true);
    }

    /**
     * Answers of the quiz.
     *
     * @return answer_set
     */
    private function get_set(): answer_set {
        $attempts = new \qubaid_join('{quiz_attempts} quiza', 'quiza.uniqueid', 'quiza.quiz = :quiz AND quiza.preview = 0', [
            'quiz' => $this->quiz->get_quizid()]);
        return new answer_set($attempts, 1, $this->question);
    }

    /**
     * Marks answers.
     *
     * @return marker
     */
    private function get_marker(): marker {
        return new marker($this->quiz->get_quiz(), $this->quiz->get_cm(), $this->quiz->get_course(), 1);
    }

    /**
     * Grade of a learner in the quiz.
     *
     * @param int $i Number of the learner.
     * @return float|null
     */
    private function get_grade(int $i): ?float {
        $grades = quiz_get_user_grades($this->quiz->get_quiz(), $this->users[$i]);
        return isset($grades[$this->users[$i]]->rawgrade) ? (float)$grades[$this->users[$i]]->rawgrade : null;
    }

    /**
     * Written answers that wait for a person.
     */
    public function test_written_answers(): void {
        $this->make_quiz('essay', 'editor', ['<p>Mitochondrion</p>', '<p>mitochondrion.</p>', '<p>Nucleus</p>',
            '<p>H<sub>2</sub>O</p>', '<p>' . str_repeat('long ', 70) . '</p>', '']);
        $set = $this->get_set();
        $this->assertSame([2, 1], array_values(array_map(fn($group): int => count($group->get_answers()), $set->groups)));
        $this->assertSame(['formatted', 'long'], array_column($set->apart, 'reason'));
        $this->assertSame(1, $set->empty);
        $group = array_values($set->groups)[0];
        $this->assertSame(['Mitochondrion', 'mitochondrion.'], array_column($group->get_spellings(), 'text'));
        $this->assertSame([2, 2.0], [$group->count_open(), $group->maxmark]);

        $sink = $this->redirectEvents();
        $this->assertSame(2, $this->get_marker()->mark($group->get_answers(), 1.5, 'Good <b>work</b>'));
        $events = array_filter($sink->get_events(), fn($event): bool => $event instanceof \mod_quiz\event\question_manually_graded);
        $this->assertCount(2, $events);
        $this->assertSame([75.0, 75.0, null], [$this->get_grade(0), $this->get_grade(1), $this->get_grade(2)]);

        // The page of before knows nothing about these points, so it changes nothing.
        $this->assertSame(0, $this->get_marker()->mark($group->get_answers(), 0.0, ''));
        $this->assertSame(75.0, $this->get_grade(0));
        $after = array_values($this->get_set()->groups)[0];
        $this->assertNotSame($group->get_token(), $after->get_token());
        $this->assertSame([['mark' => 1.5, 'ismanual' => true, 'count' => 2]], $after->get_marks());
        $attempts = quiz_get_user_attempts($this->quiz->get_quizid(), $this->users[0]);
        $comment = quiz_attempt::create(reset($attempts)->id)->get_question_attempt(1)->get_current_manual_comment();
        $this->assertSame(['Good <b>work</b>', (int)FORMAT_PLAIN], [$comment[0], (int)$comment[1]]);
    }

    /**
     * Answers that Moodle marked wrong because nobody thought of them.
     */
    public function test_marked_by_moodle(): void {
        $this->make_quiz('shortanswer', 'frogtoad', ['frog', 'tadpole', 'Tadpole', 'newt']);
        $groups = array_values($this->get_set()->groups);
        $this->assertSame([['mark' => 0.0, 'ismanual' => false, 'count' => 2]], $groups[0]->get_marks());
        $spellings = $groups[0]->get_spellings();
        $chosen = array_values(array_filter($spellings, fn(array $one): bool => $one['text'] === 'tadpole'));
        $this->assertSame(1, $this->get_marker()->mark($groups[0]->get_answers([$chosen[0]['id']]), 1.0, ''));
        $this->assertSame([100.0, 50.0, 0.0, 0.0], array_map($this->get_grade(...), [0, 1, 2, 3]));
    }

    /**
     * An attempt of another quiz is never touched.
     */
    public function test_other_quiz(): void {
        $this->make_quiz('shortanswer', 'frogtoad', ['newt']);
        $answers = array_values($this->get_set()->groups)[0]->get_answers();
        $this->make_quiz('shortanswer', 'frogtoad', ['frog']);
        $this->assertSame(0, $this->get_marker()->mark($answers, 2.0, ''));
    }
}
