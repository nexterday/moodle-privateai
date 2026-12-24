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

namespace mod_aisimulator;

use local_privateai\local\clients;
use local_privateai\local\policy;
use mod_aisimulator\local\attempts;
use mod_aisimulator\local\gate;
use mod_aisimulator\local\simulation;
use mod_aisimulator\local\text;
use mod_aisimulator\output\attempt_page;
use mod_aisimulator\output\view_page;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\partner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\material::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\speech::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\gate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\local\text::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\external\send_turn::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\external\speak_turn::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\output\view_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\output\attempt_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\output\transcript::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_aisimulator\event\base::class)]
/**
 * What learners do in a simulation: talk, write, listen and hand in.
 *
 * @covers     \mod_aisimulator\local\attempts
 * @covers     \mod_aisimulator\local\partner
 * @covers     \mod_aisimulator\local\material
 * @covers     \mod_aisimulator\local\speech
 * @covers     \mod_aisimulator\local\gate
 * @covers     \mod_aisimulator\local\text
 * @covers     \mod_aisimulator\external\send_turn
 * @covers     \mod_aisimulator\external\speak_turn
 * @covers     \mod_aisimulator\output\view_page
 * @covers     \mod_aisimulator\output\attempt_page
 * @covers     \mod_aisimulator\output\transcript
 * @covers     \mod_aisimulator\event\base
 * @package    mod_aisimulator
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempts_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string First bytes of a WebM file. */
    private const WEBM = "\x1A\x45\xDF\xA3 sound";

    /**
     * A conversation from the first words of the partner to handing it in.
     */
    public function test_conversation(): void {
        $simulation = $this->simulation(['maxturns' => 2, 'briefing' => 'She smokes.', 'level' => 'A2', 'language' => 'en']);
        $this->setUser($this->student);
        $html = $this->html(new view_page($simulation, (int)$this->student->id, ''), 'view');
        $this->assertStringContainsString('Maria Weber', $html);
        $this->assertStringContainsString('Empathy', $html);
        $this->assertStringNotContainsString('She smokes', $html);

        $sink = $this->redirectEvents();
        $id = attempts::start($simulation, (int)$this->student->id);
        $this->assertSame($id, attempts::start($simulation, (int)$this->student->id));
        $answer = $this->ws($this->student, 'send_turn', ['attemptid' => $id]);
        $this->assertSame(['Mock answer: Good morning.'], array_column($answer['turns'], 'text'));
        $this->assertSame(2, $answer['left']);
        $answer = $this->ws($this->student, 'send_turn', ['attemptid' => $id, 'text' => " Hello\r\nMrs Weber "]);
        $this->assertSame(["Hello\nMrs Weber", 'Mock answer: Hello Mrs Weber'], array_map(
            static fn(string $text): string => str_replace("Mock answer: Hello\n", 'Mock answer: Hello ', $text),
            array_column($answer['turns'], 'text')
        ));
        $this->assertSame(['error' => 'error:nothingsaid'], $this->ws($this->student, 'send_turn', ['attemptid' => $id]));
        $answer = $this->ws($this->student, 'send_turn', ['attemptid' => $id, 'text' => 'Goodbye']);
        $this->assertSame(0, $answer['left']);
        $this->assertSame(
            ['error' => 'error:full'],
            $this->ws($this->student, 'send_turn', ['attemptid' => $id, 'text' => 'One more'])
        );

        [$first, , $last] = $this->inputs();
        $this->assertSame([[], 'She smokes.', 'English', 'A2', false], [$first['turns'], $first['briefing'], $first['language'],
            $first['level'], $first['last']]);
        $this->assertTrue($last['last']);
        $this->assertSame(['partner', 'learner', 'partner', 'learner'], array_column($last['turns'], 'speaker'));
        $html = $this->html(new attempt_page($simulation, attempts::get($id), ''), 'attempt');
        $this->assertStringContainsString('Goodbye', $html);
        $this->assertStringNotContainsString('She smokes', $html);
        attempts::submit($simulation, $id);
        $this->assert_refused('error:over', static fn() => attempts::submit($simulation, $id));
        $attempt = attempts::get($id);
        $this->assertSame(attempts::SUBMITTED, $attempt->state);
        $this->assertCount(4, $attempt->assessment['criteria']);
        $this->assertCount(1, $this->tasks());
        $html = $this->html(new attempt_page($simulation, $attempt, ''), 'attempt');
        $this->assertStringContainsString(get_string('attempt:waiting_teacher', 'mod_aisimulator'), $html);
        $this->assertStringNotContainsString('asim-say', $html);

        $events = array_values(array_filter($sink->get_events(), static fn($event): bool => $event instanceof event\base));
        $this->assertSame([event\attempt_started::class, event\attempt_submitted::class], array_map(get_class(...), $events));
        foreach ($events as $event) {
            $this->assertEquals([$id, $this->student->id], [$event->objectid, $event->relateduserid]);
            $this->assertStringContainsString("attempt with id '$id'", $event->get_description());
            $this->assertNotSame('', $event->get_name());
            $this->assertEventContextNotUsed($event);
        }
    }

    /**
     * When there is no answer, nothing is stored, so learners can send their words again.
     */
    public function test_failure(): void {
        $simulation = $this->simulation();
        $attempt = $this->attempt($simulation);
        $results = $this->mock->engine->results;
        $this->mock->engine->results['play_role'] = ['text' => ' '];
        $this->assertSame(
            ['error' => 'error:noreply'],
            $this->ws($this->student, 'send_turn', ['attemptid' => $attempt->id, 'text' => 'Hello'])
        );
        $this->mock->engine->results = $results;
        $this->mock->errors['/api/chat'] = 'out of memory';
        $this->assertArrayHasKey('error', $this->ws($this->student, 'send_turn', ['attemptid' => $attempt->id, 'text' => 'Hello']));
        $this->assertCount(2, attempts::turns($attempt->id));
    }

    /**
     * Learners speak and listen. Their recording is not kept.
     */
    public function test_voice(): void {
        global $DB;
        $simulation = $this->simulation();
        $attempt = $this->attempt($simulation);
        $audio = base64_encode(self::WEBM);
        $this->setUser($this->student);
        $this->assertStringNotContainsString(
            'data-action="record"',
            $this->html(new attempt_page($simulation, $attempt, ''), 'attempt')
        );
        $hub = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $hub->create_media_connection();
        $hub->create_speech_connection();
        $html = $this->html(new attempt_page($simulation, $attempt, ''), 'attempt');
        $this->assertStringContainsString('data-action="record"', $html);
        $this->assertStringContainsString('data-action="listen"', $html);

        $answer = $this->ws($this->student, 'send_turn', ['attemptid' => $attempt->id, 'audio' => $audio]);
        $this->assertSame('Water evaporates. Then it rains.', $answer['turns'][0]['text']);
        $this->assertEquals(1, $DB->get_field(attempts::TURNS, 'spoken', ['id' => $answer['turns'][0]['id']]));
        $this->assertTrue(get_file_storage()->is_area_empty($simulation->context->id, 'mod_aisimulator', 'speech'));
        $sound = $this->ws($this->student, 'speak_turn', ['attemptid' => $attempt->id, 'turnid' => $answer['turns'][1]['id']]);
        $this->assertNotSame('', $sound['audio']);
        $this->assertSame(
            ['error' => 'invalidrecord'],
            $this->ws($this->student, 'speak_turn', ['attemptid' => $attempt->id, 'turnid' => $answer['turns'][0]['id']])
        );

        $args = ['attemptid' => $attempt->id, 'audio' => base64_encode('<?php')];
        $this->assertSame(['error' => 'error:recording'], $this->ws($this->student, 'send_turn', $args));
        $this->mock->transcript = ['text' => ' ... ', 'segments' => []];
        $args['audio'] = $audio;
        $this->assertSame(['error' => 'error:notheard'], $this->ws($this->student, 'send_turn', $args));
        $heard = $DB->count_records('local_privateai_traces', ['purpose' => 'transcribe']);
        $DB->set_field('aisimulator', 'maxturns', 1);
        $this->assertSame(['error' => 'error:full'], $this->ws($this->student, 'send_turn', $args));
        $this->assertSame($heard, $DB->count_records('local_privateai_traces', ['purpose' => 'transcribe']));
        $DB->set_field('aisimulator', 'maxturns', 10);
        $DB->set_field('aisimulator', 'allowvoice', 0);
        $this->assertSame(['error' => 'error:recording'], $this->ws($this->student, 'send_turn', $args));
    }

    /**
     * A coach answers entries of a logbook with pages of the course.
     */
    public function test_logbook(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Hygiene']);
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_chunk(['courseid' => $this->course->id,
            'cmid' => $page->cmid, 'chunktext' => 'Disinfect your hands before and after contact with a patient.',
            'sourcelabel' => 'Hygiene', 'sourceurl' => '/mod/page/view.php?id=' . $page->cmid]);
        $simulation = $this->simulation(['template' => 'logbook', 'maxattempts' => 5]);
        $this->assertSame([1, 1, 20], [$simulation->record->maxattempts, $simulation->record->usecourse,
            $simulation->record->maxturns]);
        $this->setUser($this->student);
        $id = attempts::start($simulation, (int)$this->student->id);
        $this->assertSame(['error' => 'error:nothingsaid'], $this->ws($this->student, 'send_turn', ['attemptid' => $id]));
        $this->mock->engine->results['coach_entry'] = ['text' => 'You disinfected your hands [1]. Why before contact?',
            'sources' => [1, 7]];
        $entry = 'Today I had to disinfect my hands before and after contact with a patient.';
        $answer = $this->ws($this->student, 'send_turn', ['attemptid' => $id, 'text' => $entry]);
        $reply = $answer['turns'][1];
        $this->assertSame('You disinfected your hands [1]. Why before contact?', $reply['text']);
        $this->assertSame(['Hygiene'], array_column($reply['sources'], 'label'));
        $this->assertStringStartsWith('https://www.example.com/moodle/mod/page/', $reply['sources'][0]['url']);
        [$input] = $this->inputs();
        $this->assertSame($entry, $input['turns'][0]['text']);
        $this->assertStringContainsString('Disinfect your hands', $input['passages'][0]['text']);
        $html = $this->html(new attempt_page($simulation, attempts::get($id), ''), 'attempt');
        $this->assertStringContainsString('/mod/page/view.php?id=' . $page->cmid, $html);
        $this->assertStringContainsString(get_string('attempt:entry', 'mod_aisimulator'), $html);
        $this->assertStringContainsString(
            get_string('fact:names', 'mod_aisimulator'),
            $this->html(new view_page($simulation, (int)$this->student->id, ''), 'view')
        );
    }

    /**
     * Attempts belong to their learner, and only graders who may see the learner can open them.
     */
    public function test_access(): void {
        $simulation = $this->simulation(['groupmode' => SEPARATEGROUPS]);
        $attempt = $this->attempt($simulation);
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->assertSame(
            ['error' => 'error:noattempt'],
            $this->ws($other, 'send_turn', ['attemptid' => $attempt->id, 'text' => 'Hello'])
        );
        $this->assertSame(
            ['error' => 'error:noattempt'],
            $this->ws($other, 'speak_turn', ['attemptid' => $attempt->id, 'turnid' => 1])
        );
        $this->assert_refused('nopermissions', static fn() => gate::require_grade($simulation, $attempt));

        $this->setUser($this->teacher);
        gate::require_grade($simulation, $attempt);
        $trial = $this->attempt($simulation, attempts::OPEN, ['userid' => $other->id, 'preview' => 1]);
        $this->assert_refused('error:notyourlearner', static fn() => gate::require_grade($simulation, $trial));
        $tutor = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $this->setUser($tutor);
        $this->assert_refused('error:notyourlearner', static fn() => gate::require_grade($simulation, $attempt));
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        foreach ([$tutor, $this->student] as $user) {
            groups_add_member($group->id, $user->id);
        }
        gate::require_grade(simulation::from_instance($simulation->record->id), $attempt);
    }

    /**
     * Times and the number of attempts limit learners, not teachers who try a simulation out.
     */
    public function test_limits(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(1800000000);
        $simulation = $this->simulation(['timeopen' => 1800000100, 'timeclose' => 1800000200, 'maxattempts' => 1]);
        $userid = (int)$this->student->id;
        $start = static fn(): int => attempts::start($simulation, $userid);
        $this->setUser($this->student);
        $this->assert_refused('error:cannotstart', $start);
        $this->assertStringNotContainsString(
            'name="action"',
            $this->html(new view_page($simulation, $userid, ''), 'view')
        );
        $trial = attempts::get(attempts::start($simulation, (int)$this->teacher->id));
        $this->assertSame(1, $trial->preview);

        $clock->bump(100);
        $id = $start();
        attempts::say($simulation, $id, 'Hello');
        $clock->bump(100);
        $this->assert_refused('notice:closed', static fn() => attempts::say($simulation, $id, 'Hello again'));
        $page = new attempt_page($simulation, attempts::get($id), '');
        $this->assertFalse($page->can_talk());
        $this->assertStringContainsString(get_string('notice:closed', 'mod_aisimulator'), $this->html($page, 'attempt'));

        // What is still open is handed in by the scheduled task.
        $this->assertSame(1, attempts::submit_overdue());
        $this->assertSame(0, attempts::submit_overdue());
        $this->assertSame(attempts::SUBMITTED, attempts::get($id)->state);
        $this->assertSame(attempts::OPEN, attempts::get($trial->id)->state);

        $DB->set_field('aisimulator', 'timeclose', 0);
        $simulation = simulation::from_instance($simulation->record->id);
        $this->assertSame(
            get_string('notice:noattempts', 'mod_aisimulator'),
            attempts::obstacle($simulation, $userid, attempts::of_user($simulation, $userid))
        );
        $this->assert_refused('error:cannotstart', static fn(): int => attempts::start($simulation, $userid));
    }

    /**
     * Breakers and switches of the hub count here too.
     */
    public function test_switched_off(): void {
        $simulation = $this->simulation();
        $attempt = $this->attempt($simulation);
        $userid = (int)$this->student->id;
        $args = ['attemptid' => $attempt->id, 'text' => 'Hello'];
        policy::set(policy::GROUNDED, true);
        $this->assertSame(get_string('notice:grounded', 'mod_aisimulator'), gate::obstacle($simulation, $userid));
        $this->assertSame('', gate::obstacle($this->simulation(['usecourse' => 1]), $userid));
        $this->assertSame(['error' => 'error:resting'], $this->ws($this->student, 'send_turn', $args));
        $this->setAdminUser();
        policy::set(policy::GROUNDED, false);
        policy::set(policy::PAUSE, true);
        $this->assertNotSame('', gate::obstacle($simulation, $userid));
        policy::set(policy::PAUSE, false);
        clients::set_policy('mod_aisimulator', ['enabled' => 0]);
        $this->assertSame(get_string('notice:off', 'mod_aisimulator'), gate::obstacle($simulation, $userid));
        $this->setUser($this->student);
        $html = $this->html(new attempt_page($simulation, $attempt, gate::obstacle($simulation, $userid)), 'attempt');
        $this->assertStringContainsString(get_string('notice:off', 'mod_aisimulator'), $html);
        $this->assertStringNotContainsString('asim-say', $html);
        // An open attempt can still be handed in.
        $this->assertStringContainsString('value="submit"', $html);
        $this->assertSame([], $this->inputs());
    }

    /**
     * The partner knows a lot, so it is silent while its learner has a quiz attempt open. Handing in still works.
     */
    public function test_open_quiz_attempt(): void {
        global $DB;
        $simulation = $this->simulation(['usecourse' => 1]);
        $attempt = $this->attempt($simulation);
        $userid = (int)$this->student->id;
        $args = ['attemptid' => $attempt->id, 'text' => 'What is the answer to question 3?'];
        $quizattempt = $this->getDataGenerator()->get_plugin_generator('local_privateai')
            ->create_open_quiz_attempt((int)$this->course->id, $userid);
        $this->assertSame(get_string('notice:quiz', 'mod_aisimulator'), gate::obstacle($simulation, $userid));
        $this->assertSame('', gate::obstacle($simulation, (int)$this->teacher->id));
        $this->assertSame(['error' => 'error:resting'], $this->ws($this->student, 'send_turn', $args));
        $this->assertSame([], $this->inputs());
        $this->setUser($this->student);
        $html = $this->html(new attempt_page($simulation, $attempt, gate::obstacle($simulation, $userid)), 'attempt');
        $this->assertStringNotContainsString('asim-say', $html);
        $this->assertStringContainsString('value="submit"', $html);

        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $quizattempt]);
        $this->assertSame('', gate::obstacle($simulation, $userid));
    }

    /**
     * Without the engine learners read whom to ask, and administrators where to connect one.
     */
    public function test_no_engine(): void {
        global $DB;
        $simulation = $this->simulation();
        $attempt = $this->attempt($simulation);
        $this->assertSame('', gate::solution_url($simulation));
        $DB->delete_records('local_privateai_conns');
        \local_privateai\local\engine::reset();
        $userid = (int)get_admin()->id;
        $html = $this->html(
            new view_page($simulation, $userid, gate::obstacle($simulation, $userid), gate::solution_url($simulation)),
            'view'
        );
        $this->assertStringContainsString('/local/privateai/connections.php', $html);
        $this->assertSame(
            ['error' => 'error:resting'],
            $this->ws($this->student, 'send_turn', ['attemptid' => $attempt->id, 'text' => 'Hello'])
        );
        $this->assertSame('', gate::solution_url($simulation));
        $this->assertStringContainsString('ask your administrator', gate::obstacle($simulation, (int)$this->student->id));
    }

    /**
     * Texts are cut to their length and lose what nobody can read.
     */
    public function test_text(): void {
        $this->assertSame("a\n\nb", text::clean("a  \r\n\r\n\r\n\r\nb\x07 ", 100));
        $this->assertSame('', text::clean(['a'], 100));
        $this->assertSame('ab', text::clean('abc', 2));
    }
}
