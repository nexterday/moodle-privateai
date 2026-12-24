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

namespace qbank_privateai;

use qbank_privateai\event\quiz_checked;
use qbank_privateai\local\blueprint;
use qbank_privateai\local\checker;
use qbank_privateai\local\jobs;
use qbank_privateai\local\quiz_questions;
use qbank_privateai\output\check;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\checker::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\quiz_questions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\blueprint::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\output\check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\event\quiz_checked::class)]
/**
 * The questions of a quiz are checked.
 *
 * @covers     \qbank_privateai\local\checker
 * @covers     \qbank_privateai\local\quiz_questions
 * @covers     \qbank_privateai\local\blueprint
 * @covers     \qbank_privateai\output\check
 * @covers     \qbank_privateai\event\quiz_checked
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checker_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A quiz in which one question gives away the answer to another.
     *
     * @return array Context, teacher, category and the numbers of the two questions.
     */
    private function quiz(): array {
        [$context, $teacher, , $category] = $this->bank();
        $first = $this->add_question($context, $category, 'shortanswer', ['name' => 'First', 'questiontext' => ['text'
            => '<p>What do rivers carry?</p>', 'format' => FORMAT_HTML], 'answer' => ['sediment', 'nothing'],
            'fraction' => ['1.0', '0.0'], 'feedback' => [['text' => '', 'format' => FORMAT_HTML],
            ['text' => '', 'format' => FORMAT_HTML]]], ['Bloom: remember']);
        $second = $this->add_question($context, $category, 'essay', ['name' => 'Second', 'questiontext' => ['text'
            => '<p>Why does a river drop its Sediment in a <b>delta</b>?</p>', 'format' => FORMAT_HTML]]);
        return [$context, $teacher, $category, $first, $second];
    }

    /**
     * Levels, problems and answers given away are found, and nothing invented is shown.
     */
    public function test_check(): void {
        $mock = $this->mock();
        [$context, $teacher, , $first, $second] = $this->quiz();
        $found = ['question' => 1, 'kind' => 'wording', 'other' => 0, 'quote' => 'rivers', 'why' => 'Which?',
            'suggestion' => 'Name one.'];
        $mock->engine->results['check_questions'] = static fn(array $input): array => ['parts' => 2] + ($input['part'] === 1 ? [
            'levels' => [['question' => 1, 'level' => 'create'], ['question' => 2, 'level' => 'analyse'],
                ['question' => 7, 'level' => 'apply'], ['question' => 1, 'level' => 'guess'], 'nonsense'],
            'findings' => [$found, ['kind' => 'other'] + $found, ['question' => 7] + $found, ['kind' => 'leak'] + $found, 'x'],
            'complete' => true,
        ] : [
            'levels' => [], 'findings' => [['question' => 2, 'kind' => 'leak', 'other' => 1, 'quote' => 'sediment'] + $found],
            'complete' => false,
        ]);
        jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();
        $this->run_tasks();
        $job = jobs::check_of($context);
        $this->assertSame(jobs::DONE, $job->status);
        $this->assertSame([$first => 'create', $second => 'analyse'], $job->result['levels']);
        $this->assertTrue($job->result['incomplete']);
        $found = array_map(static fn(array $finding): array
            => [$finding['question'], $finding['kind'], $finding['other'] ?? null, $finding['quote']], $job->result['findings']);
        $this->assertSame([[$first, 'wording', null, 'rivers'], [$second, 'leak', $first, 'sediment']], $found);
        $this->assertStringContainsString('check.php?cmid=' . $context->instanceid, $messages->get_messages()[0]->contexturl);
        $logged = array_values(array_filter($events->get_events(), static fn($event): bool => $event instanceof quiz_checked));
        $this->assertSame(2, $logged[0]->other['findings']);
        $this->assertStringContainsString('check.php', $logged[0]->get_url()->out(false));
        $this->assertNotEmpty($logged[0]->get_description());
        $inputs = self::inputs($mock);
        $this->assertSame([1, 2], array_column($inputs, 'part'));
        $this->assertSame(['kind' => 'shortanswer', 'text' => 'What do rivers carry?', 'options' => [], 'right' => ['sediment'],
            'media' => false], $inputs[0]['questions'][0]);
    }

    /**
     * Tags of the teacher count more than the estimate, and the page says what is an estimate.
     */
    public function test_page(): void {
        global $PAGE;
        $mock = $this->mock();
        [$context, $teacher, $category, $first] = $this->quiz();
        $PAGE->set_url('/');
        $quiz = quiz_questions::load($context);
        $none = ['message' => '', 'url' => null];
        $export = check::export($context, $quiz, null, $none);
        $this->assertTrue($export['canstart']);
        $this->assertSame([1, 1], [$export['rows'][0]['questions'], $export['rows'][6]['questions']]);

        $mock->engine->results['check_questions']['levels'] = [['question' => 1, 'level' => 'create'],
            ['question' => 2, 'level' => 'analyse']];
        $mock->engine->results['check_questions']['findings'] = [['question' => 2, 'kind' => 'leak', 'other' => 1,
            'quote' => 'sediment', 'why' => '', 'suggestion' => '']];
        jobs::start(jobs::CHECK, $context, (int)$teacher->id);
        $this->redirectMessages();
        $this->run_tasks();
        $export = check::export($context, $quiz, jobs::check_of($context), $none);
        $this->assertCount(6, $export['rows']);
        $this->assertSame(['Remember', 'Analyse'], array_column($export['questions'], 'level'));
        $this->assertSame([false, true], array_column($export['questions'], 'isestimate'));
        $this->assertStringContainsString("id=$first", $export['questions'][0]['editurl']);
        $this->assertFalse($export['ischanged']);
        $html = $PAGE->get_renderer('core')->render_from_template('qbank_privateai/check', $export);
        $this->assertStringContainsString('(question 1)', $html);
        $this->assertStringContainsString('1. First', $html);

        $this->add_question($context, $category, 'truefalse', ['name' => 'Third']);
        $export = check::export($context, quiz_questions::load($context), jobs::check_of($context), $none);
        $this->assertTrue($export['ischanged']);
        $this->assertCount(3, $export['questions']);
    }

    /**
     * Descriptions have no level, and random questions are only counted.
     */
    public function test_other_slots(): void {
        $this->mock();
        [$context, , $category] = $this->quiz();
        $this->add_question($context, $category, 'description', ['name' => 'Text']);
        $cm = get_coursemodule_from_id('quiz', $context->instanceid);
        $settings = \mod_quiz\quiz_settings::create((int)$cm->instance);
        $settings->get_structure()->add_random_questions(1, 1, ['filter' => ['category' => ['jointype' => 1,
            'values' => [$category->id], 'filteroptions' => ['includesubcategories' => false]]]]);
        $quiz = quiz_questions::load($context);
        $this->assertSame([2, 1], [count($quiz->questions), $quiz->random]);
        // Moodle puts the random question on the first page, so it is number 2.
        $this->assertSame(['1', '3'], array_column($quiz->questions, 'number'));
    }

    /**
     * An empty quiz cannot be checked.
     */
    public function test_empty(): void {
        $this->mock();
        [$context, $teacher] = $this->bank();
        $job = jobs::get(jobs::start(jobs::CHECK, $context, (int)$teacher->id));
        $export = check::export($context, quiz_questions::load($context), null, ['message' => '', 'url' => null]);
        $this->assertFalse($export['canstart']);
        $this->expectExceptionMessage('no questions');
        checker::run($job);
    }

    /**
     * Something is said about the balance only when there are enough questions.
     */
    public function test_hints(): void {
        $this->mock();
        [$context, , , $first, $second] = $this->quiz();
        $quiz = quiz_questions::load($context);
        $this->assertSame('', (new blueprint($quiz, [$first => 'apply', $second => 'remember']))->hint());
        [$context, , , $category] = $this->bank();
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $ids[] = $this->add_question($context, $category, 'truefalse', ['name' => "Q$i"]);
        }
        $quiz = quiz_questions::load($context);
        $levels = static fn(string ...$levels): array => array_combine($ids, $levels);
        $hint = static fn(array $estimates): string => (new blueprint($quiz, $estimates))->hint();
        $this->assertSame('single', $hint($levels('apply', 'apply', 'apply', 'apply', 'apply')));
        $this->assertSame('low', $hint($levels('remember', 'understand', 'remember', 'remember', 'apply')));
        $this->assertSame('', $hint($levels('remember', 'understand', 'analyse', 'evaluate', 'apply')));
    }
}
