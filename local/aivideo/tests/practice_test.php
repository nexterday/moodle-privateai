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

use local_aivideo\local\dialogues;
use local_aivideo\local\practices;
use local_aivideo\output\dialogue_page;
use local_aivideo\output\practices_page;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\practices::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\dialogues::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\local\partner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\send_turn::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\speak_turn::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\external\finish_dialogue::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\practices_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\output\dialogue_page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\event\practice_base::class)]
/**
 * Speaking practice.
 *
 * @covers     \local_aivideo\local\practices
 * @covers     \local_aivideo\local\dialogues
 * @covers     \local_aivideo\local\partner
 * @covers     \local_aivideo\external\send_turn
 * @covers     \local_aivideo\external\speak_turn
 * @covers     \local_aivideo\external\finish_dialogue
 * @covers     \local_aivideo\output\practices_page
 * @covers     \local_aivideo\output\dialogue_page
 * @covers     \local_aivideo\event\practice_base
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class practice_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string First bytes of a WebM file. */
    private const WEBM = "\x1A\x45\xDF\xA3 sound";

    /** @var \local_privateai\local\mock_backend Stand-in for servers. */
    private \local_privateai\local\mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var \stdClass Exercise. */
    private \stdClass $practice;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $hub = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $this->mock = $hub->setup_mock();
        $this->connect_engine($this->mock);
        $hub->create_media_connection();
        $hub->create_speech_connection();
        [$this->course, , $this->teacher, $this->student] = $this->course();
        $this->setUser($this->teacher);
        $this->practice = $this->generator()->create_practice(['courseid' => $this->course->id, 'userid' => $this->teacher->id]);
    }

    /**
     * Call a web service as a user.
     *
     * @param \stdClass $user User.
     * @param string $name Function without the name of the plugin.
     * @param array $args Arguments.
     * @return array Data, or error with the code of the exception.
     */
    private function ws(\stdClass $user, string $name, array $args): array {
        $this->setUser($user);
        $_POST['sesskey'] = sesskey();
        $response = \core_external\external_api::call_external_function('local_aivideo_' . $name, $args);
        return $response['error'] ? ['error' => $response['exception']->errorcode] : $response['data'];
    }

    /**
     * Render the page of a dialogue.
     *
     * @param int $id Dialogue.
     * @return string HTML.
     */
    private function page(int $id): string {
        global $PAGE;
        $PAGE->set_url('/local/aivideo/dialogue.php');
        $output = $PAGE->get_renderer('core');
        $data = (new dialogue_page($this->practice, dialogues::get($id), true))->export_for_template($output);
        $html = $output->render_from_template('local_aivideo/dialogue', $data);
        $this->assertStringNotContainsString('[[', $html);
        return $html;
    }

    /**
     * A conversation from the greeting to the feedback, typed and spoken.
     */
    public function test_conversation(): void {
        global $DB;
        $id = dialogues::start($this->practice, (int)$this->student->id);
        $this->assertSame($id, dialogues::start($this->practice, (int)$this->student->id), 'An open dialogue goes on.');
        $this->answer($this->mock, 'language_partner', ['text' => "Bonjour !\n Que désirez-vous ?"]);
        $data = $this->ws($this->student, 'send_turn', ['dialogueid' => $id]);
        $this->assertSame([4, 'partner', 'Bonjour ! Que désirez-vous ?'], [$data['left'], $data['turns'][0]['speaker'],
            $data['turns'][0]['text']]);
        $this->assertSame(['last' => false, 'language' => 'French', 'level' => 'A2', 'role' => 'A friendly baker',
            'situation' => 'You buy bread.', 'goals' => 'Ordering politely', 'turns' => []], $this->inputs('language_partner')[0]);
        $this->assertSame(['error' => 'error:nothingsaid'], $this->ws($this->student, 'send_turn', ['dialogueid' => $id]));

        $this->ws($this->student, 'send_turn', ['dialogueid' => $id, 'text' => "Je veux <b>un</b>\n pain"]);
        $this->mock->transcript = ['text' => ' Deux baguettes. ', 'language' => 'french', 'duration' => 2];
        $data = $this->ws($this->student, 'send_turn', ['dialogueid' => $id, 'audio' => base64_encode(self::WEBM)]);
        $this->assertSame([2, 'Deux baguettes.'], [$data['left'], $data['turns'][0]['text']]);
        // No recording is kept.
        $this->assertSame(0, $DB->count_records_select('files', "component = 'local_aivideo' AND filesize > 0"));
        $sound = $this->ws($this->student, 'speak_turn', ['dialogueid' => $id, 'turnid' => $data['turns'][1]['id']]);
        $this->assertNotEmpty(base64_decode($sound['audio'], true));
        $own = ['dialogueid' => $id, 'turnid' => $data['turns'][0]['id']];
        $this->assertArrayHasKey('error', $this->ws($this->student, 'speak_turn', $own));

        $this->ws($this->student, 'send_turn', ['dialogueid' => $id, 'text' => 'Merci']);
        $data = $this->ws($this->student, 'send_turn', ['dialogueid' => $id, 'text' => 'Au revoir']);
        $this->assertSame(0, $data['left']);
        $inputs = $this->inputs('language_partner');
        $last = end($inputs);
        $this->assertTrue($last['last']);
        $this->assertSame(['speaker' => 'learner', 'text' => 'Au revoir'], end($last['turns']));
        $this->assertStringNotContainsString(fullname($this->student), json_encode($inputs));
        $more = ['dialogueid' => $id, 'text' => 'Encore'];
        $this->assertSame(['error' => 'error:dialoguefull'], $this->ws($this->student, 'send_turn', $more));
        $this->assertStringContainsString('&lt;b&gt;un', $this->page($id));

        $this->answer($this->mock, 'language_feedback', ['praise' => 'You were <i>polite</i>.', 'corrections' => [
            ['said' => 'deux Baguettes', 'better' => 'Deux baguettes, s\'il vous plaît', 'why' => ['x']],
            'x',
        ], 'next' => 'Numbers']);
        $this->assertTrue($this->ws($this->student, 'finish_dialogue', ['dialogueid' => $id])['finished']);
        $dialogue = dialogues::get($id);
        $this->assertSame([dialogues::FINISHED, 1], [$dialogue->status, count($dialogue->feedback['corrections'])]);
        $this->assertSame('', $dialogue->feedback['corrections'][0]['why']);
        $this->assertSame('English', $this->inputs('language_feedback')[0]['explain']);
        $html = $this->page($id);
        $this->assertStringContainsString('&lt;i&gt;polite', $html);
        $this->assertStringNotContainsString('data-action="finish"', $html);
        $this->assertSame(['error' => 'error:dialogueover'], $this->ws($this->student, 'finish_dialogue', ['dialogueid' => $id]));
        $this->assertNotSame($id, dialogues::start($this->practice, (int)$this->student->id));
    }

    /**
     * Nobody else gets into a dialogue, and a hidden exercise or resting AI stops it.
     */
    public function test_access(): void {
        $dialogue = $this->generator()->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id]);
        $args = ['dialogueid' => $dialogue->id, 'text' => 'Bonjour'];
        $classmate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        foreach ([$classmate, $this->teacher, $manager] as $user) {
            $this->assertSame(['error' => 'error:nodialogue'], $this->ws($user, 'send_turn', $args));
        }
        practices::save((int)$this->course->id, (object)(['visible' => 0] + (array)$this->practice), 0, $this->practice->id);
        $this->assertSame(['error' => 'error:practicehidden'], $this->ws($this->student, 'send_turn', $args));
        practices::save((int)$this->course->id, $this->practice, 0, $this->practice->id);
        set_config('enabled', 0, 'local_privateai');
        $this->assertSame(['error' => 'error:resting'], $this->ws($this->student, 'send_turn', $args));
        set_config('enabled', 1, 'local_privateai');
        $this->disconnect_engine();
        $this->assertSame(get_string('engine:missing', 'local_privateai'), practices::obstacle(
            \context_course::instance($this->course->id)
        ));
        $this->assertSame(['error' => 'error:resting'], $this->ws($this->student, 'send_turn', $args));
        $this->assertCount(2, dialogues::turns($dialogue->id));
    }

    /**
     * Nobody practises while a quiz attempt is open.
     */
    public function test_open_quiz_attempt(): void {
        global $DB;
        $dialogue = $this->generator()->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id]);
        $quizattempt = $this->getDataGenerator()->get_plugin_generator('local_privateai')
            ->create_open_quiz_attempt((int)$this->course->id, (int)$this->student->id);
        $args = ['dialogueid' => $dialogue->id, 'text' => 'Translate question 3'];
        $this->assertSame(['error' => 'error:resting'], $this->ws($this->student, 'send_turn', $args));
        $this->assertCount(2, dialogues::turns($dialogue->id));
        $context = \context_course::instance($this->course->id);
        $this->setUser($this->student);
        $this->assertSame(get_string('notice:quiz', 'local_aivideo'), practices::obstacle($context));
        $this->setUser($this->teacher);
        $this->assertSame('', practices::obstacle($context));

        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $quizattempt]);
        $this->setUser($this->student);
        $this->assertSame('', practices::obstacle($context));
    }

    /**
     * Recordings that cannot be used are refused, and a failure leaves nothing behind.
     */
    public function test_recordings(): void {
        global $DB;
        $dialogue = $this->generator()->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id]);
        foreach (['%%%', base64_encode('MZ program'), str_repeat('A', dialogues::MAX_BYTES * 2)] as $audio) {
            $this->assertSame(
                ['error' => 'error:recording'],
                $this->ws($this->student, 'send_turn', ['dialogueid' => $dialogue->id, 'audio' => $audio])
            );
        }
        $args = ['dialogueid' => $dialogue->id, 'audio' => base64_encode('OggS sound')];
        $this->mock->transcript = ['text' => ' ... ', 'language' => 'french', 'duration' => 2];
        $this->assertSame(['error' => 'error:notheard'], $this->ws($this->student, 'send_turn', $args));
        $this->mock->errors['/api/chat'] = 'Out of memory';
        $this->mock->transcript = null;
        $this->assertArrayHasKey('error', $this->ws($this->student, 'send_turn', $args));
        unset($this->mock->errors['/api/chat']);
        $this->refuse($this->mock, 'language_partner');
        $this->assertSame(['error' => 'error:noreply'], $this->ws($this->student, 'send_turn', $args));
        $this->assertCount(2, dialogues::turns($dialogue->id));
        $this->assertSame(0, $DB->count_records_select('files', "component = 'local_aivideo' AND filesize > 0"));

        // Nothing is written down when nothing more can be said, or when somebody asks without end.
        $count = fn(): int => $DB->count_records('local_privateai_traces', ['purpose' => 'transcribe']);
        $before = $count();
        $this->assertGreaterThan(0, $before);
        $DB->set_field('local_aivideo_practices', 'maxturns', 0);
        $this->assertSame(['error' => 'error:dialoguefull'], $this->ws($this->student, 'send_turn', $args));
        $DB->set_field('local_aivideo_practices', 'maxturns', 10);
        $trace = $DB->get_records('local_privateai_traces', ['component' => 'local_aivideo'], 'id DESC', '*', 0, 1);
        $trace = reset($trace);
        unset($trace->id);
        $DB->insert_records('local_privateai_traces', array_map(
            static fn(int $i): \stdClass => (object)(['traceid' => md5((string)$i), 'timecreated' => time(),
                'userid' => $dialogue->userid, 'status' => 'ok', 'purpose' => 'speak'] + (array)$trace),
            range(1, 300)
        ));
        $this->assertSame(['error' => 'error:ratelimit'], $this->ws($this->student, 'send_turn', $args));
        $this->assertSame($before, $count());
    }

    /**
     * Learners see visible exercises and their own dialogues, teachers everything but the dialogues.
     */
    public function test_list(): void {
        global $PAGE;
        $context = \context_course::instance($this->course->id);
        $this->generator()->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id]);
        $this->generator()->create_practice(['courseid' => $this->course->id, 'title' => 'Draft <i>', 'visible' => 0]);
        $PAGE->set_url('/local/aivideo/practice.php');
        $output = $PAGE->get_renderer('core');
        $render = function (\stdClass $user) use ($context, $output): string {
            $this->setUser($user);
            $data = (new practices_page($context, (int)$user->id, true))->export_for_template($output);
            return $output->render_from_template('local_aivideo/practices', $data);
        };
        $html = $render($this->student);
        $this->assertStringContainsString('Go on talking', $html);
        $this->assertStringContainsString('dialogue.php?id=', $html);
        $this->assertStringNotContainsString('Draft', $html);
        $this->assertStringNotContainsString('practice_edit.php', $html);
        $html = $render($this->teacher);
        $this->assertStringContainsString('Learners who practised: 1', $html);
        $this->assertStringContainsString('Draft', $html);
        $this->assertStringNotContainsString('dialogue.php?id=', $html);
        $this->assertStringNotContainsString('[[', $html);
    }

    /**
     * With separate groups, a teacher limited to their groups gets the number of learners in these only.
     */
    public function test_learners_of_own_groups(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $context = \context_course::instance($this->course->id);
        $id = (int)$this->practice->id;
        $teacherid = (int)$this->teacher->id;
        $other = $generator->create_and_enrol($this->course, 'student');
        foreach ([$this->student, $this->student, $other] as $user) {
            $this->generator()->create_dialogue(['practiceid' => $id, 'userid' => $user->id]);
        }
        $own = $generator->create_group(['courseid' => $this->course->id]);
        $theirs = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($own, $this->student);
        groups_add_member($theirs, $other);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertSame([$id => 2], practices::learners($context, $teacherid), 'No separate groups.');

        update_course((object)['id' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $this->assertSame([], practices::learners($context, $teacherid), 'A teacher without a group.');
        groups_add_member($own, $this->teacher);
        $this->assertSame([$id => 1], practices::learners($context, $teacherid));
        $this->assertSame([$id => 2], practices::learners($context, (int)get_admin()->id));
    }

    /**
     * The menu offers practice to learners once there is an exercise.
     */
    public function test_offer(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertTrue(practices::is_offered($context, (int)$this->student->id));
        $this->assertSame('', practices::obstacle($context));
        $events = $this->redirectEvents();
        practices::delete($this->practice);
        $this->assertInstanceOf(event\practice_deleted::class, $events->get_events()[0]);
        $this->assertFalse(practices::is_offered($context, (int)$this->student->id));
        $this->assertTrue(practices::is_offered($context, (int)$this->teacher->id));
    }

    /**
     * Incomplete exercises are refused.
     */
    public function test_incomplete(): void {
        $this->expectExceptionMessage(get_string('error:practiceincomplete', 'local_aivideo'));
        practices::save((int)$this->course->id, (object)['title' => ' ', 'role' => 'Baker', 'language' => 'fr', 'level' => 'A1',
            'maxturns' => 4], 0);
    }

    /**
     * Old dialogues and forgotten recordings go; so do those of deleted people.
     */
    public function test_removal(): void {
        global $DB;
        $plugin = $this->generator();
        $old = $plugin->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id,
            'timemodified' => time() - 200 * DAYSECS]);
        $new = $plugin->create_dialogue(['practiceid' => $this->practice->id, 'userid' => $this->student->id]);
        get_file_storage()->create_file_from_string(['contextid' => \context_course::instance($this->course->id)->id,
            'component' => 'local_aivideo', 'filearea' => dialogues::AREA, 'itemid' => $new->id, 'filepath' => '/',
            'filename' => 'left.webm', 'timecreated' => time() - DAYSECS], 'sound');
        $this->assertSame(1, dialogues::clean_up());
        $this->assertNull(dialogues::get($old->id));
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_aivideo', 'filename' => 'left.webm']));
        delete_user($this->student);
        $this->assertNull(dialogues::get($new->id));
        $this->assertSame(0, $DB->count_records(dialogues::TURNS));
        delete_user($this->teacher);
        $this->assertSame(0, practices::get($this->practice->id)->userid);
    }

    /**
     * Every event has a name, a description and an address, and says nothing about the words.
     */
    public function test_events(): void {
        $names = ['practice_created', 'practice_updated', 'practice_deleted', 'dialogue_started', 'dialogue_finished',
            'dialogue_deleted'];
        foreach ($names as $name) {
            $class = '\\local_aivideo\\event\\' . $name;
            $sink = $this->redirectEvents();
            $class::create_for(5, $this->practice, (int)$this->student->id)->trigger();
            $event = $sink->get_events()[0];
            $sink->close();
            $this->assertStringNotContainsString('[[', $class::get_name());
            $this->assertStringContainsString("with id '5'", $event->get_description());
            $this->assertStringContainsString('practice.php?courseid=', $event->get_url()->out(false));
            $this->assertSame(['practiceid' => $this->practice->id], $event->other);
        }
    }
}
