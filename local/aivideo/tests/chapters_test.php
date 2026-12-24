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

namespace local_aivideo;

use local_aivideo\local\captions;
use local_aivideo\local\chapters;
use local_aivideo\local\jobs;
use local_aivideo\output\job_status;
use local_aivideo\output\transcript_page;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\chapters::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\pipeline\chapters::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\transcript_page::class)]
/**
 * Chapters of a transcript and their questions.
 *
 * @covers     \local_aivideo\local\chapters
 * @covers     \local_aivideo\pipeline\chapters
 * @covers     \local_aivideo\output\transcript_page
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class chapters_test extends \advanced_testcase {
    use testcase_trait;

    /** @var \local_privateai\local\mock_backend Stand-in for the AI server. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \context Activity with the recording. */
    private \context $context;

    /** @var \stdClass Transcript with a sentence every 20 seconds. */
    private \stdClass $transcript;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->getDataGenerator()->get_plugin_generator('local_privateai')->setup_mock();
        $this->connect_engine($this->mock);
        [$course, , $this->teacher, $this->student] = $this->course();
        [$this->context, $file] = $this->recording($course);
        $this->transcript = $this->generator()->create_job(['contextid' => $this->context->id, 'status' => jobs::READY,
            'sourcefileid' => $file->get_id(), 'sourcehash' => $file->get_contenthash(), 'language' => 'en']);
        $this->say(10);
    }

    /**
     * Give the transcript sentences.
     *
     * @param int $count Number of sentences.
     * @param int $length Characters of each.
     */
    private function say(int $count, int $length = 20): void {
        captions::save_segments($this->transcript, array_map(static fn(int $i): array => ['start' => $i * 20.0,
            'end' => $i * 20.0 + 19, 'text' => str_pad("Sentence $i", $length, ' x')], range(0, $count - 1)));
    }

    /**
     * A chapter as the engine returns it.
     *
     * @param mixed $sentence First sentence.
     * @param mixed $title Title.
     * @param string $question Question.
     * @return array
     */
    private function chapter(mixed $sentence, mixed $title, string $question = 'Why?'): array {
        return ['sentence' => $sentence, 'title' => $title, 'question' => $question];
    }

    /**
     * Start and do all steps.
     *
     * @return \stdClass Job.
     */
    private function suggest(): \stdClass {
        chapters::start($this->transcript, (int)$this->teacher->id);
        do {
            $job = $this->run_task();
        } while (jobs::is_active($job));
        return $job;
    }

    /**
     * Suggestions become chapters, and questions wait for the teacher.
     */
    public function test_suggestions(): void {
        $this->answer($this->mock, 'find_chapters', ['next' => 10, 'chapters' => [
            $this->chapter(0, 'Welcome', ''),
            $this->chapter(5, "  Clouds\n and rain ", 'What makes "rain"?'),
            $this->chapter(99, 'Not there'),
            $this->chapter(8, ''),
            'nonsense',
        ]]);
        $id = chapters::start($this->transcript, (int)$this->teacher->id);
        $this->assertSame($id, chapters::start($this->transcript, (int)$this->teacher->id), 'It is not started twice.');
        $sink = $this->redirectMessages();
        foreach ([jobs::PLANNING, jobs::IMPORTING, jobs::READY] as $status) {
            $job = $this->run_task();
            $this->assertSame($status, $job->status);
        }
        $this->assertStringContainsString('chapters.php?id=' . $this->transcript->id, $sink->get_messages()[0]->contexturl);
        $this->assertSame([
            0 => ['start' => 0.0, 'title' => 'Welcome', 'question' => '', 'visible' => false],
            5 => ['start' => 100.0, 'title' => 'Clouds and rain', 'question' => 'What makes "rain"?', 'visible' => false],
        ], chapters::get($this->transcript->id));

        [$input] = $this->inputs('find_chapters');
        $this->assertSame([0, null, 10], [$input['first'], $input['before'], count($input['sentences'])]);
        $this->assertSame('Sentence 9 x', substr($input['sentences'][9]['text'], 0, 12));
        $this->assertEquals(180, $input['sentences'][9]['start']);
        $status = job_status::export($job);
        $this->assertSame('Chapters ready', $status['readylabel']);
        $this->assertStringEndsWith('chapters.php?id=' . $this->transcript->id, $status['transcripturl']);
    }

    /**
     * A long transcript is read in parts, and the engine is told where the last chapter began.
     */
    public function test_long_transcript(): void {
        $parts = [0 => [40, [$this->chapter(0, 'One'), $this->chapter(39, 'Two')]], 40 => [80, [$this->chapter(60, 'Three')]],
            80 => [100, []]];
        $this->say(100, 200);
        $this->answer($this->mock, 'find_chapters', static fn(array $input): array =>
            array_combine(['next', 'chapters'], $parts[$input['first']]));
        $this->assertSame(jobs::READY, $this->suggest()->status);
        $inputs = $this->inputs('find_chapters');
        $this->assertSame([100, 60, 20], array_map(static fn(array $input): int => count($input['sentences']), $inputs));
        $this->assertEquals(['title' => 'Two', 'start' => 780], $inputs[1]['before']);
        $this->assertSame([0 => 'One', 39 => 'Two', 60 => 'Three'], array_map(
            fn(array $chapter): string => $chapter['title'],
            chapters::get($this->transcript->id)
        ));
    }

    /**
     * Nothing useful, a deleted transcript and a transcript without times end with a reason.
     */
    public function test_failures(): void {
        global $DB;
        // Without progress the work would never end.
        foreach ([['next' => 10, 'chapters' => []], ['next' => 0, 'chapters' => []]] as $answer) {
            $this->answer($this->mock, 'find_chapters', $answer);
            $job = $this->suggest();
            $this->assertSame([jobs::FAILED, get_string('error:nochapters', 'local_aivideo')], [$job->status, $job->errormessage]);
        }
        $this->refuse($this->mock, 'find_chapters');
        $this->assertSame(get_string('error:nochapters', 'local_aivideo'), $this->suggest()->errormessage);

        chapters::start($this->transcript, (int)$this->teacher->id);
        $DB->delete_records(jobs::SEGMENTS);
        $this->assertSame(get_string('error:notranscript', 'local_aivideo'), $this->run_task()->errormessage);
        $this->expectExceptionMessage(get_string('error:notimes', 'local_aivideo'));
        chapters::start($this->transcript, (int)$this->teacher->id);
    }

    /**
     * Suggestions of a cancelled job are not stored.
     */
    public function test_cancelled(): void {
        global $DB;
        $id = chapters::start($this->transcript, (int)$this->teacher->id);
        $DB->update_record(jobs::TABLE, (object)['id' => $id, 'status' => jobs::IMPORTING, 'claimtoken' => 'mine',
            'storyboardjson' => json_encode(['next' => 10, 'chapters' => [['line' => 0, 'title' => 'One', 'question' => '']]])]);
        $claimed = jobs::get($id);
        jobs::cancel($id);
        (new pipeline\chapters())->run($claimed);
        $this->assertSame([], chapters::get($this->transcript->id));
    }

    /**
     * Only the reading waits for Night-Shift.
     */
    public function test_heavy(): void {
        $pipeline = new pipeline\chapters();
        $this->assertTrue($pipeline->is_heavy((object)['status' => jobs::PLANNING]));
        $this->assertFalse($pipeline->is_heavy((object)['status' => jobs::IMPORTING]));
        $this->assertGreaterThan(
            $pipeline->lease((object)['status' => jobs::IMPORTING]),
            $pipeline->lease((object)['status' => jobs::PLANNING])
        );
    }

    /**
     * Learners get the questions a teacher released, at the end of their chapters.
     */
    public function test_page(): void {
        global $PAGE;
        $PAGE->set_url('/');
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        chapters::edit($this->transcript, [
            2 => ['title' => 'Clouds', 'question' => 'Is 1 < 2 & "x" [y]?', 'visible' => true],
            6 => ['title' => 'Rain', 'question' => 'Draft?', 'visible' => false],
            7 => ['title' => ' ', 'question' => 'Gone?', 'visible' => true],
            50 => ['title' => 'Not there', 'question' => '', 'visible' => true],
        ]);
        $event = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof event\chapters_updated))[0];
        $this->assertStringContainsString("with id '{$this->transcript->id}'", $event->get_description());
        $this->assertStringContainsString('transcript.php', $event->get_url()->out());

        $output = $PAGE->get_renderer('core');
        $this->setUser($this->student);
        $data = (new transcript_page($this->transcript, null, false))->export_for_template($output);
        $this->assertSame(['', 'Clouds', 'Rain'], array_column($data['sections'], 'title'));
        $this->assertSame([2, 4, 4], array_map(fn(array $s): int => count($s['segments']), $data['sections']));
        $this->assertSame([40.0, 120.0, 199.0], array_column($data['sections'], 'askat'));
        $this->assertSame([true, true, 0, ''], [$data['haschapters'], $data['pauses'], $data['drafts'], $data['chaptersurl']]);
        $html = $output->render_from_template('local_aivideo/transcript', $data);
        $this->assertStringContainsString('data-ask-at="120"', $html);
        $this->assertStringContainsString("Is 1 &lt; 2 &amp; 'x' (y)?", str_replace('&#039;', "'", $html));
        $this->assertStringContainsString('data-filter-privateai', $html);
        $this->assertStringNotContainsString('Draft?', $html);

        $data = (new transcript_page($this->transcript, null, true, true))->export_for_template($output);
        $this->assertSame(1, $data['drafts']);
        $this->assertStringContainsString('chapters.php', $data['chaptersurl']);
    }

    /**
     * Where learners cannot use the assistant, a question is plain text.
     */
    public function test_question_without_assistant(): void {
        $this->setUser($this->student);
        \local_privateai\local\context_settings::save_overrides($this->context, ['feature_checkpoints' => 0]);
        $this->assertSame('<p class="fw-bold">Why &lt; now?</p>', chapters::render_question('Why < now?', $this->context));
    }

    /**
     * All teachers may work on chapters, learners may not. The form knows both ways to save.
     */
    public function test_editing(): void {
        $other = $this->getDataGenerator()->create_and_enrol(get_course($this->transcript->courseid), 'editingteacher');
        $this->assertTrue(chapters::can_edit($this->transcript, (int)$other->id));
        $this->assertFalse(chapters::can_edit($this->transcript, (int)$this->student->id));
        $this->setUser($other);
        $chapters = [3 => ['start' => 60.0, 'title' => 'Old', 'question' => 'Old?', 'visible' => false]];
        $values = ['title' => [3 => 'New'], 'question' => [3 => 'New?'], 'visible' => [3 => 0]];
        foreach (['submitbutton' => false, 'showall' => true] as $button => $visible) {
            form\chapters_form::mock_submit(['id' => $this->transcript->id, $button => 'x'] + $values);
            $form = new form\chapters_form(null, ['chapters' => $chapters]);
            $this->assertEquals(
                [3 => ['title' => 'New', 'question' => 'New?', 'visible' => $visible]],
                $form->chapters($form->get_data())
            );
        }
    }

    /**
     * Chapters, questions and the jobs that made them go with the transcript.
     */
    public function test_deletion(): void {
        global $DB;
        $this->assertSame(jobs::READY, $this->suggest()->status);
        $this->assertSame(1, $DB->count_records(chapters::TABLE));
        $this->assertTrue(jobs::delete($this->transcript->id));
        foreach ([chapters::TABLE, jobs::TABLE, jobs::SEGMENTS] as $table) {
            $this->assertSame(0, $DB->count_records($table));
        }
    }

    /**
     * Long and odd text becomes one short line.
     */
    public function test_tidy(): void {
        $this->assertSame('a b', chapters::tidy(" a\t\n\x07 b ", 10));
        $this->assertSame("ääää\u{2026}", chapters::tidy('ääääää', 5));
    }
}
