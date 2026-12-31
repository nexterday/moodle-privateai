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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(quiz_tools::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(study_tools::class)]
/**
 * Questions a model wrote: the right answer stays the right one, and what cannot be used is left out.
 *
 * @covers     \local_privateai\quiz_tools
 * @covers     \local_privateai\study_tools
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quiz_tools_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * Questions as models write them, and the answer that has to count as right. Null: the question is left out.
     *
     * @return array[]
     */
    public static function question_provider(): array {
        $choice = fn(mixed $options, mixed $correct): array => ['type' => 'multichoice', 'options' => $options,
            'correct' => $correct];
        return [
            'four options' => [$choice(['3', '4', '5', '6'], 1), '4'],
            'an empty option before the right one' => [$choice(['', '3', '4'], 2), '4'],
            'an empty option before, and the number still fits' => [$choice(['', '3', '4', '5'], 1), '3'],
            'an option twice before the right one' => [$choice(['3', '3', '4', '5'], 2), '4'],
            'the right one is there twice' => [$choice(['3', '4', '4 '], 2), '4'],
            'zero is an answer' => [$choice(['0', '1'], 0), '0'],
            'the right one is empty' => [$choice(['3', '', '5'], 1), null],
            'a number too high' => [$choice(['3', '4'], 2), null],
            'a number below zero' => [$choice(['3', '4'], -1), null],
            'a word instead of a number' => [$choice(['3', '4'], 'B'), null],
            'one option' => [$choice(['4'], 0), null],
            'the same option four times' => [$choice(['4', '4', '4', '4'], 0), null],
            'no options' => [$choice(null, 0), null],
            'options that are lists' => [$choice([['4'], ['5']], 0), null],
            'true' => [['type' => 'truefalse', 'answer' => 'True'], 'true'],
            'false as a value' => [['type' => 'truefalse', 'answer' => false], 'false'],
            'false by its number only' => [['type' => 'truefalse', 'options' => ['True', 'False'], 'correct' => 1], 'false'],
            'neither true nor false' => [['type' => 'truefalse', 'answer' => 'It depends'], null],
            'a short answer' => [['type' => 'shortanswer', 'answer' => ' median '], 'median'],
            'a short answer among the options' => [['type' => 'shortanswer', 'options' => ['mean', 'median'], 'correct' => 1],
                'median'],
            'no short answer' => [['type' => 'shortanswer', 'answer' => ' '], null],
            'no question' => [['question' => ' '] + $choice(['3', '4'], 1), null],
        ];
    }

    /**
     * The right answer of a question stays the right one.
     *
     * @dataProvider question_provider
     * @param array $question What the model wrote.
     * @param string|null $right The right answer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('question_provider')]
    public function test_right_answer(array $question, ?string $right): void {
        $clean = quiz_tools::clean_question($question + ['question' => 'How much is 2 + 2?']);
        if ($right === null) {
            $this->assertNull($clean);
            return;
        }
        $this->assertSame($right, $clean['type'] === 'multichoice' ? $clean['options'][$clean['correct']] : $clean['answer']);
    }

    /**
     * Something that is no question at all.
     */
    public function test_no_question(): void {
        $this->assertNull(quiz_tools::clean_question('How much is 2 + 2?'));
        $this->assertNull(quiz_tools::clean_question(null));
        $this->assertNull(quiz_tools::clean_question(['question' => ['How much?'], 'options' => ['3', '4'], 'correct' => 1]));
    }

    /**
     * The file can be imported, with the texts as they were written and the right answers.
     */
    public function test_import(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $questions = array_map([quiz_tools::class, 'clean_question'], [
            ['type' => 'multichoice', 'question' => 'Is p<0.05 & n>30 enough?', 'options' => ['', '<b>Yes</b>', 'A & B'],
                'correct' => 2, 'explanation' => 'Because a < b & c.'],
            ['type' => 'truefalse', 'question' => 'The median is a mean.', 'answer' => 'false'],
            ['type' => 'shortanswer', 'question' => 'Write the product of a and b.', 'answer' => 'a*b'],
        ]);
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, quiz_tools::to_xml($questions, '/AI drafts/Week 1 & 2/'));

        $course = $this->getDataGenerator()->create_course();
        $bank = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $context = \context_module::instance($bank->cmid);
        $format = new \qformat_xml();
        $format->setContexts([$context]);
        $format->setCategory($this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question_category(['contextid' => $context->id]));
        $format->setCourse($course);
        $format->setFilename($file);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('error');
        $format->setCatfromfile(true);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
        ob_end_clean();
        $this->assertTrue($done);

        $this->assertTrue($DB->record_exists('question_categories', ['name' => 'Week 1 & 2']));
        $right = [];
        foreach ($DB->get_records('question') as $record) {
            $question = \question_bank::load_question($record->id);
            $right[$record->qtype] = $question;
        }
        $answers = array_filter($right['multichoice']->answers, fn($answer): bool => $answer->fraction > 0);
        $this->assertSame(['<p>A &amp; B</p>'], array_column($answers, 'answer'));
        $this->assertStringContainsString('p&lt;0.05 &amp; n&gt;30', $right['multichoice']->questiontext);
        $this->assertFalse((bool)$right['truefalse']->rightanswer);
        // The star of the product is a star, not a place for any text.
        $grade = fn(string $answer): float => $right['shortanswer']->grade_response(['answer' => $answer])[0];
        $this->assertEquals([1, 0, 0], [$grade('a*b'), $grade('a+b'), $grade('ab')]);
    }

    /**
     * A card with one side is no card, and only types that were asked for come back.
     */
    public function test_what_is_left_out(): void {
        $this->resetAfterTest();
        $mock = $this->pai()->setup_mock();
        [$course, $cm, $teacher] = $this->course_with_page();
        (new indexer())->index_course($course);
        $this->setUser($teacher);
        $mock->structured[] = (['cards' => [['front' => 'Median', 'back' => ''], ['front' => '', 'back' => 'x'], 'Mean',
            ['front' => 'Mode', 'back' => 'The most frequent value']]]);
        $cards = study_tools::run('flashcards', (int)$teacher->id, (int)$course->id, 0, '', 5);
        $this->assertSame([['front' => 'Mode', 'back' => 'The most frequent value']], $cards['items']);

        $mock->structured[] = $mock->structured[] = $mock->structured[] = (['questions' => [
            ['type' => 'truefalse', 'question' => 'True?', 'answer' => 'true'],
            ['type' => 'shortanswer', 'question' => 'Which one?', 'answer' => 'median'],
            ['type' => 'truefalse', 'question' => 'One too many?', 'answer' => 'true'],
        ]]);
        $write = fn(array $types, int $count): array => array_column(quiz_tools::generate(
            (int)$teacher->id,
            (int)$course->id,
            (int)$cm->id,
            '',
            $count,
            $types,
            'easy'
        ), 'question');
        $this->assertSame(['True?'], $write(['truefalse'], 1));
        $this->assertSame(['Which one?'], $write(['shortanswer', 'essay'], 5));
        $this->expectExceptionMessage(get_string('error:structured', 'local_privateai'));
        $write(['multichoice'], 5);
    }
}
