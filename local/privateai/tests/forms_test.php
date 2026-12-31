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

namespace local_privateai;

use local_privateai\form\connection_form;
use local_privateai\form\library_address_form;
use local_privateai\form\library_form;
use local_privateai\form\quizgen_form;
use local_privateai\local\connections;
use local_privateai\local\context_settings;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/testcase_trait.php');
require_once($CFG->dirroot . '/local/privateai/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(connection_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(library_address_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(library_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(quizgen_form::class)]
/**
 * Forms, filled in as people do: with everything right, with one thing wrong, and opened a second time.
 *
 * @covers     \local_privateai\form\connection_form
 * @covers     \local_privateai\form\library_address_form
 * @covers     \local_privateai\form\library_form
 * @covers     \local_privateai\form\quizgen_form
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class forms_test extends \advanced_testcase {
    use testcase_trait;

    /** @var string A key that must never come back to the browser. */
    private const SECRET = 'very-secret-0123456789-abcdefghijklmnop';

    /**
     * What an administrator fills in for each kind of connection.
     *
     * @return array[]
     */
    public static function connection_provider(): array {
        $source = ['map_records' => 'items', 'map_id' => 'id', 'map_title' => 'title', 'map_text' => 'text', 'map_url' => 'link',
            'map_updated' => 'changed', 'coursemode' => 'site', 'courseids' => [], 'coursefield' => '', 'coursematch' => 'idnumber',
            'valuemap' => '', 'interval' => 12, 'filter0' => ['path' => 'state', 'op' => 'eq', 'value' => 'public']];
        return [
            'model server' => ['backend', ['driver' => 'openai', 'endpoint' => 'http://127.0.0.1:8000/v1', 'chatmodel' => 'big',
                'embedmodel' => 'small', 'visionmodel' => '', 'apikey' => self::SECRET]],
            'web service with pages' => ['source', $source + ['driver' => 'rest', 'url' => 'http://127.0.0.1:9000/news',
                'method' => 'GET', 'body' => '', 'headers' => 'X-Site: moodle', 'apikey' => self::SECRET, 'paging' => 'page',
                'pageparam' => 'page', 'sizeparam' => 'size', 'pagesize' => 50, 'firstpage' => 1, 'maxpages' => 5,
                'nextpath' => 'next']],
            'database' => ['source', $source + ['driver' => 'sql', 'dbtype' => 'pgsql', 'host' => '127.0.0.1', 'port' => 5432,
                'dbname' => 'library', 'user' => 'reader', 'password' => self::SECRET, 'query' => 'SELECT id, title FROM books']],
            'text recognition' => ['ocr', ['driver' => 'tesseract_http', 'url' => 'http://127.0.0.1:8884/ocr',
                'apikey' => self::SECRET, 'languages' => 'eng+deu', 'maxpages' => 20]],
            'speech' => ['media', ['driver' => 'openai_audio', 'url' => 'http://127.0.0.1:8000/v1', 'apikey' => self::SECRET,
                'model' => 'whisper', 'language' => 'de', 'speechmodel' => 'piper', 'voices' => "anna\nde=eva", 'minutes' => 30]],
            'video clips' => ['media', ['driver' => 'comfyui', 'url' => 'http://127.0.0.1:8188', 'apikey' => self::SECRET,
                'clipmodel' => 'wan21', 'minutes' => 30]],
            'engine' => ['engine', ['driver' => 'engine', 'url' => 'http://127.0.0.1:8090', 'apikey' => self::SECRET]],
        ];
    }

    /**
     * A form as it is submitted.
     *
     * @param string $kind Kind of connection.
     * @param array $data What was filled in.
     * @return array [errors by field, data with the defaults]
     */
    private function submit(string $kind, array $data): array {
        $data += ['id' => 0, 'kind' => $kind, 'name' => 'Statistics "A & B" <b>', 'enabled' => 1, 'allowremote' => 0];
        $form = new connection_form(null, ['kind' => $kind, 'id' => $data['id']]);
        return [$form->validation($data, []), $data];
    }

    /**
     * What was saved is there when the form is opened again, except for the key. Saving it again keeps the key.
     *
     * @dataProvider connection_provider
     * @param string $kind Kind of connection.
     * @param array $data What was filled in.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('connection_provider')]
    public function test_connection_is_saved_and_opened_again(string $kind, array $data): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$errors, $data] = $this->submit($kind, $data);
        $this->assertSame([], $errors);
        $id = connections::save(connection_form::to_connection((object)$data));

        $again = connection_form::to_form(connections::get($id));
        $secret = isset($data['password']) ? 'password' : 'apikey';
        foreach ($data as $name => $value) {
            if (!in_array($name, ['id', $secret], true)) {
                $this->assertEquals($value, $again[$name], $name);
            }
        }
        $form = new connection_form(null, ['kind' => $kind, 'id' => $id]);
        $form->set_data($again);
        $html = $form->render();
        $this->assertStringNotContainsString(self::SECRET, $html);
        $this->assertStringContainsString('Statistics &quot;A &amp; B&quot; &lt;b&gt;', $html);

        // The administrator changes the name only. The empty field of the key means "as before".
        connections::save(connection_form::to_connection((object)(['name' => 'Renamed'] + $again)));
        $stored = connections::get($id);
        $this->assertSame('Renamed', $stored->name);
        $this->assertSame(self::SECRET, $stored->config[$secret]);
    }

    /**
     * One thing is wrong, and the message stands next to it.
     *
     * @return array[]
     */
    public static function mistake_provider(): array {
        return [
            'a server on the internet' => ['model server', ['endpoint' => 'https://8.8.8.8/v1'], 'endpoint'],
            'a server on the internet without encryption' => ['model server',
                ['endpoint' => 'http://8.8.8.8/v1', 'allowremote' => 1], 'endpoint'],
            'an address that is none' => ['model server', ['endpoint' => 'localhost'], 'endpoint'],
            'no address' => ['web service with pages', ['url' => ''], 'url'],
            'a query that changes data' => ['database', ['query' => 'DELETE FROM books'], 'query'],
            'a query with a second one behind it' => ['database', ['query' => 'SELECT 1; DROP TABLE books'], 'query'],
            'a database on the internet' => ['database', ['host' => '8.8.8.8'], 'host'],
            'a course field without a name' => ['database', ['coursemode' => 'field', 'coursefield' => ' '], 'coursefield'],
            'no model at all' => ['speech', ['model' => '', 'speechmodel' => ''], 'model'],
            'a voice for no language' => ['speech', ['voices' => 'german=eva'], 'voices'],
            'no usual voice' => ['speech', ['voices' => 'de=eva'], 'voices'],
            'a language nobody knows' => ['speech', ['language' => 'german'], 'language'],
            'a short key' => ['engine', ['apikey' => 'secret'], 'apikey'],
            'no key' => ['engine', ['apikey' => ''], 'apikey'],
            'an engine outside without encryption' => ['engine', ['url' => 'http://8.8.8.8:8090', 'allowremote' => 1], 'url'],
            'an engine outside without a confirmation' => ['engine', ['url' => 'https://8.8.8.8:8090'], 'allowremote'],
            'an engine without an address' => ['engine', ['url' => ' '], 'url'],
        ];
    }

    /**
     * A mistake is named at its field, and nowhere else.
     *
     * @dataProvider mistake_provider
     * @param string $what Which connection.
     * @param array $changes What is wrong.
     * @param string $field Field with the message.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mistake_provider')]
    public function test_mistakes_in_a_connection(string $what, array $changes, string $field): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        [$kind, $data] = self::connection_provider()[$what];
        [$errors] = $this->submit($kind, $changes + $data);
        $this->assertSame([$field], array_keys($errors));
        $this->assertNotEmpty($errors[$field]);
        $this->assertStringNotContainsString('[[', $errors[$field]);
    }

    /**
     * A library: the choices are kept, and rules that contradict each other are named.
     */
    public function test_library(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->pai()->setup_mock();
        $connection = connections::get($this->pai()->create_library());
        $form = new library_form(null, ['connection' => $connection]);
        $data = library_form::to_form($connection);
        $form->set_data($data);
        $html = $form->render();
        $this->assertStringContainsString(s($connection->config['url']), $html);
        $data = ['yearfrom' => 0, 'yearto' => 0, 'licensedonly' => 0, 'licences' => [], 'enabled' => 0] + $data;
        $this->assertSame([], $form->validation($data, []));
        $this->assertSame(['yearto'], array_keys($form->validation(['yearfrom' => 2020, 'yearto' => 2010] + $data, [])));
        $this->assertSame(['licences'], array_keys($form->validation(['licensedonly' => 1] + $data, [])));
        // A year in one of the two fields is enough.
        $this->assertSame([], $form->validation(['yearfrom' => 2020] + $data, []));
        $this->assertSame([], $form->validation(['yearto' => 2010] + $data, []));

        $this->assertNull($form->get_preview());
        $this->assertSame([], $form->validation(['previewbutton' => 'Preview'] + $data, []));
        $this->assertGreaterThan(0, $form->get_preview()['total']);

        $saved = $form->to_connection((object)(['name' => 'Papers A & B', 'topics' => 'Ducks', 'yearfrom' => 2015] + $data));
        connections::save($saved);
        $again = library_form::to_form(connections::get($connection->id));
        $this->assertSame(['Papers A & B', 'Ducks', 2015, ''], [$again['name'], $again['topics'], (int)$again['yearfrom'],
            $again['yearto']]);
    }

    /**
     * Without a type of question there is nothing to write.
     */
    public function test_question_writer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new quizgen_form(null, ['courseid' => 1, 'activities' => [7 => 'Averages']]);
        $this->assertSame(['types'], array_keys($form->validation(['types' => ['multichoice' => 0]], [])));
        $this->assertSame(['types'], array_keys($form->validation([], [])));
        $this->assertSame([], $form->validation(['types' => ['truefalse' => 1]], []));
    }

    /**
     * The section in the settings of an activity: for people who may set up AI there, with what was chosen last time.
     */
    public function test_section_of_an_activity(): void {
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher] = $this->course_with_page();
        context_settings::save_overrides($cm->context, ['enabled' => 0, 'instructions' => 'Say "A & B"']);
        $form = function () use ($course, $cm): string {
            global $CFG, $COURSE, $PAGE;
            require_once($CFG->dirroot . '/mod/page/mod_form.php');
            $PAGE = new \moodle_page();
            $PAGE->set_url('/course/modedit.php');
            $PAGE->set_cm($cm);
            $COURSE = $course;
            [, , , $data, $cw] = get_moduleinfo_data(get_coursemodule_from_id('page', $cm->id), $course);
            $data->modulename = 'page';
            $form = new \mod_page_mod_form($data, $cw->section, get_coursemodule_from_id('page', $cm->id), $course);
            $form->set_data($data);
            return $form->render();
        };
        $this->setUser($teacher);
        $html = $form();
        $this->assertStringContainsString('id_local_privateai_header', $html);
        $this->assertStringContainsString('Say &quot;A &amp; B&quot;', $html);
        $this->assertMatchesRegularExpression('~name="local_privateai_enabled".*?<option value="0"\s+selected~s', $html);

        // A colleague who may change the course, but not its AI, sees no section, and sending the fields does nothing.
        $role = $this->getDataGenerator()->create_role(['archetype' => 'editingteacher']);
        assign_capability('local/privateai:configure', CAP_PROHIBIT, $role, \context_course::instance($course->id), true);
        role_assign($role, $teacher->id, \context_course::instance($course->id)->id);
        $this->setUser($teacher);
        $this->assertStringNotContainsString('id_local_privateai_header', $form());
        local_privateai_coursemodule_edit_post_actions((object)['coursemodule' => $cm->id, 'modulename' => 'page',
            'local_privateai_enabled' => '1', 'local_privateai_includeinindex' => 1, 'local_privateai_defaultmode' => '',
            'local_privateai_instructions' => 'Changed'], $course);
        $this->assertSame('Say "A & B"', context_settings::get_overrides((int)$cm->context->id)['instructions']);

        // Switched off for the site, the form is the one of Moodle.
        $this->setAdminUser();
        set_config('enabled', 0, 'local_privateai');
        $this->assertStringNotContainsString('id_local_privateai_header', $form());
    }

    /**
     * Settings of an activity are saved, lead to a new reading of it, and saving them unchanged does no work.
     */
    public function test_saving_an_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $this->pai()->setup_mock();
        [$course, $cm, $teacher] = $this->course_with_page();
        $this->setUser($teacher);
        $save = function (array $changes) use ($course, $cm): int {
            global $DB;
            $DB->delete_records('task_adhoc');
            local_privateai_coursemodule_edit_post_actions((object)($changes + ['coursemodule' => $cm->id, 'modulename' => 'page',
                'local_privateai_enabled' => '', 'local_privateai_includeinindex' => 1, 'local_privateai_defaultmode' => '',
                'local_privateai_instructions' => ' ']), $course);
            context_settings::reset();
            return count(\core\task\manager::get_adhoc_tasks(task\reindex_item::class));
        };
        $this->assertSame(0, $save([]), 'Nothing was chosen');
        $changes = ['local_privateai_enabled' => '0', 'local_privateai_includeinindex' => 0,
            'local_privateai_defaultmode' => 'socratic', 'local_privateai_instructions' => 'Be brief'];
        $this->assertSame(1, $save($changes));
        $this->assertSame(0, $save($changes), 'Saved again without a change');
        $settings = context_settings::get_overrides((int)$cm->context->id);
        $this->assertEquals([0, 0, 'socratic', 'Be brief'], [$settings['enabled'], $settings['includeinindex'],
            $settings['defaultmode'], $settings['instructions']]);
        $this->assertSame(1, $save([]), 'Back to what the course says');
        $this->assertSame([], array_filter(
            context_settings::get_overrides((int)$cm->context->id),
            fn(mixed $value): bool => $value !== null
        ));
    }

    /**
     * The address of a library: an own one inside, one outside only when it is allowed, and no invented contact address.
     */
    public function test_library_address(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = new library_address_form('/local/privateai/library.php');
        $data = ['preset' => 'other', 'url' => 'http://127.0.0.1:9200/oai', 'allowremote' => 0, 'contact' => ''];
        $wrong = static fn(array $changes): array => array_keys($form->validation($changes + $data, []));
        $this->assertSame([], $wrong([]));
        $this->assertSame(['url'], $wrong(['url' => '']));
        $this->assertSame(['url'], $wrong(['url' => 'https://library.example.org/oai']));
        $this->assertSame([], $wrong(['url' => 'https://library.example.org/oai', 'allowremote' => 1]));
        $this->assertSame(['contact'], $wrong(['contact' => 'nobody']));
        $this->assertSame([], $wrong(['contact' => 'library@example.org']));
        // A known library is outside, so the switch is what is missing, not the address.
        $preset = array_key_first(\local_privateai\library\presets::ALL);
        $this->assertSame(['allowremote'], $wrong(['preset' => $preset]));
        $this->assertSame([], $wrong(['preset' => $preset, 'allowremote' => 1]));
        $this->assertStringContainsString('name="contact"', $form->render());
    }
}
