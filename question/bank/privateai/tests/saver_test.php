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

use qbank_privateai\event\questions_saved;
use qbank_privateai\local\jobs;
use qbank_privateai\local\kind\base as kind;
use qbank_privateai\local\saver;
use qbank_privateai\output\review;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\local\saver::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\event\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\event\questions_saved::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\qbank_privateai\output\review::class)]
/**
 * Chosen questions reach the question bank.
 *
 * @covers     \qbank_privateai\local\saver
 * @covers     \qbank_privateai\event\base
 * @covers     \qbank_privateai\event\questions_saved
 * @covers     \qbank_privateai\output\review
 * @package    qbank_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class saver_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A finished job with one question of each type.
     *
     * @param \context $context Question bank.
     * @param \stdClass $teacher Teacher.
     * @param int $cmid Material.
     * @return \stdClass Job.
     */
    private function finished(\context $context, \stdClass $teacher, int $cmid): \stdClass {
        $job = $this->write_job($context, $teacher, ['cmids' => [$cmid],
            'counts' => array_fill_keys(array_keys(kind::all()), 1)]);
        $this->redirectMessages();
        $this->run_tasks();
        return jobs::get($job->id);
    }

    /**
     * All types are saved with tags, as drafts, and only once.
     */
    public function test_save(): void {
        global $DB;
        $this->mock();
        [$context, $teacher, $page, $category] = $this->bank();
        $job = $this->finished($context, $teacher, (int)$page->cmid);
        $this->assertCount(5, $job->result['questions']);
        $sink = $this->redirectEvents();
        $chosen = [0 => 'evaluate', 1 => 'nonsense', 2 => 'apply', 3 => 'apply', 4 => 'apply', 9 => 'apply'];
        $this->assertSame(5, saver::save($job, $chosen, (int)$category->id, false));
        $events = array_values(array_filter($sink->get_events(), static fn($event): bool => $event instanceof questions_saved));
        $this->assertCount(1, $events);
        $this->assertSame(['questions' => 5, 'categoryid' => (int)$category->id], $events[0]->other);
        $this->assertEquals($teacher->id, $events[0]->userid);
        $this->assertStringContainsString("saved '5'", $events[0]->get_description());

        $entries = $DB->get_records('question_bank_entries', ['questioncategoryid' => $category->id]);
        $this->assertCount(5, $entries);
        $this->assertSame(5, $DB->count_records('question_versions', ['status' => 'draft']));
        $saved = jobs::get($job->id)->result['questions'];
        $this->assertSame('evaluate', $saved[0]['level']);
        $tags = \core_tag_tag::get_item_tags_array('core_question', 'question', $saved[0]['questionid']);
        $this->assertEqualsCanonicalizing(['Private AI', 'Bloom: evaluate', 'Source: Rivers'], array_values($tags));
        $this->assertSame(0, saver::save($job, $chosen, (int)$category->id, false));

        // Everything Moodle needs for an attempt is there.
        foreach ($saved as $question) {
            $loaded = \question_bank::load_question($question['questionid']);
            $this->assertSame($question['type'], $loaded->qtype->name());
            $this->assertNotEmpty($loaded->questiontext);
        }
    }

    /**
     * Questions can be ready at once, and the right answer gets the marks.
     */
    public function test_ready(): void {
        global $DB;
        $this->mock();
        [$context, $teacher, $page, $category] = $this->bank();
        $job = $this->finished($context, $teacher, (int)$page->cmid);
        $this->assertSame(1, saver::save($job, [0 => 'apply'], (int)$category->id, true));
        $id = jobs::get($job->id)->result['questions'][0]['questionid'];
        $this->assertSame('ready', $DB->get_field('question_versions', 'status', ['questionid' => $id]));
        $answers = $DB->get_records_menu('question_answers', ['question' => $id], 'id', 'answer, fraction');
        $this->assertEquals(['<p>Mock answer</p>' => 1, '<p>Mock wrong1</p>' => 0, '<p>Mock wrong2</p>' => 0,
            '<p>Mock wrong3</p>' => 0], $answers);
    }

    /**
     * Categories of other question banks are refused.
     */
    public function test_foreign_category(): void {
        $this->mock();
        [, , , $foreign] = $this->bank();
        [$context, $teacher, $page] = $this->bank();
        $job = $this->finished($context, $teacher, (int)$page->cmid);
        $this->expectExceptionMessage('does not belong to this question bank');
        saver::save($job, [0 => 'apply'], (int)$foreign->id, false);
    }

    /**
     * Without the right to add questions nothing is saved.
     */
    public function test_no_right(): void {
        global $DB;
        $this->mock();
        [$context, $teacher, $page, $category] = $this->bank();
        $job = $this->finished($context, $teacher, (int)$page->cmid);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/question:add', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertSame([], saver::categories($context));
        $this->expectException(\required_capability_exception::class);
        saver::save($job, [0 => 'apply'], (int)$category->id, false);
    }

    /**
     * The page shows what is saved and what is open.
     */
    public function test_page(): void {
        global $PAGE;
        $this->mock();
        [$context, $teacher, $page, $category] = $this->bank();
        $PAGE->set_url('/');
        $job = $this->finished($context, $teacher, (int)$page->cmid);
        saver::save($job, [0 => 'apply'], (int)$category->id, false);
        $export = review::export(jobs::get($job->id), $context, $category->id . ',' . $context->id);
        $this->assertSame([true, false, false, false, false], array_column($export['questions'], 'issaved'));
        $this->assertTrue($export['canpick']);
        $selected = array_filter(array_merge(...array_column($export['categories'], 'options')), static fn(array $option): bool
            => $option['selected']);
        $this->assertCount(1, $selected);
        $html = $PAGE->get_renderer('core')->render_from_template('qbank_privateai/review', $export);
        $this->assertStringNotContainsString('name="pick[0]"', $html);
        $this->assertStringContainsString('name="pick[1]"', $html);
        $list = review::export_list(jobs::written_for($context, (int)$teacher->id), $context);
        $this->assertSame(5, $list['jobs'][0]['questions']);
    }
}
