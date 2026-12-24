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

namespace local_aivideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_aivideo\local\dialogues;
use local_aivideo\local\jobs;
use local_aivideo\local\practices;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_aivideo\privacy\provider::class)]
/**
 * Privacy provider.
 *
 * @covers     \local_aivideo\privacy\provider
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \context Course context. */
    private \context $context;

    /** @var \stdClass[] Two teachers. */
    private array $users;

    /** @var \stdClass[] Jobs: ready and queued of the first teacher, ready of the second. */
    private array $jobs;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->context = \context_course::instance($this->course->id);
        $this->users = [$gen->create_user(), $gen->create_user()];
        $plugin = $gen->get_plugin_generator('local_aivideo');
        $rows = [[0, 'transcribe', jobs::READY], [0, 'transcribe', jobs::QUEUED], [1, 'transcribe', jobs::READY]];
        foreach ($rows as [$user, $kind, $status]) {
            $job = $plugin->create_job(['courseid' => $this->course->id, 'userid' => $this->users[$user]->id,
                'jobkind' => $kind, 'status' => $status, 'teacherprompt' => 'Please be brief']);
            $plugin->create_result($job);
            $this->jobs[] = $job;
        }
    }

    /**
     * Everything stored about people is described.
     */
    public function test_metadata(): void {
        $this->assertCount(9, provider::get_metadata(new collection('local_aivideo'))->get_collection());
    }

    /**
     * People are found by context and contexts by person.
     */
    public function test_contexts_and_users(): void {
        $this->assertEquals([$this->context->id], provider::get_contexts_for_userid((int)$this->users[0]->id)->get_contextids());
        $list = new userlist($this->context, 'local_aivideo');
        provider::get_users_in_context($list);
        $this->assertEqualsCanonicalizing(array_column($this->users, 'id'), $list->get_userids());
    }

    /**
     * The export holds the request, the transcript and the files.
     */
    public function test_export(): void {
        $this->export_context_data_for_user((int)$this->users[0]->id, $this->context, 'local_aivideo');
        $path = [get_string('pluginname', 'local_aivideo'), get_string('privacy:job', 'local_aivideo', $this->jobs[0]->id)];
        $writer = writer::with_context($this->context);
        $data = $writer->get_data($path);
        $this->assertSame(
            ['Please be brief', 'Water evaporates.', 'Ready'],
            [$data->teacherprompt, $data->transcript, $data->status]
        );
        $this->assertCount(1, $writer->get_files($path));
        $path[1] = get_string('privacy:job', 'local_aivideo', $this->jobs[2]->id);
        $this->assertEmpty($writer->get_data($path));
    }

    /**
     * A planned video is personal: its request, choices and files are exported, and it goes with its owner.
     */
    public function test_storyboard(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('local_aivideo');
        $user = $this->getDataGenerator()->create_user();
        $job = $plugin->create_storyboard(['courseid' => $this->course->id, 'userid' => $user->id]);
        get_file_storage()->create_file_from_string(['contextid' => $this->context->id, 'component' => 'local_aivideo',
            'filearea' => jobs::MATERIALAREA, 'itemid' => $job->id, 'filepath' => '/', 'filename' => 'notes.txt'], 'Notes');
        $this->export_context_data_for_user((int)$user->id, $this->context, 'local_aivideo');
        $path = [get_string('pluginname', 'local_aivideo'), get_string('privacy:job', 'local_aivideo', $job->id)];
        $writer = writer::with_context($this->context);
        $data = json_encode($writer->get_data($path));
        foreach (['About clouds', 'explainer', 'Evaporation'] as $text) {
            $this->assertStringContainsString($text, $data);
        }
        $this->assertCount(1, $writer->get_files($path));

        provider::delete_data_for_users(new approved_userlist($this->context, 'local_aivideo', [(int)$user->id]));
        $this->assertNull(jobs::get($job->id));
        $this->assertTrue(get_file_storage()->is_area_empty($this->context->id, 'local_aivideo', jobs::MATERIALAREA, $job->id));
    }

    /**
     * Deleting a person keeps finished course material without them, and removes unfinished work.
     */
    public function test_delete_for_user(): void {
        $list = new \core_privacy\local\request\approved_contextlist($this->users[0], 'local_aivideo', [$this->context->id]);
        provider::delete_data_for_user($list);
        $this->check_first_user_gone();
    }

    /**
     * The same for a list of people.
     */
    public function test_delete_for_users(): void {
        provider::delete_data_for_users(new approved_userlist($this->context, 'local_aivideo', [(int)$this->users[0]->id]));
        $this->check_first_user_gone();
    }

    /**
     * Check what is left after the first teacher was removed.
     */
    private function check_first_user_gone(): void {
        $kept = jobs::get($this->jobs[0]->id);
        $this->assertSame([0, null], [$kept->userid, $kept->teacherprompt]);
        $this->assertNull(jobs::get($this->jobs[1]->id));
        $this->assertEquals($this->users[1]->id, jobs::get($this->jobs[2]->id)->userid);
    }

    /**
     * Dialogues are exported for and deleted with their learner; the exercise stays without its author.
     */
    public function test_practice(): void {
        $plugin = $this->getDataGenerator()->get_plugin_generator('local_aivideo');
        [$learner, $author, $other] = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user()];
        $practice = $plugin->create_practice(['courseid' => $this->course->id, 'userid' => $author->id]);
        $own = $plugin->create_dialogue(['practiceid' => $practice->id, 'userid' => $learner->id]);
        $foreign = $plugin->create_dialogue(['practiceid' => $practice->id, 'userid' => $other->id]);

        foreach ([$learner, $author] as $user) {
            $contexts = provider::get_contexts_for_userid((int)$user->id)->get_contextids();
            $this->assertEquals([$this->context->id], $contexts);
        }
        $list = new userlist($this->context, 'local_aivideo');
        provider::get_users_in_context($list);
        $this->assertEmpty(array_diff([$learner->id, $author->id, $other->id], $list->get_userids()));

        $path = [get_string('pluginname', 'local_aivideo'), get_string('practice:title', 'local_aivideo')];
        $writer = writer::with_context($this->context);
        $this->export_context_data_for_user((int)$learner->id, $this->context, 'local_aivideo');
        $data = $writer->get_data([...$path, get_string('privacy:dialogue', 'local_aivideo', $own->id)]);
        $this->assertSame(['Partner (AI): Bonjour !', 'You: Je veux un pain.'], $data->turns);
        $this->assertEmpty($writer->get_data([...$path, get_string('privacy:dialogue', 'local_aivideo', $foreign->id)]));
        $this->export_context_data_for_user((int)$author->id, $this->context, 'local_aivideo');
        $data = $writer->get_data([...$path, get_string('privacy:practice', 'local_aivideo', $practice->id)]);
        $this->assertSame('A friendly baker', $data->role);

        provider::delete_data_for_users(new approved_userlist($this->context, 'local_aivideo', [(int)$learner->id]));
        $this->assertNull(dialogues::get($own->id));
        $this->assertNotNull(dialogues::get($foreign->id));
        $list = new \core_privacy\local\request\approved_contextlist($author, 'local_aivideo', [$this->context->id]);
        provider::delete_data_for_user($list);
        $this->assertSame(0, practices::get($practice->id)->userid);
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertNull(dialogues::get($foreign->id));
        $this->assertNotNull(practices::get($practice->id));
    }

    /**
     * Deleting a context removes everything in it.
     */
    public function test_delete_context(): void {
        global $DB;
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertSame(0, $DB->count_records('local_aivideo_jobs'));
        $this->assertSame(0, $DB->count_records('local_aivideo_segments'));
        $this->assertSame(0, $DB->count_records('files', ['component' => 'local_aivideo']));
    }
}
