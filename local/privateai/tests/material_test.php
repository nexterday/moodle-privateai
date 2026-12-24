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

use GuzzleHttp\Psr7\Response;
use local_privateai\local\mock_backend;
use local_privateai\local\ocr;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\api::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\material::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_privateai\local\web_page::class)]
/**
 * Reading activities, documents and web pages for other plugins.
 *
 * @covers     \local_privateai\api
 * @covers     \local_privateai\local\material
 * @covers     \local_privateai\local\web_page
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material_test extends \advanced_testcase {
    /** @var mock_backend Stand-in for servers. */
    private mock_backend $mock;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Teacher. */
    private \stdClass $teacher;

    /** @var \stdClass Student. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $this->mock = $gen->get_plugin_generator('local_privateai')->setup_mock();
        $this->course = $gen->create_course();
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->student = $gen->create_and_enrol($this->course, 'student');
    }

    /**
     * Read an activity.
     *
     * @param \stdClass $module Activity.
     * @param \stdClass $user User.
     * @return string All texts.
     */
    private function read(\stdClass $module, \stdClass $user): string {
        $texts = api::read_activity(\context_module::instance($module->cmid), (int)$user->id);
        return implode("\n", array_column($texts, 'text'));
    }

    /**
     * Create a document that belongs to no activity.
     *
     * @param string $filename File name.
     * @param string $content Content.
     * @return \stored_file
     */
    private function document(string $filename, string $content): \stored_file {
        $record = ['contextid' => \context_course::instance($this->course->id)->id, 'component' => 'local_privateai',
            'filearea' => 'test', 'itemid' => 0, 'filepath' => '/', 'filename' => $filename];
        return get_file_storage()->create_file_from_string($record, $content);
    }

    /**
     * The error code a call ends with.
     *
     * @param callable $call Call.
     * @return string
     */
    private function error(callable $call): string {
        try {
            $call();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * A teacher reads an activity they can open, also a hidden one. Hidden chapters stay out.
     */
    public function test_activities(): void {
        $gen = $this->getDataGenerator();
        $page = $gen->create_module('page', ['course' => $this->course->id, 'visible' => 0, 'name' => 'Clouds',
            'content' => '<p>Clouds are made of drops.</p>']);
        $this->assertStringContainsString('Clouds are made of drops.', $this->read($page, $this->teacher));
        $this->assertSame('nopermissiontoviewpage', $this->error(fn() => $this->read($page, $this->student)));

        $book = $gen->create_module('book', ['course' => $this->course->id]);
        $chapters = $gen->get_plugin_generator('mod_book');
        $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Rain', 'content' => 'Rain falls down.']);
        $chapters->create_chapter(['bookid' => $book->id, 'title' => 'Draft', 'content' => 'Unfinished words.', 'hidden' => 1]);
        $text = $this->read($book, $this->teacher);
        $this->assertStringContainsString('Rain falls down.', $text);
        $this->assertStringNotContainsString('Unfinished words.', $text);
    }

    /**
     * Posts and quiz questions are never handed out.
     */
    public function test_what_people_wrote_stays_out(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $gen = $this->getDataGenerator();
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'intro' => 'Talk about rain.']);
        $gen->get_plugin_generator('mod_forum')->create_discussion(['course' => $this->course->id, 'forum' => $forum->id,
            'userid' => $this->student->id, 'message' => 'I am afraid of thunder.']);
        $this->assertStringNotContainsString('afraid of thunder', $this->read($forum, $this->teacher));

        $quiz = $gen->create_module('quiz', ['course' => $this->course->id, 'intro' => 'A test about rain.']);
        $questions = $gen->get_plugin_generator('core_question');
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questions->create_question('shortanswer', null, ['category' => $category->id,
            'questiontext' => ['text' => 'What is virga?', 'format' => FORMAT_HTML]]);
        quiz_add_quiz_question($question->id, $quiz);
        $text = $this->read($quiz, $this->teacher);
        $this->assertStringContainsString('A test about rain.', $text);
        $this->assertStringNotContainsString('virga', $text);
    }

    /**
     * An activity with AI switched off is not read, and nothing is read while Private AI is off.
     */
    public function test_switched_off(): void {
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        local\context_settings::save_overrides(\context_module::instance($page->cmid), ['enabled' => 0]);
        $this->assertSame('error:notavailablehere', $this->error(fn() => $this->read($page, $this->teacher)));

        set_config('enabled', 0, 'local_privateai');
        $file = $this->document('notes.txt', 'Notes');
        $calls = [fn() => $this->read($page, $this->teacher), fn() => api::read_file($file),
            fn() => api::read_url('https://example.org/')];
        foreach ($calls as $call) {
            $this->assertNotSame('', $this->error($call));
        }
        $this->assertSame([], $this->mock->requests);
    }

    /**
     * Documents give their text. A scan is read by the text recognition, when there is one.
     */
    public function test_files(): void {
        $this->assertContains('docx', api::get_capabilities()['documents']['extensions']);
        $this->assertSame('Rain and snow', api::read_file($this->document('notes.txt', " Rain and snow \n")));
        $this->assertSame('', api::read_file($this->document('sound.mp3', 'Beep')));
        $this->assertContains('py', api::get_capabilities()['documents']['code']);
        $this->assertSame('print(1)', api::read_file($this->document('rain.py', "print(1)\n")));

        $scan = $this->document('scan.pdf', '%PDF-1.4 no text');
        $this->assertSame('', api::read_file($scan), 'Without text recognition there is nothing to wait for.');
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_ocr_connection();
        $this->assertNull(api::read_file($scan));
        ob_start();
        $this->runAdhocTasks(task\ocr_run::class);
        ob_end_clean();
        $this->assertSame('Recognised text of scan.pdf', api::read_file($scan));
    }

    /**
     * A scan nobody could read counts as a document without text.
     */
    public function test_unreadable_scan(): void {
        global $DB;
        $this->getDataGenerator()->get_plugin_generator('local_privateai')->create_ocr_connection();
        $scan = $this->document('scan.pdf', '%PDF-1.4 no text');
        $this->assertNull(api::read_file($scan));
        $DB->set_field(ocr::TABLE, 'status', ocr::FAILED, ['contenthash' => $scan->get_contenthash()]);
        $this->assertSame('', api::read_file($scan));
    }

    /**
     * Of a page the title and the main part are used, in any character set.
     */
    public function test_web_pages(): void {
        $html = '<html><head><title> Köln &amp;  rain</title><style>p{}</style></head><body><nav>Menu</nav>'
            . '<main><h1>Rain</h1><p>Es gießt.</p><script>alert(1)</script></main><footer>Imprint</footer></body></html>';
        $this->mock->pages['https://example.org/rain'] = new Response(
            200,
            ['Content-Type' => 'text/html; charset=ISO-8859-1'],
            \core_text::convert($html, 'utf-8', 'iso-8859-1')
        );
        $page = api::read_url('https://example.org/rain');
        $this->assertSame(['Köln & rain', 'https://example.org/rain'], [$page['label'], $page['url']]);
        $this->assertStringContainsString('Es gießt.', $page['text']);
        foreach (['Menu', 'Imprint', 'alert', '<p>'] as $other) {
            $this->assertStringNotContainsString($other, $page['text']);
        }

        $this->mock->pages['https://example.org/a.txt'] = new Response(200, ['Content-Type' => 'text/plain'], " Plain \n");
        $page = api::read_url('https://example.org/a.txt');
        $this->assertSame(['example.org', 'Plain'], [$page['label'], $page['text']]);
        $this->mock->pages['https://example.org/empty'] = new Response(200, ['Content-Type' => 'text/html'], '');
        $this->assertSame('', api::read_url('https://example.org/empty')['text']);
    }

    /**
     * Redirects are followed a few times, and never into the network of the site.
     */
    public function test_redirects(): void {
        $this->mock->pages['https://example.org/old'] = new Response(301, ['Location' => '/new']);
        $this->assertSame('https://example.org/new', api::read_url('https://example.org/old')['url']);

        $this->mock->pages['https://example.org/trap'] = new Response(302, ['Location' => 'http://127.0.0.1:11434/api/tags']);
        $this->assertSame('error:webpageblocked', $this->error(fn() => api::read_url('https://example.org/trap')));
        $this->mock->pages['https://example.org/loop'] = new Response(302, ['Location' => '/loop']);
        $this->mock->requests = [];
        $this->assertSame('error:webpage', $this->error(fn() => api::read_url('https://example.org/loop')));
        $this->assertCount(4, $this->mock->requests);
    }

    /**
     * Only a clear answer makes a link dead, and checks need no AI.
     */
    public function test_check_url(): void {
        set_config('enabled', 0, 'local_privateai');
        $this->mock->pages = [
            'https://example.org/fine' => new Response(200, ['Content-Type' => 'application/zip'], 'PK'),
            'https://example.org/gone' => new Response(404),
            'https://example.org/moved' => new Response(301, ['Location' => '/gone']),
            'https://example.org/login' => new Response(403),
            'https://example.org/trap' => new Response(302, ['Location' => 'http://127.0.0.1:11434/api/tags']),
            'https://example.org/loop' => new Response(302, ['Location' => '/loop']),
        ];
        $expected = ['fine' => 'ok', 'gone' => 'gone', 'moved' => 'gone', 'login' => 'unknown', 'trap' => 'unknown',
            'loop' => 'unknown'];
        foreach ($expected as $page => $result) {
            $this->assertSame($result, api::check_url("https://example.org/$page"), $page);
        }
        foreach (['', 'mailto:a@example.org', 'http://127.0.0.1/', 'http://localhost/'] as $url) {
            $this->assertSame('unknown', api::check_url($url), $url);
        }
    }

    /**
     * Pages that are missing or are something else end with a message.
     */
    public function test_wrong_answers(): void {
        $this->mock->pages = [
            'https://example.org/gone' => new Response(404, ['Content-Type' => 'text/html'], 'Gone'),
            'https://example.org/zip' => new Response(200, ['Content-Type' => 'application/zip'], 'PK'),
        ];
        $this->assertSame('error:webpage', $this->error(fn() => api::read_url('https://example.org/gone')));
        $this->assertSame('error:webpagetype', $this->error(fn() => api::read_url('https://example.org/zip')));
        foreach (['', 'rain', 'ftp://example.org/', 'file:///etc/passwd', 'javascript:alert(1)'] as $url) {
            $this->assertSame('error:webpage', $this->error(fn() => api::read_url($url)), $url);
        }
    }

    /**
     * Servers in the network of the site cannot be reached, however their address is written.
     */
    public function test_private_addresses(): void {
        $hosts = ['127.0.0.1', '10.1.2.3', '192.168.1.1', '172.16.0.9', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1',
            '[::1]', '[::ffff:127.0.0.1]', '[fd00::1]', '[fe80::1]', '[64:ff9b::7f00:1]', '[2002:7f00:1::]', 'localhost'];
        $this->mock->requests = [];
        foreach ($hosts as $host) {
            $code = $this->error(fn() => api::read_url("http://$host/"));
            $this->assertContains($code, ['error:webpageblocked', 'error:webpage'], $host);
        }
        $this->assertSame([], $this->mock->requests);
        $this->assertSame('', $this->error(fn() => api::read_url('http://93.184.215.14/')));
    }
}
