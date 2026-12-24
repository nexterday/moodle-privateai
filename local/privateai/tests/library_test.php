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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/testcase_trait.php');

use GuzzleHttp\Psr7\Response;
use local_privateai\library\busy_exception;
use local_privateai\library\client;
use local_privateai\library\harvester;
use local_privateai\library\licences;
use local_privateai\library\papers;
use local_privateai\library\parser;
use local_privateai\library\presets;
use local_privateai\library\preview;
use local_privateai\library\selection;
use local_privateai\local\connections;
use local_privateai\local\mock_backend;
use local_privateai\task\fetch_papers;
use local_privateai\task\harvest_library;
use local_privateai\task\reindex_item;
use local_privateai\task\sync_sources;

#[\PHPUnit\Framework\Attributes\CoversClass(harvester::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(papers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(parser::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(licences::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(selection::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(presets::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(preview::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(harvest_library::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(fetch_papers::class)]
/**
 * Research libraries, with recorded answers of EPFL Infoscience and the ETH Research Collection.
 *
 * @covers     \local_privateai\library\harvester
 * @covers     \local_privateai\library\papers
 * @covers     \local_privateai\library\parser
 * @covers     \local_privateai\library\client
 * @covers     \local_privateai\library\licences
 * @covers     \local_privateai\library\selection
 * @covers     \local_privateai\library\presets
 * @covers     \local_privateai\library\preview
 * @covers     \local_privateai\task\harvest_library
 * @covers     \local_privateai\task\fetch_papers
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class library_test extends \advanced_testcase {
    use testcase_trait;

    /** @var mock_backend Stand-in for the AI server and the libraries. */
    private mock_backend $mock;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->mock = $this->pai()->setup_mock();
    }

    /**
     * A list with records of our own.
     *
     * @param string[] $records Identifiers, with a minus in front when the record was deleted.
     * @param string $token Token of the next page.
     * @param string $description Description.
     * @return string
     */
    private static function answer(array $records, string $token = '', string $description = ''): string {
        $description = $description ?: 'A description that is long enough to answer a question about ducks and lakes.';
        $xml = '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><responseDate>2026-12-23T10:00:00Z</responseDate>'
            . '<ListRecords>';
        foreach ($records as $id) {
            $deleted = str_starts_with($id, '-');
            $xml .= '<record><header' . ($deleted ? ' status="deleted"' : '') . '><identifier>' . ltrim($id, '-')
                . '</identifier></header>'
                . ($deleted ? '' : "<metadata><dc><title>Paper $id</title><description>$description</description></dc></metadata>")
                . '</record>';
        }
        return $xml . "<resumptionToken>$token</resumptionToken></ListRecords></OAI-PMH>";
    }

    /**
     * Titles in the library.
     *
     * @return string[]
     */
    private static function titles(): array {
        global $DB;
        return array_values($DB->get_records_menu(papers::TABLE, null, 'id', 'id, title'));
    }

    /**
     * Requests to libraries since the last call.
     *
     * @return array[] Parameters.
     */
    private function requests(): array {
        $requests = array_filter($this->mock->requests, fn(array $r): bool => str_starts_with($r['path'], '/oai'));
        $this->mock->requests = [];
        return array_column($requests, 'body');
    }

    /**
     * Run a queued task.
     *
     * @param string $class Task class.
     * @return string Its output.
     */
    private function run_task(string $class): string {
        ob_start();
        $this->runAdhocTasks($class);
        return ob_get_clean();
    }

    /**
     * Discovery fills the form for each preset.
     */
    public function test_discovery(): void {
        $epfl = presets::discover('epfl', '', true, '');
        $this->assertSame('Infoscience', $epfl->name);
        $this->assertSame(0, $epfl->enabled);
        $this->assertSame(['oai_openaire', 'col_20.500.14299_5'], [$epfl->config['format'], $epfl->config['set']]);
        $this->assertSame(['oai_openaire', 'oai_dc'], $epfl->config['formats']);
        $this->assertSame(0, $epfl->mapping['licensedonly']);
        $this->assertSame('transient', $epfl->config['deletions']);

        $eth = presets::discover('eth', '', true, 'library@example.org');
        $this->assertSame(['oai_dc', 'com_20.500.11850_20'], [$eth->config['format'], $eth->config['set']]);
        $this->assertSame('Working Papers/Reports', $eth->config['sets']['com_20.500.11850_20']);
        $this->assertSame(1, $eth->mapping['licensedonly']);
        $this->assertSame('library@example.org', $eth->config['contact']);
    }

    /**
     * A library outside the network needs the permission of the administrator.
     */
    public function test_remote_needs_permission(): void {
        try {
            presets::discover('other', 'https://8.8.8.8/oai', false, '');
            $this->fail('A remote address was used without permission.');
        } catch (server_exception $e) {
            $this->assertSame('error:endpointnotlocal', $e->errorcode);
            $this->assertStringContainsString('8.8.8.8 is not on this server or the local network', $e->detail);
        }
    }

    /**
     * An import follows the pages, skips papers without a description and shortens long lists of authors.
     */
    public function test_import_openaire(): void {
        global $DB;
        $id = $this->pai()->create_library();
        $this->requests();
        $connection = $this->pai()->import_library($id);

        $requests = $this->requests();
        $this->assertSame(['oai_openaire', 'col_20.500.14299_5'], [$requests[0]['metadataPrefix'], $requests[0]['set']]);
        $this->assertSame('oai_openaire////100', $requests[1]['resumptionToken']);
        $this->assertArrayNotHasKey('metadataPrefix', $requests[1]);
        $this->assertCount(2, $requests);
        $this->assertCount(3, self::titles());
        $this->assertStringContainsString('4 read, 3 kept, 0 removed. Left out: 1 without a description', $connection->laststatus);
        $this->assertGreaterThan(0, $connection->lastsync);
        $this->assertNull($connection->state['run']);

        $paper = $DB->get_record(papers::TABLE, ['identifierhash' => sha1('oai:infoscience.tind.io:117489')], '*', MUST_EXIST);
        $this->assertSame('Evaporation from a small water reservoir: Direct measurements and estimates', $paper->title);
        $this->assertStringStartsWith('Tanny, J.; Cohen, S.; ', $paper->authors);
        $this->assertEquals(2008, $paper->pubyear);
        $this->assertSame('https://hdl.handle.net/20.500.14299/18947', $paper->url);
        $this->assertStringEndsWith('/download', $paper->fileurl);
        $this->assertSame('', $paper->licence);
        $many = $DB->get_record(papers::TABLE, ['identifierhash' => sha1('oai:infoscience.epfl.ch:274721')], '*', MUST_EXIST);
        $this->assertStringEndsWith(' et al.', $many->authors);
        $this->assertSame(9, substr_count($many->authors, ';'));
    }

    /**
     * Where descriptions keep the licence of their paper, only those with an allowed licence are imported.
     */
    public function test_import_licences(): void {
        global $DB;
        $connection = $this->pai()->import_library($this->pai()->create_library('eth'));
        $this->assertCount(2, self::titles());
        $this->assertSame(['by'], $DB->get_fieldset_select(papers::TABLE, 'DISTINCT licence', '1 = 1'));
        $this->assertStringContainsString('2 because of the licence', $connection->laststatus);
        $paper = $DB->get_record(papers::TABLE, ['identifierhash' =>
            sha1('oai:www.research-collection.ethz.ch:20.500.11850/559655')], '*', MUST_EXIST);
        $this->assertStringStartsWith('Huang, Po-Wei; Flemisch, Bernd; ', $paper->authors);
        $this->assertStringNotContainsString('orcid', $paper->authors);
        $this->assertStringNotContainsString('ISSN', $paper->description);
        $this->assertSame('http://hdl.handle.net/20.500.11850/559655', $paper->url);

        // A longer list of licences is another selection, so everything is read again.
        $connection->mapping['licences'] = ['by', 'by-nc-sa', 'inc-nc'];
        connections::save($connection);
        $this->requests();
        $this->pai()->import_library($connection->id);
        $this->assertArrayNotHasKey('from', $this->requests()[0]);
        $this->assertCount(4, self::titles());

        // A shorter one removes papers again.
        $connection->mapping['licences'] = ['inc-nc'];
        connections::save($connection);
        $this->pai()->import_library($connection->id);
        $this->assertCount(1, self::titles());
    }

    /**
     * Later imports ask for changes only. They remove deleted papers and keep the ones that did not change.
     */
    public function test_incremental(): void {
        $id = $this->pai()->create_library();
        $this->mock->oai = [self::answer(['a', 'b', 'c'])];
        $this->pai()->import_library($id);
        $this->requests();

        $this->mock->oai = [self::answer(['-a', 'd'])];
        $connection = $this->pai()->import_library($id);
        // Two days before the date of the last answer.
        $this->assertSame('2026-12-21T10:00:00Z', $this->requests()[0]['from']);
        $this->assertSame(['Paper b', 'Paper c', 'Paper d'], self::titles());
        $this->assertStringContainsString('1 removed', $connection->laststatus);

        // Nothing new is not a problem.
        $connection = $this->pai()->import_library($id);
        $this->assertStringContainsString('Imported: 0 read', $connection->laststatus);
        $this->assertCount(3, self::titles());

        // This library forgets deletions, so it is read completely after three months.
        $state = $connection->state;
        $state['last']['full'] -= 91 * DAYSECS;
        connections::set_state($id, $state);
        $this->requests();
        $this->mock->oai = [self::answer(['b'], 'next'), self::answer(['d'])];
        $this->pai()->import_library($id);
        $this->assertArrayNotHasKey('from', $this->requests()[0]);
        $this->assertSame(['Paper b', 'Paper d'], self::titles());
    }

    /**
     * A repository that knows only days gets a day.
     */
    public function test_day_granularity(): void {
        $connection = connections::get($this->pai()->create_library());
        $connection->config['granularity'] = 'YYYY-MM-DD';
        $this->requests();
        (new client($connection))->records(gmmktime(12, 0, 0, 5, 6, 2026));
        $this->assertSame('2026-05-06', $this->requests()[0]['from']);
    }

    /**
     * A busy library is left alone for as long as it asks, and the import goes on at the same page.
     */
    public function test_busy(): void {
        $id = $this->pai()->create_library();
        $this->mock->oai = [self::answer(['a'], 'page2'), new Response(429, ['Retry-After' => '1800'])];
        harvest_library::queue($id);
        harvest_library::queue($id);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(harvest_library::class));
        $this->run_task(harvest_library::class);

        [$task] = array_values(\core\task\manager::get_adhoc_tasks(harvest_library::class));
        $this->assertEqualsWithDelta(time() + 1800, $task->get_next_run_time(), 5);
        $connection = connections::get($id);
        $this->assertStringContainsString('The library is busy', $connection->laststatus);
        $this->assertSame('page2', $connection->state['run']['token']);
        $this->assertSame(['Paper a'], self::titles());

        $this->requests();
        $this->mock->oai = [self::answer(['b'])];
        $this->pai()->import_library($id);
        $this->assertSame('page2', $this->requests()[0]['resumptionToken']);
        $this->assertSame(['Paper a', 'Paper b'], self::titles());
    }

    /**
     * The wait a library asks for has limits.
     */
    public function test_retry_after(): void {
        $this->assertSame(300, (new busy_exception(''))->delay);
        $this->assertSame(300, (new busy_exception('5'))->delay);
        $this->assertSame(DAYSECS, (new busy_exception('99999999'))->delay);
        $this->assertEqualsWithDelta(7200, (new busy_exception(gmdate('D, d M Y H:i:s \G\M\T', time() + 7200)))->delay, 2);
    }

    /**
     * After five problems in a row an import gives up for a day. Papers that are here stay.
     */
    public function test_gives_up(): void {
        $id = $this->pai()->create_library();
        $this->mock->oai = [self::answer(['a'])];
        $this->pai()->import_library($id);
        for ($try = 1; $try <= harvester::MAX_TRIES; $try++) {
            $this->mock->oai = [new Response(500)];
            $delay = (new harvester(connections::get($id)))->work(time() + 60, fn() => null);
            $this->assertSame($try < harvester::MAX_TRIES ? $try * 600 : null, $delay);
        }
        $connection = connections::get($id);
        $this->assertStringContainsString('Sync failed', $connection->laststatus);
        $connection->lastsync = 0;
        $this->assertFalse(harvester::is_due($connection));
        $connection->state['rest'] = time() - 1;
        $this->assertTrue(harvester::is_due($connection));
        $this->assertSame(['Paper a'], self::titles());
    }

    /**
     * When a library forgets where the import was, it starts from the first page and loses nothing.
     */
    public function test_lost_token(): void {
        $id = $this->pai()->create_library();
        $error = '<OAI-PMH xmlns="http://www.openarchives.org/OAI/2.0/"><error code="badResumptionToken">Expired</error></OAI-PMH>';
        $this->mock->oai = [self::answer(['a'], 'page2'), $error];
        (new harvester(connections::get($id)))->work(time() + 60, fn() => null);
        $this->requests();
        $this->mock->oai = [self::answer(['a'], 'page2'), self::answer(['b'])];
        $this->pai()->import_library($id);
        $this->assertArrayNotHasKey('resumptionToken', $this->requests()[0]);
        $this->assertSame(['Paper a', 'Paper b'], self::titles());
    }

    /**
     * Answers that are no OAI-PMH answers.
     *
     * @return array[]
     */
    public static function broken_provider(): array {
        return [
            'empty' => [''],
            'cut off' => ['<OAI-PMH><ListRecords><record>'],
            'web page' => ['<html><body>Maintenance</body></html>'],
            'entities' => ['<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]><OAI-PMH><responseDate>&a;</responseDate>'
                . '</OAI-PMH>'],
        ];
    }

    /**
     * Broken answers are refused.
     *
     * @dataProvider broken_provider
     * @param string $xml Answer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('broken_provider')]
    public function test_broken_answers(string $xml): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('not a valid OAI-PMH answer');
        parser::load($xml);
    }

    /**
     * Control characters, which XML forbids, and HTML in descriptions do no harm.
     */
    public function test_untidy_records(): void {
        $page = parser::page(parser::load(self::answer(['a'], '', "Water\x0B is &lt;sub&gt;2&lt;/sub&gt; and x &lt; y in a long "
            . 'enough text about lakes and ducks.')));
        $this->assertSame(
            'Water is 2 and x < y in a long enough text about lakes and ducks.',
            $page['records'][0]['description']
        );
    }

    /**
     * Licences in the ways repositories write them.
     */
    public function test_licence_codes(): void {
        $cases = [
            'by' => ['http://creativecommons.org/licenses/by/4.0/', 'Creative Commons Attribution 4.0 International', 'CC BY 4.0',
                'cc-by'],
            'by-nc-sa' => ['Creative Commons Attribution-NonCommercial-ShareAlike 4.0', 'CC BY-NC-SA'],
            'by-nc-nd' => ['Creative Commons Attribution- NonCommercial-NoDerivatives',
                'https://creativecommons.org/licenses/by-nc-nd/3.0/'],
            'cc0' => ['https://creativecommons.org/publicdomain/zero/1.0/', 'CC0 1.0'],
            'inc-nc' => ['http://rightsstatements.org/page/InC-NC/1.0/', 'In Copyright - Non-Commercial Use Permitted'],
            '' => ['open access', 'info:eu-repo/semantics/openAccess', '', 'All rights reserved', 'CC licence'],
        ];
        foreach ($cases as $code => $statements) {
            foreach ($statements as $statement) {
                $this->assertSame($code, licences::code([$statement]), $statement);
            }
        }
        $this->assertSame('', licences::code(['CC BY 4.0', 'CC BY-NC 4.0']));
        $this->assertSame('No licence stated', licences::label(''));
    }

    /**
     * Topics, years and languages.
     */
    public function test_selection(): void {
        $record = ['title' => 'Ducks on lakes', 'description' => 'How they swim.', 'subjects' => 'Biology', 'year' => 2020,
            'language' => 'en', 'licence' => ''];
        $reason = fn(array $rules): string => (new selection($rules))->reason($record);
        $this->assertSame('', $reason(['topics' => 'robots, DUCKS', 'yearfrom' => 2020, 'yearto' => 2020,
            'languages' => 'de, eng']));
        $this->assertSame(selection::OTHER, $reason(['topics' => 'robots']));
        $this->assertSame(selection::OTHER, $reason(['yearfrom' => 2021]));
        $this->assertSame(selection::OTHER, $reason(['yearto' => 2019]));
        $this->assertSame(selection::OTHER, $reason(['languages' => 'fr']));
        $this->assertSame(selection::LICENCE, $reason(['licensedonly' => 1, 'licences' => ['by']]));
    }

    /**
     * A preview reads one page and stores nothing.
     */
    public function test_preview(): void {
        $connection = connections::get($this->pai()->create_library('eth'));
        $this->requests();
        $preview = preview::read($connection);
        $this->assertCount(1, $this->requests());
        $this->assertSame([5, 2, 1, 1], [$preview['total'], $preview['read'], $preview['kept'], $preview['licence']]);
        $this->assertFalse($preview['toolarge']);
        $this->assertSame('CC BY', $preview['samples'][0]['licence']);
        $this->assertSame([], self::titles());

        $this->mock->oai = [str_replace(
            '<resumptionToken>',
            '<resumptionToken completeListSize="119793">',
            self::answer(['a'], 'next')
        )];
        $this->assertTrue(preview::read($connection)['toolarge']);
    }

    /**
     * Only approved papers answer, only in their course, with title, year and link.
     */
    public function test_approval(): void {
        global $DB;
        [$course, , $teacher] = $this->course_with_page();
        $other = $this->getDataGenerator()->create_course();
        $id = $this->pai()->create_library();
        $this->pai()->import_library($id);
        (new indexer())->index_course($course);
        $this->assertSame(0, $DB->count_records('local_privateai_chunks', ['sourcetype' => 'paper']));

        $found = papers::search((int)$course->id, 'reservoir EVAPORATION', false);
        $this->assertSame(1, $found['total']);
        $paper = reset($found['papers']);
        $this->assertNull($paper->useid);
        $this->setUser($teacher);
        $sink = $this->redirectEvents();
        papers::approve((int)$course->id, (int)$paper->id);
        papers::approve((int)$course->id, (int)$paper->id);
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof event\course_papers_changed);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertSame(1, papers::count_approved((int)$course->id));
        $this->run_task(reindex_item::class);

        $chunk = $DB->get_record('local_privateai_chunks', ['sourcetype' => 'paper', 'chunkindex' => 0], '*', MUST_EXIST);
        $this->assertEquals($course->id, $chunk->courseid);
        $this->assertStringEndsWith('estimates (2008) – description only', $chunk->sourcelabel);
        $this->assertSame('https://hdl.handle.net/20.500.14299/18947', $chunk->sourceurl);
        $this->assertStringContainsString('No licence stated', $chunk->chunktext);
        $this->assertSame([], iterator_to_array(papers::documents((int)$other->id)));
        $this->assertSame(1, papers::search((int)$course->id, '', true)['total']);
        $this->assertSame(3, papers::search((int)$course->id, '', false)['total']);

        // Reading the whole course again keeps the paper.
        (new indexer())->index_course($course);
        $this->assertTrue($DB->record_exists('local_privateai_chunks', ['sourcetype' => 'paper']));

        papers::withdraw((int)$course->id, (int)$paper->id);
        $this->assertFalse($DB->record_exists('local_privateai_chunks', ['sourcetype' => 'paper']));
        $this->assertSame(0, papers::count_approved((int)$course->id));
    }

    /**
     * A paper that changes, or disappears with its library, is read again or forgotten.
     */
    public function test_changes_reach_the_index(): void {
        global $DB;
        [$course] = $this->course_with_page();
        $id = $this->pai()->create_library();
        $this->mock->oai = [self::answer(['a'])];
        $this->pai()->import_library($id);
        $paperid = (int)$DB->get_field(papers::TABLE, 'id', []);
        papers::approve((int)$course->id, $paperid);
        $this->run_task(reindex_item::class);

        $this->mock->oai = [self::answer(['a'], '', 'The new description says that swans are on the lake as well, all year.')];
        $this->pai()->import_library($id);
        $this->run_task(reindex_item::class);
        $text = $DB->get_field('local_privateai_chunks', 'chunktext', ['sourcetype' => 'paper']);
        $this->assertStringContainsString('swans', $text);

        // Switched off: approvals stay, answers stop.
        $connection = connections::get($id);
        $connection->enabled = 0;
        connections::save($connection);
        // What a run did not see is recognised by its age in seconds.
        $DB->set_field('local_privateai_chunks', 'timemodified', time() - 60, []);
        $this->run_task(reindex_item::class);
        $this->assertFalse($DB->record_exists('local_privateai_chunks', ['sourcetype' => 'paper']));
        $this->assertFalse(papers::is_available());
        $connection->enabled = 1;
        connections::save($connection);
        $this->run_task(reindex_item::class);
        $this->assertTrue($DB->record_exists('local_privateai_chunks', ['sourcetype' => 'paper']));

        connections::delete($id);
        $this->assertFalse($DB->record_exists('local_privateai_chunks', ['sourcetype' => 'paper']));
        $this->assertSame([0, 0], [$DB->count_records(papers::TABLE), $DB->count_records(papers::USES)]);
    }

    /**
     * The full text is read only for approved papers with an allowed licence, when the administrator wants it.
     */
    public function test_full_text(): void {
        global $DB;
        [$course] = $this->course_with_page();
        $xml = file_get_contents(__DIR__ . '/fixtures/oai/openaire_records1.xml');
        $licensed = preg_replace('~<file ~', '<licenseCondition uri="https://creativecommons.org/licenses/by/4.0/">CC BY'
            . '</licenseCondition><file ', preg_replace('~<resumptionToken.*?</resumptionToken>~', '', $xml), 1);
        $id = $this->pai()->create_library();
        $this->mock->oai = [$licensed];
        $this->pai()->import_library($id);
        papers::approve((int)$course->id, (int)$DB->get_field(papers::TABLE, 'id', []));
        $this->assertSame([], papers::without_text());

        $connection = connections::get($id);
        $connection->mapping['papertext'] = 1;
        connections::save($connection);
        $this->assertCount(1, papers::without_text());
        fetch_papers::queue();
        $this->requests();
        $this->run_task(fetch_papers::class);
        $this->assertStringEndsWith('/download', $this->requests()[0]['url']);
        $this->run_task(reindex_item::class);
        $chunks = $DB->get_records('local_privateai_chunks', ['sourcetype' => 'paper'], 'chunkindex');
        $this->assertStringContainsString('Ducks swim', end($chunks)->chunktext);
        $this->assertStringEndsWith('(2008)', end($chunks)->sourcelabel);

        // Without the licence, the text does not answer any more.
        $connection->mapping['licences'] = ['cc0'];
        connections::save($connection);
        (new indexer())->index_course($course);
        $chunks = $DB->get_records('local_privateai_chunks', ['sourcetype' => 'paper'], 'chunkindex');
        $this->assertStringNotContainsString('Ducks swim', end($chunks)->chunktext);
    }

    /**
     * Files come from the server of the library, over at most three redirects, and have to be PDF files.
     */
    public function test_file_download(): void {
        $client = new client(connections::get($this->pai()->create_library()));
        $url = 'https://infoscience.epfl.ch/bitstreams/1/download';
        $this->mock->oai = [new Response(302, ['Location' => 'https://files.example.org/1']), new Response(200, [], '%PDF-1.4')];
        $this->requests();
        $this->assertSame('%PDF-1.4', $client->file($url, 100));
        $this->assertSame([$url, 'https://files.example.org/1'], array_column($this->requests(), 'url'));

        $refused = [
            'elsewhere' => ['https://example.org/1', []],
            'no pdf' => [$url, [new Response(200, [], '<html>')]],
            'too large' => [$url, [new Response(200, [], '%PDF-1.4' . str_repeat('x', 100))]],
            'endless' => [$url, array_fill(0, 5, new Response(302, ['Location' => '/again']))],
        ];
        foreach ($refused as $name => [$address, $answers]) {
            $this->mock->oai = $answers;
            try {
                $client->file($address, 100);
                $this->fail($name);
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error:libraryfile', 'error:sourcehttp'], $name);
            }
        }
    }

    /**
     * The regular sync queues libraries that are due. A new index does not ask them.
     */
    public function test_schedule(): void {
        $id = $this->pai()->create_library();
        $this->requests();
        (new sync_sources())->execute();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(harvest_library::class));
        $this->assertSame([], $this->requests());
        $this->run_task(harvest_library::class);
        $this->assertCount(3, self::titles());
        (new sync_sources())->execute();
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(harvest_library::class));

        $this->requests();
        $stats = (new source\connection_source(connections::get($id)))->sync();
        $this->assertSame(0, $stats['records']);
        $this->assertSame([], $this->requests());
    }

    /**
     * Deleting a course or a person leaves nothing behind.
     */
    public function test_cleanup(): void {
        global $DB;
        // Our observers wait for the end of a transaction, and databases with rollback put one around each test.
        $this->preventResetByRollback();
        [$course, , $teacher] = $this->course_with_page();
        $this->pai()->import_library($this->pai()->create_library());
        $this->setUser($teacher);
        papers::approve((int)$course->id, (int)array_key_first(papers::search((int)$course->id, '', false)['papers']));
        $this->setAdminUser();
        delete_user($teacher);
        $this->assertEquals(0, $DB->get_field(papers::USES, 'usermodified', []));
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records(papers::USES));
    }
}
