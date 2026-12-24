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

namespace local_privateai\external;

use local_privateai\local\context_settings;
use local_privateai\local\passages;
use local_privateai\local\policy;
use local_privateai\testcase_trait;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\passages::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\external\get_passage::class)]
/**
 * Opening the passages behind an answer.
 *
 * @covers     \local_privateai\local\passages
 * @covers     \local_privateai\external\get_passage
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_passage_test extends \advanced_testcase {
    use testcase_trait;

    /**
     * A course with a page that was read, and a learner who asked about it.
     *
     * @return array Course, module, learner and the source of the page in the answer.
     */
    private function asked(): array {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, , $student] = $this->course_with_page();
        $this->setAdminUser();
        (new \local_privateai\indexer())->index_course($course);
        $this->setUser($student);
        $data = $this->ws('local_privateai_ask', ['question' => 'What is the median?', 'courseid' => $course->id])['data'];
        $sources = array_column($data['sources'], null, 'label');
        return [$course, $cm, $student, $sources['Lagemaße']];
    }

    /**
     * Open a source.
     *
     * @param array $source Source of an answer.
     * @return array
     */
    private function open(array $source): array {
        $response = $this->ws('local_privateai_get_passage', array_intersect_key($source, ['type' => 0, 'id' => 0, 'hash' => 0]));
        $this->assertFalse($response['error'], json_encode($response));
        return $response['data'];
    }

    /**
     * Every source of an answer opens, word for word, and is stored that way.
     */
    public function test_open(): void {
        global $DB;
        [$course, $cm, $student, $source] = $this->asked();
        $passage = $this->open($source);
        $this->assertSame('ok', $passage['state']);
        $this->assertStringContainsString('The median is the middle value of an ordered list.', $passage['text']);
        $this->assertSame($cm->url->out(false), $passage['url']);
        $stored = json_decode($DB->get_field('local_privateai_messages', 'sources', ['role' => 'assistant']), true);
        $this->assertNotEmpty($stored);
        foreach (passages::clean($stored) as $entry) {
            $this->assertSame('ok', $this->open($entry)['state'], $entry['label']);
        }
    }

    /**
     * Changed text is not shown, and a removed page leaves nothing.
     */
    public function test_changed_and_removed(): void {
        [$course, $cm, $student, $source] = $this->asked();
        $passage = $this->open(['hash' => sha1('Another text')] + $source);
        $this->assertSame(['changed', '', 'Lagemaße'], [$passage['state'], $passage['text'], $passage['label']]);
        \local_privateai\db_manager::get_store()->delete_where(['cmid' => (int)$cm->id]);
        $this->assertSame(['state' => 'gone', 'label' => '', 'url' => '', 'text' => ''], $this->open($source));
    }

    /**
     * Who lost access reads nothing, not even the title.
     */
    public function test_lost_access(): void {
        [$course, $cm, $student, $source] = $this->asked();
        $gone = ['state' => 'gone', 'label' => '', 'url' => '', 'text' => ''];

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame($gone, $this->open($source));

        $this->setUser($student);
        set_coursemodule_visible($cm->id, 0);
        $this->assertSame($gone, $this->open($source));
        set_coursemodule_visible($cm->id, 1);
        $this->assertSame('ok', $this->open($source)['state']);

        context_settings::save_overrides(\context_module::instance($cm->id), ['enabled' => 0]);
        $this->assertSame($gone, $this->open($source));
        context_settings::save_overrides(\context_module::instance($cm->id), []);

        $enrol = enrol_get_plugin('manual');
        $instance = array_filter(enrol_get_instances($course->id, true), static fn($i) => $i->enrol === 'manual');
        $enrol->unenrol_user(reset($instance), $student->id);
        $this->assertSame($gone, $this->open($source));
    }

    /**
     * Private passages belong to one person.
     */
    public function test_private(): void {
        [$course, , $student] = $this->asked();
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $chunk = $this->pai()->create_chunk(['courseid' => $course->id, 'userid' => $student->id, 'isprivate' => 1,
            'sourcetype' => 'grades', 'sourceid' => $student->id, 'chunktext' => 'Grade: 4 of 6']);
        [$source] = passages::describe([$chunk]);
        $this->assertSame('Grade: 4 of 6', $this->open($source)['text']);
        $this->setUser($other);
        $this->assertSame('gone', $this->open($source)['state']);
    }

    /**
     * No passages while AI is paused or during a quiz attempt.
     */
    public function test_locks(): void {
        global $DB;
        [$course, , $student, $source] = $this->asked();
        $arguments = array_intersect_key($source, ['type' => 0, 'id' => 0, 'hash' => 0]);
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $this->insert_open_attempt((int)$quiz->id, (int)$student->id);
        $response = $this->ws('local_privateai_get_passage', $arguments);
        $this->assertSame('error:assessmentactive', $response['exception']->errorcode ?? '');
        $DB->delete_records('quiz_attempts');
        $this->assertSame('ok', $this->open($source)['state']);
        policy::set(policy::PAUSE, true);
        $response = $this->ws('local_privateai_get_passage', $arguments);
        $this->assertTrue($response['error']);
    }

    /**
     * When an answer names no source.
     */
    public function test_names_none(): void {
        $sources = [['index' => 1, 'label' => 'A', 'url' => '']];
        $this->assertFalse(passages::names_none('It is so [1].', $sources, []));
        $this->assertFalse(passages::names_none('It is so [2, 1].', $sources, []));
        $this->assertTrue(passages::names_none('It is so [2].', $sources, []));
        $this->assertTrue(passages::names_none('It is so.', [], []));
        $this->assertFalse(passages::names_none('It is so.', $sources, [['title' => 'Sum']]));
        $this->assertFalse(passages::names_none('It is so.', passages::own_data(), []));
        $this->assertFalse(passages::names_none('AI is switched off for this topic.', null, []));
    }
}
