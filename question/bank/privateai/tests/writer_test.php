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

use qbank_privateai\local\jobs;
use qbank_privateai\local\levels;
use qbank_privateai\local\material;
use qbank_privateai\local\writer;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\writer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\material::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\levels::class)]
/**
 * Questions are written from the material of the course.
 *
 * @covers     \qbank_privateai\local\writer
 * @covers     \qbank_privateai\local\material
 * @covers     \qbank_privateai\local\levels
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class writer_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * The engine gets the material and what was written before, and what it does not know stays out.
     */
    public function test_write(): void {
        $mock = $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $job = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid], 'topic' => 'Sand',
            'counts' => ['multichoice' => 5]]);
        $mock->engine->results['write_questions'] = static fn(array $input): array => ['portions' => 2, 'questions' => [
            self::sample('multichoice', ['question' => 'Question ' . $input['portion'], 'source' => $input['portion']]),
            self::sample('essay'), self::sample('multichoice', ['level' => 'guess']),
            self::sample('multichoice', ['wrong' => 'none']), 'nonsense']];
        writer::run($job);
        $result = jobs::get($job->id)->result;
        $this->assertSame(['Question 1', 'Question 2'], array_column($result['questions'], 'question'));
        $this->assertSame(['multichoice', 'multichoice'], array_column($result['questions'], 'type'));
        // The second one names a source that was not there.
        $this->assertSame(['Rivers', ''], array_column($result['questions'], 'source'));
        $this->assertSame([2, 2], [$result['next'], $result['parts']]);
        [$first, $second] = self::inputs($mock);
        $this->assertSame([['kind' => 'multichoice', 'count' => 5]], $first['questions']);
        $this->assertSame([['remember', 'apply'], 'Sand', '', 1, []], [$first['levels'], $first['topic'], $first['language'],
            $first['portion'], $first['before']]);
        $this->assertSame('Rivers', $first['sources'][0]['label']);
        $this->assertStringContainsString('Rivers carry sand and stones', $first['sources'][0]['text']);
        $this->assertSame([2, [['kind' => 'multichoice', 'question' => 'Question 1']]], [$second['portion'], $second['before']]);
    }

    /**
     * After a failure the work goes on where it stopped.
     */
    public function test_goes_on(): void {
        $mock = $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $job = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid], 'counts' => ['multichoice' => 1,
            'truefalse' => 1]]);
        $job->result = ['questions' => [['type' => 'multichoice', 'question' => 'Known?']], 'next' => 1];
        writer::run($job);
        $this->assertSame(['multichoice', 'truefalse'], array_column($job->result['questions'], 'type'));
        $this->assertSame([2], array_column(self::inputs($mock), 'portion'));
    }

    /**
     * Without a usable question the job fails, and starts again from the beginning.
     */
    public function test_nothing_usable(): void {
        $mock = $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $job = $this->write_job($context, $teacher, ['cmids' => [(int)$page->cmid]]);
        $mock->engine->results['write_questions'] = ['questions' => [], 'missing' => 2, 'portion' => 1, 'portions' => 1];
        try {
            writer::run($job);
            $this->fail('An error was expected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:noanswer', $e->errorcode);
        }
        $this->assertSame(0, jobs::get($job->id)->result['next']);
    }

    /**
     * Without a chosen activity the course is searched for the topic.
     */
    public function test_search(): void {
        $this->mock();
        [$context, $teacher] = $this->bank();
        $courseid = (int)$context->get_course_context()->instanceid;
        (new \local_privateai\indexer())->index_course(get_course($courseid));
        $material = material::read($this->write_job($context, $teacher, ['topic' => 'sand and stones']));
        $this->assertStringContainsString('Rivers carry sand', $material->sources[0]['text']);
    }

    /**
     * Activities of other courses and hidden ones are not read.
     */
    public function test_foreign_activity(): void {
        $this->mock();
        [$context, $teacher] = $this->bank();
        [, , $foreign] = $this->bank();
        $this->expectExceptionMessage('No text was found');
        material::read($this->write_job($context, $teacher, ['cmids' => [(int)$foreign->cmid, 999999]]));
    }

    /**
     * A long text leaves room for a short one, and empty activities are named.
     */
    public function test_shares(): void {
        $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $course = $context->get_course_context()->instanceid;
        $generator = $this->getDataGenerator();
        $long = $generator->create_module('page', ['course' => $course, 'name' => 'Long',
            'content' => str_repeat('Stones roll in the river. ', 2000)]);
        $material = material::read($this->write_job($context, $teacher, ['cmids' => [(int)$long->cmid, (int)$page->cmid]]));
        $this->assertTrue($material->incomplete);
        $this->assertSame(['Long', 'Rivers'], array_column($material->sources, 'label'));
        $this->assertStringContainsString('to the sea', $material->sources[1]['text']);
        $length = array_sum(array_map([\core_text::class, 'strlen'], array_column($material->sources, 'text')));
        $this->assertSame(material::BUDGET, $length);
    }

    /**
     * Teachers choose from the activities they see, without quizzes.
     */
    public function test_activities(): void {
        $this->mock();
        [$context, $teacher, $page] = $this->bank();
        $activities = material::activities((int)$context->get_course_context()->instanceid, (int)$teacher->id);
        $this->assertSame([(int)$page->cmid], array_keys($activities));
        $this->assertStringEndsWith(': Rivers', $activities[(int)$page->cmid]);
    }

    /**
     * Tags name levels in any case.
     */
    public function test_level_tags(): void {
        $this->assertSame('apply', levels::from_tags(['Exam', 'bloom: Apply']));
        $this->assertSame('', levels::from_tags(['Exam']));
    }
}
