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

namespace block_privateai;

use block_privateai\external\brief;
use block_privateai\external\draft_ticket;
use block_privateai\external\find_themes;
use block_privateai\external\summarise;
use block_privateai\local\attempts;
use block_privateai\local\discussions;
use block_privateai\local\gate;
use block_privateai\local\lesson;
use block_privateai\local\opinions;
use block_privateai\local\tickets;
use block_privateai\local\warmup;
use core_external\external_api;
use local_privateai\local\context_settings;
use local_privateai\local\mock_backend;
use local_privateai\local\mock_engine;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\attempts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\discussions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\gate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\lesson::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\tickets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\warmup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\external\brief::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\external\draft_ticket::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\external\find_themes::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\external\summarise::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\local\opinions::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\block_privateai\observer::class)]
/**
 * Tests of the classroom block: who sees what, and what is sent to the engine.
 *
 * @package    block_privateai
 * @category   test
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_privateai\local\attempts
 * @covers     \block_privateai\local\discussions
 * @covers     \block_privateai\local\opinions
 * @covers     \block_privateai\external\find_themes
 * @covers     \block_privateai\local\gate
 * @covers     \block_privateai\local\helper
 * @covers     \block_privateai\local\lesson
 * @covers     \block_privateai\local\tickets
 * @covers     \block_privateai\local\warmup
 * @covers     \block_privateai\external\brief
 * @covers     \block_privateai\external\draft_ticket
 * @covers     \block_privateai\external\summarise
 * @covers     \block_privateai\observer
 */
final class block_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass[] Learners. */
    private array $learners = [];

    /** @var array[] Questions of a ticket. */
    private const QUESTIONS = [
        ['text' => 'What is the median?', 'options' => ['The mean', 'The middle value'], 'right' => 1],
        ['text' => 'Which one is even?', 'options' => ['4', '5', '7'], 'right' => 0],
    ];

    /**
     * A course with learners in two groups.
     *
     * @param int $count Learners. The first one is alone in the second group.
     * @param int $groupmode Group mode.
     * @return int[] The two groups.
     */
    private function make_course(int $count, int $groupmode = NOGROUPS): array {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['groupmode' => $groupmode, 'groupmodeforce' => $groupmode ? 1 : 0]);
        $this->teacher = $gen->create_and_enrol($this->course, 'teacher');
        $groups = [(int)$gen->create_group(['courseid' => $this->course->id])->id,
            (int)$gen->create_group(['courseid' => $this->course->id])->id];
        $gen->create_group_member(['groupid' => $groups[0], 'userid' => $this->teacher->id]);
        for ($i = 0; $i < $count; $i++) {
            $name = ['firstname' => 'Anna', 'lastname' => "Learner$i"];
            $this->learners[$i] = $gen->create_and_enrol($this->course, 'student', $name);
            $gen->create_group_member(['groupid' => $groups[$i ? 0 : 1], 'userid' => $this->learners[$i]->id]);
        }
        return $groups;
    }

    /**
     * A quiz with the question which animal it is. "frog" is right.
     *
     * @param array $settings Settings of the quiz.
     * @return \stdClass
     */
    private function make_quiz(array $settings = []): \stdClass {
        $gen = $this->getDataGenerator();
        $quiz = $gen->create_module('quiz', $settings + ['course' => $this->course->id, 'sumgrades' => 1, 'grade' => 10]);
        $questions = $gen->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question('shortanswer', null, ['category' => $category->id]);
        $this->setAdminUser();
        quiz_add_quiz_question($question->id, $quiz);
        return $quiz;
    }

    /**
     * An attempt at the quiz.
     *
     * @param \stdClass $quiz Quiz.
     * @param \stdClass $user Learner.
     * @param string $answer Answer.
     * @param bool $finish Whether to finish it.
     */
    private function attempt(\stdClass $quiz, \stdClass $user, string $answer, bool $finish = true): void {
        $this->setUser($user);
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $attempt = $gen->create_attempt($quiz->id, $user->id);
        $gen->submit_responses($attempt->id, [1 => $answer], false, $finish);
    }

    /**
     * Switch Private AI on with a stand-in engine.
     *
     * @param array $results Results by task.
     * @return mock_backend
     */
    private function mock(array $results): mock_backend {
        $gen = $this->getDataGenerator()->get_plugin_generator('local_privateai');
        $mock = $gen->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->steps = 0;
        $mock->engine->tasks = array_keys($results);
        $mock->engine->results = $results;
        $gen->create_engine_connection();
        return $mock;
    }

    /**
     * Course module of an activity.
     *
     * @param \stdClass $activity Activity.
     * @return \cm_info
     */
    private function cm(\stdClass $activity): \cm_info {
        return get_fast_modinfo($this->course, (int)$this->teacher->id)->get_cm($activity->cmid);
    }

    /**
     * Wrong answers are counted once for each learner, and a rare one is not shown.
     */
    public function test_lesson(): void {
        $this->make_course(6);
        $quiz = $this->make_quiz();
        foreach (['newt', 'newt', '', 'frog'] as $i => $answer) {
            $this->attempt($quiz, $this->learners[$i], $answer);
        }
        $this->setUser($this->teacher);
        $found = lesson::read($this->cm($quiz), (int)$this->teacher->id);
        $this->assertSame(['learners' => 4, 'questions' => []], $found);

        $this->attempt($quiz, $this->learners[4], 'cat');
        // Only the last finished attempt counts.
        $this->attempt($quiz, $this->learners[4], 'frog');
        $this->attempt($quiz, $this->learners[4], 'cat', false);
        $this->setUser($this->teacher);
        ['learners' => $count, 'questions' => $questions] = lesson::read($this->cm($quiz), (int)$this->teacher->id);
        $this->assertSame([5, 1], [$count, count($questions)]);
        $this->assertSame([3, 5, 'frog', 'newt', 2], [$questions[0]['count'], $questions[0]['of'], $questions[0]['right'],
            $questions[0]['wrong'], $questions[0]['wrongcount']]);
        $quizzes = lesson::quizzes($this->course, (int)$this->teacher->id);
        $this->assertSame((int)$quiz->cmid, lesson::latest($quizzes));
        $this->assertSame([], lesson::quizzes($this->course, (int)$this->learners[0]->id));
    }

    /**
     * The options of a multiple choice question are not part of the question.
     *
     * @dataProvider options_provider
     * @param string $summary What Moodle keeps.
     * @param string $right Right answer.
     * @param string[] $expected Question and options.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('options_provider')]
    public function test_split(string $summary, string $right, array $expected): void {
        $row = (object)['questionsummary' => $summary, 'rightanswer' => $right, 'qtype' => 'multichoice'];
        $this->assertSame($expected, attempts::split($row));
    }

    /**
     * Summaries of questions.
     *
     * @return array[]
     */
    public static function options_provider(): array {
        return [
            'simple' => ['What is it? : One; Two', 'Two', ['What is it?', 'One; Two']],
            'colons' => ['Choose: what is it? : Ratio 1: 2; Two', 'Two', ['Choose: what is it?', 'Ratio 1: 2; Two']],
            'several right ones' => ['Choose: One; Two; Three', 'One; Three', ['Choose', 'One; Two; Three']],
            'not found' => ['What is it: a; b', 'c', ['What is it: a; b', '']],
        ];
    }

    /**
     * What only one learner wrote is not shown.
     */
    public function test_difficult(): void {
        $question = ['text' => 'A', 'of' => 10, 'count' => 3, 'right' => 'x', 'answers' => ['23' => 1, 'b' => 1]];
        $found = lesson::difficult([
            ['text' => 'Easy', 'count' => 2] + $question,
            $question,
            ['text' => '', 'count' => 9] + $question,
            ['text' => 'B', 'count' => 9, 'answers' => ['23' => 6]] + $question,
            ['text' => 'C', 'count' => 9, 'right' => '', 'answers' => ['23' => 6]] + $question,
        ]);
        $this->assertSame(['B', 'C', 'A'], array_column($found, 'text'));
        $this->assertSame(['23', '', ''], array_column($found, 'wrong'));
    }

    /**
     * With separate groups a teacher sees the own group, and without a group nobody.
     */
    public function test_separate_groups(): void {
        [$own] = $this->make_course(6, SEPARATEGROUPS);
        $quiz = $this->make_quiz();
        foreach ($this->learners as $learner) {
            $this->attempt($quiz, $learner, 'newt');
        }
        $this->setUser($this->teacher);
        $this->assertSame(5, lesson::read($this->cm($quiz), (int)$this->teacher->id)['learners']);
        $this->assertSame([$own], array_keys(tickets::choices($this->course, (int)$this->teacher->id)));

        groups_remove_member($own, $this->teacher->id);
        $this->assertSame([], gate::groups($this->course, (int)$this->teacher->id));
        $this->assertSame(0, lesson::read($this->cm($quiz), (int)$this->teacher->id)['learners']);
        $this->assertSame([], tickets::choices($this->course, (int)$this->teacher->id));
    }

    /**
     * A group that is not for participation makes nobody a teacher of its members, and gets no tickets.
     */
    public function test_groups_that_are_not_for_participation(): void {
        [$own] = $this->make_course(3, SEPARATEGROUPS);
        $gen = $this->getDataGenerator();
        $staff = $gen->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        foreach ([$this->teacher, ...$this->learners] as $user) {
            $gen->create_group_member(['groupid' => $staff->id, 'userid' => $user->id]);
        }
        $quiz = $this->make_quiz();
        foreach ($this->learners as $learner) {
            $this->attempt($quiz, $learner, 'newt');
        }
        $this->setUser($this->teacher);
        $this->assertSame([$own], gate::groups($this->course, (int)$this->teacher->id));
        $this->assertSame(2, lesson::read($this->cm($quiz), (int)$this->teacher->id)['learners']);
        $this->assertSame([$own], array_keys(tickets::choices($this->course, (int)$this->teacher->id)));
        $this->setAdminUser();
        $this->assertArrayNotHasKey((int)$staff->id, tickets::choices($this->course, (int)get_admin()->id));
    }

    /**
     * A question comes back later each time the learner knows it.
     */
    public function test_warmup(): void {
        global $DB;
        $this->make_course(2);
        $quiz = $this->make_quiz();
        $userid = (int)$this->learners[0]->id;
        $this->attempt($quiz, $this->learners[0], 'newt');
        $this->attempt($quiz, $this->learners[1], 'frog');
        $this->assertSame([], warmup::read($this->course, (int)$this->learners[1]->id)['items']);

        $this->setUser($this->learners[0]);
        $this->assertSame(1, warmup::count_waiting($this->course, $userid));
        $item = warmup::read($this->course, $userid)['items'][0];
        $this->assertSame(['frog', 'newt', 0], [$item['right'], $item['answer'], $item['step']]);
        // Another question cannot be rated.
        warmup::rate($this->course, $userid, $item['quizid'], $item['questionid'] + 1, true);
        $this->assertSame(0, $DB->count_records(warmup::TABLE));
        warmup::rate($this->course, $userid, $item['quizid'], $item['questionid'], true);
        $this->assertSame(0, warmup::count_waiting($this->course, $userid));
        $card = $DB->get_record(warmup::TABLE, ['userid' => $userid]);
        $this->assertSame([1, usergetmidnight(time() + DAYSECS)], [(int)$card->step, (int)$card->timedue]);

        // Five days in a row, then it is learnt.
        foreach ([2, 3, 4, 5] as $step) {
            $DB->set_field(warmup::TABLE, 'timedue', 1, ['id' => $card->id]);
            warmup::rate($this->course, $userid, $item['quizid'], $item['questionid'], true);
            $this->assertSame($step, (int)$DB->get_field(warmup::TABLE, 'step', ['id' => $card->id]));
        }
        $this->assertGreaterThan(time(), (int)$DB->get_field(warmup::TABLE, 'timedue', ['id' => $card->id]));
        $DB->set_field(warmup::TABLE, 'timedue', 1, ['id' => $card->id]);
        warmup::rate($this->course, $userid, $item['quizid'], $item['questionid'], true);
        $this->assertSame(0, (int)$DB->get_field(warmup::TABLE, 'timedue', ['id' => $card->id]));
        $this->assertSame([], warmup::read($this->course, $userid)['items']);
    }

    /**
     * Nothing is shown that the quiz does not show right now.
     */
    public function test_warmup_hides(): void {
        global $DB;
        $this->make_course(1);
        $userid = (int)$this->learners[0]->id;
        $quiz = $this->make_quiz();
        $this->attempt($quiz, $this->learners[0], 'newt');
        $count = fn(): int => count(warmup::read($this->course, $userid)['items']);
        $this->assertSame(1, $count());

        // Right answers only after the quiz has closed.
        $options = ['reviewrightanswer' => \mod_quiz\question\display_options::AFTER_CLOSE, 'timeclose' => time() + HOURSECS];
        $DB->update_record('quiz', (object)(['id' => $quiz->id] + $options));
        $this->assertSame(0, $count());
        $DB->update_record('quiz', (object)['id' => $quiz->id, 'timeclose' => time() - HOURSECS]);
        $this->assertSame(1, $count());
        // This learner has more time.
        $DB->insert_record('quiz_overrides', (object)['quiz' => $quiz->id, 'userid' => $userid, 'timeclose' => time() + HOURSECS]);
        $this->assertSame(0, $count());
        $DB->delete_records('quiz_overrides');
        $this->assertSame(1, $count());
        $DB->set_field('quiz', 'browsersecurity', 'securewindow', ['id' => $quiz->id]);
        $this->assertSame(0, $count());
        $DB->set_field('quiz', 'browsersecurity', '-', ['id' => $quiz->id]);

        // In the middle of another quiz, and after the quiz was hidden.
        $other = $this->make_quiz();
        $this->attempt($other, $this->learners[0], 'newt', false);
        $found = warmup::read($this->course, $userid);
        $this->assertSame([true, []], [$found['isbusy'], $found['items']]);
        $DB->delete_records('quiz_attempts', ['quiz' => $other->id]);
        set_coursemodule_visible($quiz->cmid, 0);
        $this->assertSame(0, $count());
    }

    /**
     * An exit ticket from opening to deleting.
     */
    public function test_ticket(): void {
        global $DB;
        [$own, $other] = $this->make_course(5, SEPARATEGROUPS);
        $teacherid = (int)$this->teacher->id;
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $id = tickets::open($this->course, $teacherid, 'Median', self::QUESTIONS, HOURSECS, $own);
        $ticket = tickets::get($id, (int)$this->course->id);
        $this->assertCount(0, tickets::waiting((int)$this->course->id, (int)$this->learners[0]->id));
        $this->assertFalse(tickets::answer($ticket, (int)$this->learners[0]->id, [1, 0]));
        foreach ([1 => [1, 0], 2 => [0, 0], 3 => [0]] as $i => $choices) {
            $this->assertSame([], tickets::results($ticket, $this->course, $teacherid)['counts']);
            $userid = (int)$this->learners[$i]->id;
            $this->assertCount(1, tickets::waiting((int)$this->course->id, $userid));
            $this->assertTrue(tickets::answer($ticket, $userid, $choices));
            $this->assertFalse(tickets::answer($ticket, $userid, $choices));
            $this->assertCount(0, tickets::waiting((int)$this->course->id, $userid));
        }
        $this->assertSame(['answers' => 3, 'counts' => [[2, 1], [2, 0, 0]]], tickets::results($ticket, $this->course, $teacherid));
        tickets::answer($ticket, (int)$this->learners[4]->id, [9, -3]);
        $this->assertSame([-1, -1], tickets::answer_of($id, (int)$this->learners[4]->id));

        // The other group is not hers.
        $this->setAdminUser();
        $hidden = tickets::open($this->course, (int)get_admin()->id, 'Other', self::QUESTIONS, HOURSECS, $other);
        $this->assertSame([$id], array_keys(tickets::of_teacher($this->course, $teacherid)));
        $this->assertFalse(tickets::may_teach(tickets::get($hidden, (int)$this->course->id), $this->course, $teacherid));
        // Of a ticket for everybody she sees the answers of her own group.
        $all = tickets::get(tickets::open($this->course, 2, 'All', self::QUESTIONS, HOURSECS, 0), (int)$this->course->id);
        tickets::answer($all, (int)$this->learners[0]->id, [1, 0]);
        $this->assertSame(0, tickets::results($all, $this->course, $teacherid)['answers']);
        $this->assertSame(1, tickets::results($all, $this->course, (int)get_admin()->id)['answers']);
        // Only the teacher who opened it and those who see all groups may end it.
        $this->assertTrue(tickets::may_teach($all, $this->course, $teacherid));
        $this->assertFalse(tickets::may_change($all, $this->course, $teacherid));
        $this->assertTrue(tickets::may_change($all, $this->course, (int)get_admin()->id));
        $this->assertTrue(tickets::may_change($ticket, $this->course, $teacherid));

        tickets::close($ticket);
        $this->assertFalse(tickets::get($id, (int)$this->course->id)->isopen);
        tickets::delete($ticket);
        $this->assertFalse($DB->record_exists(tickets::ANSWERS, ['ticketid' => $id]));
        $names = array_unique(array_map(static fn(\core\event\base $event): string => $event->eventname, array_filter(
            $sink->get_events(),
            static fn(\core\event\base $event): bool => $event->component === gate::COMPONENT
        )));
        $this->assertCount(4, $names);
        $this->expectException(\moodle_exception::class);
        $this->setUser($this->teacher);
        tickets::open($this->course, $teacherid, 'Not mine', self::QUESTIONS, HOURSECS, 0);
    }

    /**
     * Ideas get the numbers of the class and no names.
     */
    public function test_brief(): void {
        $this->make_course(5);
        $mock = $this->mock(['brief_class' => ['entries' => [
            ['question' => 1, 'reason' => 'Perhaps <b>so</b>.', 'idea' => 'Draw a frog.', 'unsupported' => ['93']],
            ['question' => 7, 'reason' => 'x', 'idea' => 'Nothing to belong to'],
            'broken',
        ]]]);
        $quiz = $this->make_quiz();
        foreach ($this->learners as $learner) {
            $this->attempt($quiz, $learner, 'newt');
        }
        $this->setUser($this->teacher);
        $result = brief::execute((int)$this->course->id, (int)$quiz->cmid);
        $result = external_api::clean_returnvalue(brief::execute_returns(), $result);
        $this->assertCount(1, $result['ideas']);
        $this->assertSame(['Perhaps <b>so</b>.', 'Draw a frog.', '93'], array_slice(array_values($result['ideas'][0]), 1));
        $input = end($mock->engine->requests)['input'];
        $this->assertSame([5, 5, 'frog', 'newt'], [$input['questions'][0]['count'], $input['questions'][0]['of'],
            $input['questions'][0]['right'], $input['questions'][0]['wrong']]);
        $this->assertStringNotContainsString('Anna', json_encode($input));
        // The same question is not asked twice.
        $calls = count($mock->engine->requests);
        brief::execute((int)$this->course->id, (int)$quiz->cmid);
        $this->assertCount($calls, $mock->engine->requests);

        $ticket = tickets::open($this->course, (int)$this->teacher->id, 'Median', self::QUESTIONS, HOURSECS, 0);
        foreach ($this->learners as $learner) {
            tickets::answer(tickets::get($ticket, (int)$this->course->id), (int)$learner->id, [0, 0]);
        }
        $result = brief::execute((int)$this->course->id, 0, $ticket);
        $this->assertSame('What is the median?', $result['ideas'][0]['question']);

        $this->setUser($this->learners[0]);
        $this->expectException(\required_capability_exception::class);
        brief::execute((int)$this->course->id, (int)$quiz->cmid);
    }

    /**
     * Discussions are sent without names and private replies.
     */
    public function test_summarise(): void {
        $this->make_course(3);
        $mock = $this->mock(['summarize_discussion' => [
            'points' => [['text' => 'The median suits.', 'posts' => [2, 99]], ['text' => 'Nobody said this', 'posts' => []]],
            'disagreements' => [], 'open' => [['text' => 'Why?', 'posts' => [1]]], 'unsupported' => ['7'],
        ]]);
        $gen = $this->getDataGenerator();
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'name' => 'Questions']);
        $forums = $gen->get_plugin_generator('mod_forum');
        $discussion = $forums->create_discussion(['course' => $this->course->id, 'forum' => $forum->id,
            'userid' => $this->learners[0]->id, 'name' => 'Median', 'message' => '<p>Why the median?</p>']);
        $post = fn(string $message, array $more = []): \stdClass => $forums->create_post($more + ['discussion' => $discussion->id,
            'userid' => $this->learners[1]->id, 'parent' => $discussion->firstpost, 'message' => $message]);
        foreach (['Because of Anna, says Learner0.', 'Annabel agrees.', 'Three'] as $message) {
            $post($message);
        }
        $post('Only for you', ['privatereplyto' => $this->learners[0]->id, 'userid' => $this->teacher->id]);
        $this->setUser($this->teacher);
        $this->assertSame([], discussions::find($this->course, (int)$this->teacher->id));
        $post('Five');
        $found = discussions::find($this->course, (int)$this->teacher->id);
        $this->assertSame([5, 'Median'], [$found[0]['posts'], $found[0]['name']]);

        $result = external_api::clean_returnvalue(
            summarise::execute_returns(),
            summarise::execute((int)$this->course->id, (int)$discussion->id)
        );
        $this->assertCount(1, $result['points']);
        $this->assertSame([2], array_column($result['points'][0]['links'], 'number'));
        $this->assertSame([5, 5, '7'], [$result['read'], $result['total'], $result['figures']]);
        $posts = end($mock->engine->requests)['input']['posts'];
        $this->assertSame(['text' => 'Because of …, says ….', 'answers' => 1], $posts[1]);
        $this->assertSame('Annabel agrees.', $posts[2]['text']);
        $this->assertStringNotContainsString('Only for you', json_encode($posts));

        // A discussion of another course.
        $course = $gen->create_course();
        $gen->enrol_user($this->teacher->id, $course->id, 'teacher');
        $this->expectException(\moodle_exception::class);
        summarise::execute((int)$course->id, (int)$discussion->id);
    }

    /**
     * Themes in a feedback activity come with the answers a teacher may see.
     */
    public function test_find_themes(): void {
        global $DB;
        $this->make_course(8, SEPARATEGROUPS);
        $mock = $this->mock(['find_themes' => [
            'good' => [['topic' => 'Pace', 'text' => 'It was fine.', 'answers' => [1, 99, 'x'], 'unsupported' => ['3']],
                ['topic' => 'Nobody', 'text' => 'Invented', 'answers' => [77]]],
            'improve' => 'nothing', 'rest' => [2, 3],
        ]]);
        $gen = $this->getDataGenerator();
        $feedback = $gen->create_module('feedback', ['course' => $this->course->id, 'name' => 'End', 'anonymous' => 1]);
        $item = $gen->get_plugin_generator('mod_feedback')->create_item_textarea($feedback, ['name' => 'What was <b>good</b>?']);
        $gen->get_plugin_generator('mod_feedback')->create_item_numeric($feedback);
        foreach ($this->learners as $i => $learner) {
            $completed = $DB->insert_record('feedback_completed', (object)['feedback' => $feedback->id, 'userid' => $learner->id,
                'timemodified' => time(), 'random_response' => $i, 'anonymous_response' => 1, 'courseid' => 0]);
            $DB->insert_record('feedback_value', (object)['course_id' => 0, 'item' => $item->id, 'completed' => $completed,
                'value' => ['Other group', 'One &lt;3', "Two\nlines", '-', 'Four', 'Five', 'Six', '7'][$i]]);
        }
        $userid = (int)$this->teacher->id;
        $this->setUser($this->teacher);
        $found = opinions::find($this->course, $userid);
        $this->assertSame([[(int)$item->id, 'What was good?', 'End', 5]], array_map(static fn(array $question): array
            => [$question['id'], $question['question'], $question['feedback'], $question['count']], $found));

        $result = external_api::clean_returnvalue(
            find_themes::execute_returns(),
            find_themes::execute((int)$this->course->id, (int)$item->id)
        );
        $sent = end($mock->engine->requests)['input'];
        $this->assertSame('What was good?', $sent['question']);
        $this->assertEqualsCanonicalizing(['One <3', 'Two lines', 'Four', 'Five', 'Six'], $sent['answers']);
        $this->assertSame([5, 5, []], [$result['read'], $result['total'], $result['improve']]);
        $this->assertCount(1, $result['good']);
        $this->assertSame([1, '3'], [$result['good'][0]['count'], $result['good'][0]['figures']]);
        $this->assertCount(2, $result['rest']);

        // Without the right to see the answers, and with too few of them.
        $context = \context_module::instance($feedback->cmid);
        $role = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/feedback:viewreports', CAP_PROHIBIT, $role, $context->id, true);
        $this->assertSame([], opinions::find($this->course, $userid));
        try {
            find_themes::execute((int)$this->course->id, (int)$item->id);
            $this->fail('The answers were shown');
        } catch (\moodle_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        assign_capability('mod/feedback:viewreports', CAP_ALLOW, $role, $context->id, true);
        $DB->delete_records('feedback_completed', ['userid' => $this->learners[1]->id]);
        $this->assertSame([], opinions::find($this->course, $userid));
        $this->expectExceptionMessage('At least 5 written answers are needed.');
        find_themes::execute((int)$this->course->id, (int)$item->id);
    }

    /**
     * Drafted questions fit the form of a ticket.
     */
    public function test_draft_ticket(): void {
        $this->make_course(0);
        $question = ['kind' => 'multichoice', 'question' => 'What is it?', 'answer' => 'Sand',
            'wrong' => [['text' => 'Air'], ['text' => 'Fire']]];
        $written = [$question, $question, ['question' => 'No answers'], $question];
        $mock = $this->mock(['write_questions' => ['questions' => $written]]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'name' => 'Rivers',
            'content' => 'Rivers carry sand.']);
        $this->setUser($this->teacher);
        $result = external_api::clean_returnvalue(
            draft_ticket::execute_returns(),
            draft_ticket::execute((int)$this->course->id, (int)$page->cmid, 'sand')
        );
        $this->assertSame([0, 1, 0], array_column($result['questions'], 'right'));
        foreach ($result['questions'] as $found) {
            $this->assertSame('Sand', $found['options'][$found['right']]);
        }
        $input = end($mock->engine->requests)['input'];
        $this->assertStringContainsString('Rivers carry sand.', $input['sources'][0]['text']);

        $context = \context_course::instance($this->course->id);
        context_settings::save_overrides($context, ['feature_teachertools' => 0]);
        $obstacle = gate::obstacle($context, (int)$this->teacher->id, 'write_questions');
        $this->assertNotSame('', $obstacle['message']);
    }

    /**
     * What belongs to a course goes with it, and a reset keeps the tickets.
     */
    public function test_observer(): void {
        global $DB;
        $this->make_course(1);
        $quiz = $this->make_quiz();
        $card = ['userid' => $this->learners[0]->id, 'courseid' => $this->course->id, 'quizid' => $quiz->id];
        $DB->insert_record(warmup::TABLE, (object)($card + ['questionid' => 1]));
        $id = tickets::open($this->course, 2, 'Median', self::QUESTIONS, HOURSECS, 0);
        $ticket = tickets::get($id, (int)$this->course->id);
        tickets::answer($ticket, (int)$this->learners[0]->id, [0, 0]);
        \core\event\course_module_deleted::create([
            'context' => \context_module::instance($quiz->cmid),
            'objectid' => $quiz->cmid,
            'courseid' => $this->course->id,
            'other' => ['modulename' => 'quiz', 'instanceid' => $quiz->id, 'name' => ''],
        ])->trigger();
        $this->assertSame(0, $DB->count_records(warmup::TABLE));
        reset_course_userdata((object)['id' => $this->course->id, 'courseid' => $this->course->id]);
        $this->assertSame([1, 0], [$DB->count_records(tickets::TABLE), $DB->count_records(tickets::ANSWERS)]);
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(tickets::TABLE));
    }
}
