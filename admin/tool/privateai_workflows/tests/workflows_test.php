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

namespace tool_privateai_workflows;

use local_privateai\local\mock_engine;
use mod_quiz\question\display_options;
use tool_privateai_workflows\local\items;
use tool_privateai_workflows\local\page;
use tool_privateai_workflows\local\recipe;
use tool_privateai_workflows\local\rules;
use tool_privateai_workflows\task\watch;

#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\hook_callbacks::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\form\recipe_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\form\draft_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\audience::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\items::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\messenger::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\occurrence::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\recipe::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\rules::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\runner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\action\check_copy::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\action\draft_reply::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\action\model_action::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\action\study_sheet::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\trigger\course_copied::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\trigger\low_quiz_grade::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\local\trigger\unanswered_question::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\task\prepare::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\task\watch::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\event\draft_dismissed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\event\draft_released::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\tool_privateai_workflows\event\recipe_switched::class)]
/**
 * Recipes find the right things, prepare drafts within their limits, and let nothing reach a learner without a teacher.
 *
 * @covers     \tool_privateai_workflows\hook_callbacks
 * @covers     \tool_privateai_workflows\observer
 * @covers     \tool_privateai_workflows\form\recipe_form
 * @covers     \tool_privateai_workflows\form\draft_form
 * @covers     \tool_privateai_workflows\local\audience
 * @covers     \tool_privateai_workflows\local\items
 * @covers     \tool_privateai_workflows\local\messenger
 * @covers     \tool_privateai_workflows\local\occurrence
 * @covers     \tool_privateai_workflows\local\page
 * @covers     \tool_privateai_workflows\local\recipe
 * @covers     \tool_privateai_workflows\local\rules
 * @covers     \tool_privateai_workflows\local\runner
 * @covers     \tool_privateai_workflows\local\action\check_copy
 * @covers     \tool_privateai_workflows\local\action\draft_reply
 * @covers     \tool_privateai_workflows\local\action\model_action
 * @covers     \tool_privateai_workflows\local\action\study_sheet
 * @covers     \tool_privateai_workflows\local\trigger\course_copied
 * @covers     \tool_privateai_workflows\local\trigger\low_quiz_grade
 * @covers     \tool_privateai_workflows\local\trigger\unanswered_question
 * @covers     \tool_privateai_workflows\task\prepare
 * @covers     \tool_privateai_workflows\task\watch
 * @covers     \tool_privateai_workflows\event\draft_dismissed
 * @covers     \tool_privateai_workflows\event\draft_released
 * @covers     \tool_privateai_workflows\event\recipe_switched
 * @package    tool_privateai_workflows
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class workflows_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Learner. */
    private \stdClass $learner;

    /** @var array Inputs the engine got, by task. */
    private array $inputs = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $hub = $generator->get_plugin_generator('local_privateai');
        $mock = $hub->setup_mock();
        $mock->engine = new mock_engine();
        $mock->engine->tasks = ['draft_reply', 'write_sheet'];
        $mock->engine->results = [
            'draft_reply' => function (array $input): array {
                $this->inputs['draft_reply'][] = $input;
                return ['answered' => true, 'exercise' => true, 'reply' => "As a PDF.\n\n<b>Not</b> bold.", 'unsupported' => ['14'],
                    'evidence' => [['source' => 1, 'text' => 'Reports are PDF files.'], ['source' => 9, 'text' => 'Nowhere']]];
            },
            'write_sheet' => function (array $input): array {
                $this->inputs['write_sheet'][] = $input;
                $text = 'Corals are animals.';
                return ['points' => [['text' => $text, 'evidence' => ['source' => 1, 'text' => $text]]],
                    'terms' => [['term' => 'Polyp', 'meaning' => 'One coral animal']], 'practice' => ['What do corals eat?'],
                    'unsupported' => []];
            },
        ];
        $hub->create_engine_connection();
        $this->course = $generator->create_course(['fullname' => 'Marine biology']);
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->learner = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'James', 'lastname' => 'Carter']);
        $hub->create_chunk(['courseid' => $this->course->id, 'sourcelabel' => 'Field report',
            'chunktext' => 'Reports are PDF files. Corals are animals.']);
        $this->setUser($this->teacher);
    }

    /**
     * Switch a recipe on as the teacher.
     *
     * @param string $key Recipe.
     * @param array $values Blanks.
     * @param int $ago Seconds since it was switched on.
     * @return \stdClass Rule.
     */
    private function rule(string $key, array $values = [], int $ago = WEEKSECS): \stdClass {
        global $DB;
        $rule = rules::switch_on((int)$this->course->id, recipe::get($key), $values, (int)$this->teacher->id);
        $start = time() - $ago;
        $DB->update_record(rules::TABLE, (object)['id' => $rule->id, 'timeactive' => $start, 'timechecked' => $start]);
        return rules::by_id((int)$rule->id);
    }

    /**
     * Start a topic.
     *
     * @param int $hours Hours ago.
     * @param \stdClass|null $user Who asks, the learner when left out.
     * @param array $forum Settings of a new forum.
     * @param string $name Topic.
     * @return \stdClass Discussion.
     */
    private function topic(
        int $hours,
        ?\stdClass $user = null,
        array $forum = [],
        string $name = 'PDF or Word?'
    ): \stdClass {
        $forum = $this->getDataGenerator()->create_module('forum', $forum + ['course' => $this->course->id]);
        return $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_discussion(['course' => $this->course->id,
            'forum' => $forum->id, 'userid' => ($user ?? $this->learner)->id, 'name' => $name, 'message' => 'Which format?',
            'timemodified' => time() - $hours * HOURSECS]);
    }

    /**
     * Run the scheduled task and what it queued.
     */
    private function cron(): void {
        // Cron is not the teacher.
        $this->setAdminUser();
        ob_start();
        (new watch())->execute();
        $this->runAdhocTasks();
        ob_end_clean();
        $this->setUser($this->teacher);
    }

    /**
     * Statuses of the items by label.
     *
     * @return string[]
     */
    private function statuses(): array {
        global $DB;
        return $DB->get_records_menu(items::TABLE, [], 'label', 'label, status');
    }

    /**
     * The only item.
     *
     * @return \stdClass[] Item and rule.
     */
    private function only(): array {
        global $DB;
        return items::get((int)$DB->get_field(items::TABLE, 'id', []));
    }

    /**
     * Topics nobody has answered are found, and nothing else. The preview finds the same.
     */
    public function test_unanswered_questions(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_forum');
        $this->topic(30, null, [], 'Open');
        $this->topic(20, null, [], 'Too early');
        $this->topic(30, $this->teacher, [], 'By a teacher');
        $this->topic(30, $this->getDataGenerator()->create_and_enrol($this->course, 'teacher'), [], 'By a tutor');
        $this->topic(30, null, ['type' => 'qanda'], 'Other kind of forum');
        $this->topic(30, null, ['visible' => 0], 'Hidden forum');
        $answered = $this->topic(30, null, [], 'Answered');
        $generator->create_post(['discussion' => $answered->id, 'parent' => $answered->firstpost, 'userid' => $this->teacher->id]);
        $DB->set_field_select('forum_posts', 'created', time() - 20 * HOURSECS, 'parent > 0');
        $self = $this->topic(30, null, [], 'Answered by nobody else');
        $generator->create_post(['discussion' => $self->id, 'parent' => $self->firstpost, 'userid' => $this->learner->id]);
        $settings = ['hours' => 24, 'limit' => 1];
        $preview = page::preview(recipe::get('reply'), (int)$this->course->id, $settings, (int)$this->teacher->id);
        $this->assertEqualsCanonicalizing(
            ['Open', 'Hidden forum', 'Answered by nobody else'],
            array_column($preview['examples'], 'label')
        );
        $this->assertSame([3, 0], [$preview['count'], $preview['more']]);
        $this->assertTrue($preview['toomany']);
        $this->assertSame(0, $DB->count_records(items::TABLE));
        $this->rule('reply', $settings);
        $this->cron();
        $this->assertEqualsCanonicalizing(['Open', 'Hidden forum', 'Answered by nobody else'], array_keys($this->statuses()));
        // One a day, the rest waits.
        $this->assertEquals([items::READY => 1, items::WAITING => 2], array_count_values($this->statuses()));
        $this->cron();
        $this->assertCount(1, $this->inputs['draft_reply']);
    }

    /**
     * From the topic to the post under the name of the teacher.
     */
    public function test_reply(): void {
        global $DB;
        $topic = $this->topic(30);
        // What happened before a recipe was switched on does not count.
        $this->rule('reply', [], HOURSECS);
        $this->cron();
        $this->assertSame([], $this->statuses());
        $sink = $this->redirectMessages();
        $this->rule('reply');
        $this->cron();
        $messages = $sink->get_messages_by_component(recipe::COMPONENT);
        $this->assertCount(1, $messages);
        $this->assertSame((int)$this->teacher->id, (int)reset($messages)->useridto);
        $this->assertStringContainsString('Marine biology', reset($messages)->subject);
        $this->assertSame(1, $DB->count_records('forum_posts', ['discussion' => $topic->id]));
        $this->assertStringContainsString('Which format?', $this->inputs['draft_reply'][0]['question']);
        $this->assertSame('Field report', $this->inputs['draft_reply'][0]['passages'][0]['name']);

        [$item, $rule] = $this->only();
        $draft = page::draft($item, $rule);
        $this->assertSame(['14', true, false], [$draft['unsupported'], $draft['exercise'], $draft['outdated']]);
        $this->assertSame(['Field report'], array_column($draft['evidence'], 'label'));
        $this->assertStringContainsString('&lt;b&gt;Not', $item->content['html']);
        $this->assertCount(1, page::export(\context_course::instance($this->course->id), (int)$this->teacher->id)['drafts']);

        $_POST['sesskey'] = sesskey();
        items::release($item, $rule, '<p>My reply</p><script>alert(1)</script>', (int)$this->teacher->id);
        $post = $DB->get_record('forum_posts', ['discussion' => $topic->id, 'parent' => $topic->firstpost], '*', MUST_EXIST);
        $this->assertSame((int)$this->teacher->id, (int)$post->userid);
        $this->assertStringContainsString('My reply', $post->message);
        $this->assertStringNotContainsString('script', $post->message);
        $this->assertSame(['PDF or Word?' => items::DONE], $this->statuses());
        $page = page::export(\context_course::instance($this->course->id), (int)$this->teacher->id);
        $this->assertSame([[], 'Posted'], [$page['drafts'], $page['history'][0]['state']]);
        $this->cron();
        $this->assertCount(1, $this->inputs['draft_reply']);
        $this->expectExceptionMessage('handled already');
        items::release($item, $rule, '<p>Again</p>', (int)$this->teacher->id);
    }

    /**
     * No draft without material, none for a question that was answered while it waited, and none that a teacher may not post.
     */
    public function test_reply_not_possible(): void {
        global $DB;
        $this->rule('reply');
        $topic = $this->topic(30);
        ob_start();
        (new watch())->execute();
        $this->getDataGenerator()->get_plugin_generator('mod_forum')->create_post(['discussion' => $topic->id,
            'parent' => $topic->firstpost, 'userid' => $this->teacher->id]);
        $this->runAdhocTasks();
        ob_end_clean();
        $this->setUser($this->teacher);
        $this->assertSame([items::DROPPED], array_values($this->statuses()));
        $this->assertSame([], $this->inputs);

        $DB->delete_records(items::TABLE);
        $DB->delete_records('local_privateai_chunks');
        $DB->set_field_select('forum_posts', 'created', time() - 20 * HOURSECS, 'parent > 0');
        // Own grades would end up in the forum.
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_chunk(['courseid' => $this->course->id,
            'userid' => $this->learner->id, 'isprivate' => 1, 'chunktext' => 'Grade of the report as PDF: 3 of 10']);
        $topic = $this->topic(30, null, ['type' => 'eachuser'], 'Another one');
        $this->cron();
        [$item, $rule] = $this->only();
        $this->assertSame([], $this->inputs);
        $this->assertStringContainsString('Nothing about it was found', page::draft($item, $rule)['missing']);
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('mod/forum:replypost', CAP_PROHIBIT, $role, \context_course::instance($this->course->id));
        $_POST['sesskey'] = sesskey();
        try {
            items::release($item, $rule, '<p>Reply</p>', (int)$this->teacher->id);
            $this->fail('This teacher may not post');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('could not be posted', $e->getMessage());
        }
        $this->assertSame([items::READY], array_values($this->statuses()));
        items::dismiss($item, $rule, (int)$this->teacher->id);
        $this->assertSame([items::DISMISSED], array_values($this->statuses()));
        $this->assertSame(1, $DB->count_records('forum_posts', ['discussion' => $topic->id]));
    }

    /**
     * A weak grade leads to a sheet that only the learner gets, and only when the teacher sends it.
     */
    public function test_study_sheet(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = $generator->create_instance(['course' => $this->course->id, 'name' => 'Corals', 'grade' => 100, 'sumgrades' => 2]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questions->create_question_category();
        foreach (['Are corals animals?' => 'true', 'Is the sea dry?' => 'false'] as $text => $right) {
            $question = $questions->create_question('truefalse', $right === 'true' ? 'true' : null, ['category' => $category->id,
                'questiontext' => ['text' => $text, 'format' => FORMAT_HTML]]);
            quiz_add_quiz_question($question->id, $quiz);
        }
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $this->setUser($this->learner);
        $attempt = $generator->create_attempt($quiz->id, $this->learner->id);
        $this->setUser($this->learner);
        $generator->submit_responses($attempt->id, [2 => 'True'], false, true);
        $this->setUser($this->teacher);
        $grade = (float)$DB->get_field('quiz_grades', 'grade', ['quiz' => $quiz->id]);
        $this->assertLessThan(100, $grade);
        $other = $this->rule('sheet', ['quiz' => $quiz->id + 1, 'percent' => 100]);
        $this->cron();
        $this->assertSame([], $this->statuses());
        $this->assertStringContainsString('any quiz', recipe::get('sheet')->sentence($other->settings));
        $this->rule('sheet', ['quiz' => $quiz->id, 'percent' => 100]);
        $this->cron();
        $this->assertSame(['Corals' => items::READY], $this->statuses());
        $input = $this->inputs['write_sheet'][0];
        // A question without an answer counts.
        $this->assertContains('Are corals animals?', array_map('trim', $input['topics']));
        // The answers of the learner and the name stay out.
        $this->assertStringNotContainsString('James', json_encode($input));
        [$item, $rule] = $this->only();
        $this->assertStringContainsString('Corals are animals.', $item->content['html']);
        $this->assertStringContainsString('Polyp', $item->content['html']);
        $sink = $this->redirectMessages();
        // A sheet would tell the grade, so it waits until the learner may see it.
        $marks = $DB->get_field('quiz', 'reviewmarks', ['id' => $quiz->id]);
        $gradeitem = \grade_item::fetch(['itemmodule' => 'quiz', 'iteminstance' => $quiz->id]);
        $release = fn() => items::release($item, $rule, $item->content['html'], (int)$this->teacher->id);
        $DB->set_field('quiz', 'reviewmarks', 0, ['id' => $quiz->id]);
        $this->refused($release, 'may not see the grade');
        // Marks after the quiz has closed, and this learner has more time.
        $DB->update_record('quiz', (object)['id' => $quiz->id, 'timeclose' => time() - DAYSECS,
            'reviewmarks' => display_options::AFTER_CLOSE, 'reviewmaxmarks' => display_options::AFTER_CLOSE]);
        $this->assertSame('', recipe::get('sheet')->action->hold($item));
        $overrideid = $DB->insert_record('quiz_overrides', (object)['quiz' => $quiz->id, 'userid' => $this->learner->id,
            'timeclose' => time() + WEEKSECS]);
        $this->refused($release, 'may not see the grade');
        $DB->delete_records('quiz_overrides', ['id' => $overrideid]);
        $DB->update_record('quiz', (object)['id' => $quiz->id, 'timeclose' => 0, 'reviewmarks' => $marks,
            'reviewmaxmarks' => $marks]);
        $gradeitem->set_hidden(1, true);
        $this->refused($release, 'may not see the grade');
        $gradeitem->set_hidden(0, true);
        set_coursemodule_visible($item->cmid, 0);
        $this->refused($release, 'cannot open this activity');
        set_coursemodule_visible($item->cmid, 1);
        $enrolment = ['userid' => $this->learner->id];
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, $enrolment);
        $this->refused($release, 'no longer active');
        $DB->set_field('user_enrolments', 'status', ENROL_USER_ACTIVE, $enrolment);
        $this->assertSame(0, $sink->count());
        $release();
        $messages = $sink->get_messages_by_component(recipe::COMPONENT);
        $this->assertSame([(int)$this->learner->id], array_map(static fn($m): int => (int)$m->useridto, array_values($messages)));
        $this->assertStringContainsString('sheet.php?id=' . $item->id, reset($messages)->contexturl);
        // One sheet for each learner and quiz.
        $DB->set_field('quiz_grades', 'timemodified', time(), []);
        $this->cron();
        $this->assertCount(1, $this->statuses());
    }

    /**
     * Check that a draft cannot go out.
     *
     * @param callable $release Release it.
     * @param string $reason Part of the message.
     */
    private function refused(callable $release, string $reason): void {
        try {
            $release();
            $this->fail('The draft was sent.');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
        }
    }

    /**
     * Teachers with separate groups get and see drafts about their own learners only.
     */
    public function test_groups(): void {
        global $DB;
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_course::instance($this->course->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $context);
        $generator = $this->getDataGenerator();
        $mine = $generator->create_group(['courseid' => $this->course->id]);
        $theirs = $generator->create_group(['courseid' => $this->course->id]);
        $second = $generator->create_and_enrol($this->course, 'editingteacher');
        $stranger = $generator->create_and_enrol($this->course, 'student');
        foreach ([[$mine, $this->teacher], [$mine, $this->learner], [$theirs, $second], [$theirs, $stranger]] as [$group, $user]) {
            groups_add_member($group->id, $user->id);
        }
        // Everybody is in this one, but it is not for participation.
        $all = $generator->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        foreach ([$this->teacher, $this->learner, $second, $stranger] as $user) {
            groups_add_member($all->id, $user->id);
        }
        $this->topic(30, null, ['groupmode' => SEPARATEGROUPS], 'Mine');
        $this->topic(30, $stranger, ['groupmode' => SEPARATEGROUPS], 'Theirs');
        $this->rule('reply');
        $this->cron();
        $this->assertSame(['Mine' => items::READY], $this->statuses());
        $this->assertCount(1, page::export($context, (int)$this->teacher->id)['drafts']);
        $this->assertSame([], page::export($context, (int)$second->id)['drafts']);

        // A learner in both groups asks the other one. Sharing a group with the learner is not enough to read that.
        groups_add_member($theirs->id, $this->learner->id);
        $topic = $this->topic(30, null, ['groupmode' => SEPARATEGROUPS], 'Asked elsewhere');
        $DB->set_field('forum_discussions', 'groupid', $theirs->id, ['id' => $topic->id]);
        $this->cron();
        $this->assertArrayNotHasKey('Asked elsewhere', $this->statuses());
        // The other topics move there while their draft waits.
        $DB->set_field('forum_discussions', 'groupid', $theirs->id, []);
        $this->assertSame([], page::export($context, (int)$this->teacher->id)['drafts']);
    }

    /**
     * A finished copy is checked, and its teachers get a message. A copy in progress waits.
     */
    public function test_copied_course(): void {
        global $DB;
        if (!class_exists(\tool_privateai_checkup\local\checkup::class)) {
            $this->markTestSkipped('The course check-up is not installed.');
        }
        set_config('enabled', 0, 'local_privateai');
        $copy = $this->getDataGenerator()->create_course(['fullname' => 'Marine biology 2027', 'numsections' => 1]);
        $DB->update_record('course', (object)['id' => $copy->id, 'originalcourseid' => $this->course->id]);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $copy->id, 'editingteacher');
        $controller = $DB->insert_record('backup_controllers', (object)['backupid' => 'x', 'operation' => 'restore',
            'type' => 'course', 'itemid' => $copy->id, 'format' => 'moodle2', 'interactive' => 0, 'purpose' => 50,
            'userid' => $this->teacher->id, 'status' => 700, 'execution' => 2, 'executiontime' => 0, 'checksum' => 'x',
            'timecreated' => time(), 'timemodified' => time(), 'progress' => 0, 'controller' => '']);
        $this->rule('copy');
        $this->cron();
        $this->assertSame([], $this->statuses());
        $DB->set_field('backup_controllers', 'status', 1000, ['id' => $controller]);
        $sink = $this->redirectMessages();
        $this->cron();
        $this->assertSame(['Marine biology 2027' => items::DONE], $this->statuses());
        $messages = $sink->get_messages_by_component(recipe::COMPONENT);
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('privateai_checkup', reset($messages)->contexturl);
        $this->assertNotNull(\tool_privateai_checkup\local\checkup::get_run((int)$copy->id));
        delete_course($this->course, false);
        $this->assertSame(0, $DB->count_records(rules::TABLE) + $DB->count_records(items::TABLE));
    }

    /**
     * Recipes stop when administrators pause them, when their owner leaves, and when AI is off.
     */
    public function test_stops(): void {
        global $DB;
        $this->topic(30);
        $rule = $this->rule('reply');
        set_config('paused', 1, recipe::COMPONENT);
        $this->cron();
        $this->assertSame([], $this->statuses());
        set_config('paused', 0, recipe::COMPONENT);
        set_config('allowed', 'copy', recipe::COMPONENT);
        $this->cron();
        $this->assertSame([], $this->statuses());
        unset_config('allowed', recipe::COMPONENT);
        set_config('enabled', 0, 'local_privateai');
        $this->cron();
        $this->assertSame([items::WAITING], array_values($this->statuses()));
        $context = \context_course::instance($this->course->id);
        $this->assertStringContainsString('off here', page::export($context, (int)$this->teacher->id)['recipes'][0]['obstacle']);
        $manual = enrol_get_plugin('manual');
        $manual->unenrol_user($DB->get_record('enrol', ['courseid' => $this->course->id, 'enrol' => 'manual']), $this->teacher->id);
        $this->cron();
        $rule = rules::by_id((int)$rule->id);
        $this->assertSame([0, 1], [(int)$rule->active, (int)$rule->ownerleft]);
        $this->assertSame([], $this->statuses());
    }

    /**
     * A failure is tried again, does not use up the tries of others, and is said openly in the end.
     */
    public function test_failures(): void {
        global $DB;
        $this->topic(30, null, [], 'One');
        $this->topic(29, null, [], 'Two');
        $this->rule('reply');
        \local_privateai\local\transport::get_mock()->engine->results = ['draft_reply' => static fn(): array
            => throw new \RuntimeException('secret host')];
        $this->cron();
        $this->assertSame([0, 1], array_map('intval', array_values($DB->get_records_menu(items::TABLE, [], 'tries', 'id, tries'))));
        for ($i = 0; $i < 9; $i++) {
            $this->cron();
        }
        $this->assertSame([items::FAILED], array_unique(array_values($this->statuses())));
        $item = $DB->get_record(items::TABLE, ['label' => 'One']);
        $this->assertStringNotContainsString('secret', $item->content);
        $DB->set_field(items::TABLE, 'timecreated', time() - 200 * DAYSECS, []);
        items::clean();
        $this->assertSame([], $this->statuses());
    }

    /**
     * Impossible values are replaced, and the plugin is known to the hub.
     */
    public function test_blanks(): void {
        $this->assertSame(['hours' => 336, 'limit' => 1], recipe::get('reply')->fill(['hours' => 999, 'limit' => -3]));
        $this->assertSame(['quiz' => 0, 'percent' => 50, 'limit' => 10], recipe::get('sheet')->fill([]));
        $this->assertTrue(\local_privateai\api::is_client_enabled(recipe::COMPONENT));
        $this->expectException(\moodle_exception::class);
        recipe::get('other');
    }
}
