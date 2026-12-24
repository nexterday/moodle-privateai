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

namespace local_paperexams;

use local_paperexams\local\booklets;
use local_paperexams\local\exam;
use local_paperexams\local\marking;
use local_paperexams\local\pages;
use local_paperexams\local\reader;
use local_paperexams\local\suggestions;
use local_paperexams\local\view;
use local_paperexams\task\suggest_points;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\local\suggestions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\task\suggest_points::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_paperexams\event\points_suggested::class)]
/**
 * Tests of suggested points: only for a text a teacher has checked, and never as a grade.
 *
 * @package    local_paperexams
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_paperexams\local\suggestions
 * @covers     \local_paperexams\task\suggest_points
 * @covers     \local_paperexams\event\points_suggested
 */
final class suggestions_test extends \advanced_testcase {
    use tests\suggestion_exam;

    /**
     * From the checked text to a suggestion, which is no grade.
     */
    public function test_guide(): void {
        $exam = $this->make_exam();
        $this->assertSame('', suggestions::obstacle($exam));
        // What is crossed out does not reach the teacher as an answer.
        $this->assertSame('I = 0.3 A, n<30', suggestions::text($exam, 1));
        suggestions::start($exam, 1, $this->teacher, " I = 0.3 A, n<30\n");
        $this->assertTrue(suggestions::export($exam, 1)['waiting']);
        $this->assertSame(0, suggestions::part($exam, 1));
        $sink = $this->redirectEvents();
        $this->run_tasks();
        $events = array_filter($sink->get_events(), static fn(\core\event\base $e): bool
            => $e instanceof \local_paperexams\event\points_suggested);
        $this->assertCount(1, $events);
        $this->assertStringContainsString('booklet 1', reset($events)->get_description());

        $input = array_values(array_filter(array_column($this->engine->requests, 'input')))[0];
        $this->assertSame(['Calculate the current.', 'I = 0.3 A, n<30'], [$input['questions'], $input['answer']]);
        $this->assertEquals([['name' => 'Current', 'description' => "0.3 A\nWith unit", 'points' => 2]], $input['criteria']);
        $item = suggestions::export($exam, 1)['items'][0];
        $this->assertSame(['1.5 of 2', '1.5', 0, 'n<30'], [$item['points'], $item['value'], $item['level'], $item['quote']]);
        $this->assertSame(suggestions::SHOWN, suggestions::part($exam, 1));
        $this->assertNull(marking::current($exam, $this->learners[0]));

        // A changed question makes them useless, and so does another page.
        $exam->save(1, 0, suggestions::SHOWN, 'Calculate the power.');
        $export = suggestions::export($exam, 1);
        $this->assertSame([true, []], [$export['outdated'], $export['items']]);
        $id = (int)array_key_first(pages::of($exam, 2));
        pages::place($exam, $id, 1, 1);
        $this->assertNull(suggestions::get($exam, 1));
        $this->assertSame(suggestions::SHOWN, suggestions::part($exam, 1));
        // One of two scans for the same place is from somebody else.
        $this->assertTrue(suggestions::is_mixed($exam, 1));
        $this->expectException(\moodle_exception::class);
        suggestions::start($exam, 1, $this->teacher, 'Text');
    }

    /**
     * Levels go to the model from the lowest and come back as those of the rubric.
     */
    public function test_rubric(): void {
        global $DB;
        $exam = $this->make_exam('rubric');
        suggestions::start($exam, 1, $this->teacher, 'Text');
        $this->run_tasks();
        $input = array_values(array_filter(array_column($this->engine->requests, 'input')))[0];
        $this->assertSame(['None', 'Partly', 'Full'], array_column($input['criteria'][0]['levels'], 'text'));
        $item = suggestions::export($exam, 1)['items'][0];
        $this->assertSame(['1 of 3', 'Partly', ''], [$item['points'], $item['leveltext'], $item['value']]);
        $this->assertSame('Partly', $DB->get_field('gradingform_rubric_levels', 'definition', ['id' => $item['level']]));
    }

    /**
     * Impossible points are no suggestion.
     */
    public function test_impossible_points(): void {
        $exam = $this->make_exam();
        $this->engine->results = ['suggest_points' => ['criteria' => [['points' => 9, 'quote' => ['x'], 'doubtful' => true]]]];
        suggestions::start($exam, 1, $this->teacher, 'Text');
        $this->run_tasks();
        $item = suggestions::export($exam, 1)['items'][0];
        $this->assertSame([false, '', '', true], [$item['has'], $item['value'], $item['quote'], $item['doubtful']]);
    }

    /**
     * It is off for the site and for each exam, and needs criteria.
     */
    public function test_switches(): void {
        $exam = $this->make_exam('');
        $this->assertSame(get_string('suggest:nocriteria', exam::COMPONENT), suggestions::obstacle($exam));
        $this->assertNotNull(suggestions::export($exam, 1));
        $exam->save(1, 0);
        $this->assertTrue(suggestions::is_on($exam));
        $exam->save(1, 0, 0);
        $this->assertNull(suggestions::export($exam, 1));
        $exam->save(1, 0, suggestions::SHOWN, 'Q');
        unset_config('suggestions', exam::COMPONENT);
        $this->assertFalse(suggestions::is_on($exam));
        $this->assertSame([null, null], array_column(view::index($exam, $this->teacher)['rows'], 'checkurl'));
        $other = exam::open((int)$this->getDataGenerator()->create_module('assign', ['course' => $this->course->id])->cmid);
        $other->save(1, 0);
        $this->assertSame(0, (int)$other->record->suggest);
    }

    /**
     * Nothing is sent when something has changed since the teacher asked.
     *
     * @dataProvider changes
     * @param string $change What changes.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('changes')]
    public function test_changed_meanwhile(string $change): void {
        global $DB;
        $exam = $this->make_exam();
        suggestions::start($exam, 1, $this->teacher, 'Text');
        match ($change) {
            'rights' => role_unassign_all(['userid' => $this->teacher]),
            'enrolment' => $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $this->teacher]),
            'site' => set_config('suggestions', 0, exam::COMPONENT),
            'exam' => $exam->save(1, 0, 0),
            'outside' => $DB->set_field('local_privateai_conns', 'config', json_encode(['url' => 'https://8.8.8.8']), [
                'kind' => 'engine']),
        };
        \local_privateai\local\engine::reset();
        accesslib_clear_all_caches_for_unit_testing();
        $before = count($this->engine->requests);
        $this->run_tasks();
        $this->assertCount($before, $this->engine->requests);
        $this->assertEquals(suggestions::FAILED, $DB->get_field(suggestions::TABLE, 'state', []));
    }

    /**
     * What can change.
     *
     * @return array[]
     */
    public static function changes(): array {
        return array_map(static fn(string $change): array => ['change' => $change], [
            'rights', 'enrolment', 'site', 'exam', 'outside']);
    }

    /**
     * A model that fails is asked once more, then the teacher marks without it.
     */
    public function test_failure(): void {
        global $DB;
        $exam = $this->make_exam();
        $this->engine->results = ['suggest_points' => static fn(): array => throw new \moodle_exception('error')];
        suggestions::start($exam, 1, $this->teacher, 'Text');
        $this->run_tasks();
        $this->assertEquals(suggestions::WAITING, $DB->get_field(suggestions::TABLE, 'state', []));
        $DB->set_field('task_adhoc', 'nextruntime', 1, ['component' => exam::COMPONENT]);
        $this->run_tasks();
        $this->assertTrue(suggestions::export($exam, 1)['failed']);
        $this->assertSame(0, $DB->count_records('task_adhoc', ['component' => exam::COMPONENT]));
    }

    /**
     * Teachers get suggestions only for learners of their own groups, also when the task runs later.
     */
    public function test_groups(): void {
        global $DB;
        $exam = $this->make_exam('guide', ['groupmode' => SEPARATEGROUPS]);
        $gen = $this->getDataGenerator();
        $tutor = (int)$gen->create_and_enrol($this->course, 'teacher')->id;
        $group = $gen->create_group(['courseid' => $this->course->id]);
        foreach ([$tutor, $this->learners[0]] as $userid) {
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        foreach ($this->learners as $learner) {
            suggestions::start($exam, booklets::number_of($exam, $learner), $tutor, 'Text');
        }
        $this->run_tasks();
        foreach ([suggestions::DONE, suggestions::FAILED] as $i => $state) {
            $number = booklets::number_of($exam, $this->learners[$i]);
            $this->assertEquals($state, $DB->get_field(suggestions::TABLE, 'state', ['booklet' => $number]));
        }
    }

    /**
     * Small and unknown models come with a warning.
     */
    public function test_warning(): void {
        $exam = $this->make_exam();
        $found = [];
        foreach (['qwen2.5:32b', 'llama3.1:8b-instruct', 'big:70b', 'mixtral:8x7b', 'other'] as $model) {
            set_config('chatmodel', $model, 'local_privateai');
            \local_privateai\backend\factory::reset();
            $warning = suggestions::warning($exam);
            $found[] = match ($warning) {
                '' => 'tried',
                get_string('suggest:small', exam::COMPONENT, $model) => 'small',
                get_string('suggest:untried', exam::COMPONENT, $model) => 'untried',
                default => $warning,
            };
        }
        $this->assertSame(['tried', 'small', 'untried', 'untried', 'untried'], $found);
    }

    /**
     * A server only for this plugin counts for the warnings, not the one everybody else uses.
     */
    public function test_own_server(): void {
        $exam = $this->make_exam();
        $this->assertFalse(reader::sends_outside());
        $id = \local_privateai\local\connections::save((object)['name' => 'Exams', 'kind' => 'backend', 'driver' => 'openai',
            'enabled' => 1, 'allowremote' => 1, 'config' => ['url' => 'https://8.8.8.8/v1', 'apikey' => 'x',
                'chatmodel' => 'large:70b', 'embedmodel' => '', 'visionmodel' => '']]);
        suggestions::start($exam, 1, $this->teacher, 'Text');
        \local_privateai\local\clients::set_policy(exam::COMPONENT, ['enabled' => 1, 'route' => $id]);
        \local_privateai\backend\factory::reset();
        $this->assertTrue(reader::sends_outside());
        $this->assertTrue(\local_privateai\api::get_capabilities()['local']);
        $this->assertSame(get_string('suggest:untried', exam::COMPONENT, 'large:70b'), suggestions::warning($exam));
        // A text confirmed for the server of the institution is not sent to another one.
        $before = count($this->engine->requests);
        $this->run_tasks();
        $this->assertCount($before, $this->engine->requests);
        $this->assertTrue(suggestions::export($exam, 1)['failed']);
    }

    /**
     * The next booklet is one without points and suggestions.
     */
    public function test_next_to_check(): void {
        $exam = $this->make_exam('');
        $this->assertSame(2, view::next_to_check($exam, [1, 2], 1));
        marking::save($exam, $this->teacher, booklets::writer_of($exam, 2), (object)['grade' => '3'], null);
        $this->assertSame(0, view::next_to_check($exam, [1, 2], 1));
    }
}
