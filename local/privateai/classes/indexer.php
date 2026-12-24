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

use local_privateai\local\connections;
use local_privateai\local\scrubber;
use local_privateai\source\document;
use local_privateai\source\registry;
use local_privateai\store\store_interface;

/**
 * Turns course content into embedded chunks.
 *
 * Text is split into chunks of about 600 characters on paragraph and sentence boundaries, with a small overlap so
 * an answer split across a boundary is still found. Each chunk is identified by a SHA-1 of the embedding model and
 * its text: a source whose hashes did not change is only touched, and a chunk whose text already exists anywhere in
 * the index reuses the stored vector, so unchanged content never costs an embed call.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class indexer {
    /** @var int Target chunk size in characters. */
    public const CHUNK_SIZE = 600;

    /** @var int Overlap between chunks in characters. */
    public const OVERLAP = 100;

    /** @var int Texts sent per embed call. */
    private const EMBED_BATCH = 16;

    /** @var store_interface Store. */
    private store_interface $store;

    /** @var backend\backend_interface Embedding backend. */
    private backend\backend_interface $client;

    /** @var string Embedding model. Kept for the life of the object, so a run never mixes models. */
    private string $model;

    /** @var array Counters for the current run. */
    private array $stats = ['documents' => 0, 'chunks' => 0, 'embedded' => 0, 'unchanged' => 0, 'deleted' => 0, 'errors' => 0];

    /** @var array Scrubber by course, null where texts are sent as they are. */
    private array $scrubbers = [];

    /**
     * Constructor.
     *
     * @param store_interface|null $store Store, defaults to the configured store.
     * @param backend\backend_interface|null $client Embedding backend, defaults to the site route for embeddings.
     * @param string $model Embedding model, defaults to the model of the backend.
     */
    public function __construct(
        ?store_interface $store = null,
        ?backend\backend_interface $client = null,
        string $model = ''
    ) {
        $this->store = $store ?? db_manager::get_store();
        $this->client = $client ?? backend\factory::for_purpose('embed');
        $this->model = $model ?: ($this->client->get_model('embed') ?: config::embed_model());
    }

    /**
     * The store this indexer writes to.
     *
     * @return store_interface
     */
    public function get_store(): store_interface {
        return $this->store;
    }

    /**
     * Counters collected since construction.
     *
     * @return array
     */
    public function get_stats(): array {
        return $this->stats;
    }

    /**
     * Make sure the embedding model and the store answer.
     *
     * @throws \Throwable When one of them does not.
     */
    public function check(): void {
        $this->client->embed(['Moodle'], $this->model);
        $this->store->is_empty();
    }

    /**
     * Split text into overlapping chunks on natural boundaries.
     *
     * @param string $text Text.
     * @param int $size Target size.
     * @param int $overlap Overlap.
     * @return string[]
     */
    public static function chunk_text(string $text, int $size = self::CHUNK_SIZE, int $overlap = self::OVERLAP): array {
        $text = trim(preg_replace("/[ \t]+/u", ' ', $text) ?? $text);
        if ($text === '') {
            return [];
        }
        if (\core_text::strlen($text) <= $size) {
            return [$text];
        }
        // Sentences (or lines), then greedy packing.
        $pieces = preg_split('/(?<=[.!?。！？])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
        $units = [];
        foreach ($pieces as $piece) {
            $piece = trim($piece);
            // Hard-wrap very long sentences, such as tables flattened to one line.
            while (\core_text::strlen($piece) > $size) {
                $units[] = \core_text::substr($piece, 0, $size);
                $piece = \core_text::substr($piece, $size - $overlap);
            }
            if ($piece !== '') {
                $units[] = $piece;
            }
        }
        $chunks = [];
        $current = '';
        foreach ($units as $unit) {
            if ($current !== '' && \core_text::strlen($current) + 1 + \core_text::strlen($unit) > $size) {
                $chunks[] = $current;
                $tail = \core_text::substr($current, max(0, \core_text::strlen($current) - $overlap));
                // Start the overlap at a word boundary.
                $space = \core_text::strpos($tail, ' ');
                $current = ($space !== false ? \core_text::substr($tail, $space + 1) : $tail) . ' ' . $unit;
            } else {
                $current = $current === '' ? $unit : $current . ' ' . $unit;
            }
        }
        if (trim($current) !== '') {
            $chunks[] = $current;
        }
        return $chunks;
    }

    /**
     * Index a whole course and remove entries for content that no longer exists.
     *
     * @param \stdClass $course Course record.
     * @param callable|null $log Called with progress lines.
     * @return array Counters.
     */
    public function index_course(\stdClass $course, ?callable $log = null): array {
        $start = time();
        foreach (registry::get_enabled() as $provider) {
            foreach ($this->safe_iterate(fn() => $provider->get_course_documents($course), $log) as $document) {
                $this->index_document($document, $start, $log);
            }
        }
        $modinfo = get_fast_modinfo($course, -1);
        foreach ($modinfo->get_cms() as $cm) {
            $this->index_cm_info($cm, $start, $log);
        }
        $this->stats['deleted'] += $this->store->delete_stale((int)$course->id, $start, null, connections::synced_types());
        return $this->stats;
    }

    /**
     * Index course level content only (course summary, sections, grade summaries).
     *
     * @param \stdClass $course Course record.
     * @return array Counters.
     */
    public function index_course_level(\stdClass $course): array {
        $start = time();
        foreach (registry::get_enabled() as $provider) {
            // Providers for activities can have course level content too.
            foreach ($this->safe_iterate(fn() => $provider->get_course_documents($course), null) as $document) {
                $this->index_document($document, $start, null);
            }
        }
        $this->stats['deleted'] += $this->store->delete_stale((int)$course->id, $start, 0, connections::synced_types());
        return $this->stats;
    }

    /**
     * Index one course module and remove its stale entries.
     *
     * @param int $cmid Course module id.
     * @return array Counters.
     */
    public function index_cm(int $cmid): array {
        global $DB;
        $courseid = (int)$DB->get_field('course_modules', 'course', ['id' => $cmid]);
        if (!$courseid) {
            $this->stats['deleted'] += $this->store->delete_where(['cmid' => $cmid]);
            return $this->stats;
        }
        $modinfo = get_fast_modinfo($courseid, -1);
        $cm = $modinfo->get_cms()[$cmid] ?? null;
        $start = time();
        if ($cm) {
            $this->index_cm_info($cm, $start, null);
        }
        $this->stats['deleted'] += $this->store->delete_stale($courseid, $start, $cmid);
        return $this->stats;
    }

    /**
     * Index a course module object.
     *
     * @param \cm_info $cm Course module.
     * @param int $start Run start time stamp.
     * @param callable|null $log Logger.
     */
    private function index_cm_info(\cm_info $cm, int $start, ?callable $log): void {
        if (!empty($cm->deletioninprogress)) {
            return;
        }
        // Teachers can keep an activity out of the knowledge base.
        if (!\local_privateai\local\context_settings::resolve($cm->context)['includeinindex']) {
            return;
        }
        $hidden = !$cm->visible || !$cm->get_section_info()->visible;
        if ($hidden && !config::source_enabled('hidden')) {
            return;
        }
        foreach (registry::for_module($cm->modname) as $provider) {
            foreach ($this->safe_iterate(fn() => $provider->get_cm_documents($cm, $hidden), $log) as $document) {
                $this->index_document($document, $start, $log);
            }
        }
    }

    /**
     * Iterate a provider's documents without letting one broken provider stop the run.
     *
     * @param callable $factory Returns the iterable.
     * @param callable|null $log Logger.
     * @return \Generator
     */
    private function safe_iterate(callable $factory, ?callable $log): \Generator {
        try {
            foreach ($factory() as $document) {
                if ($document instanceof document) {
                    yield $document;
                }
            }
        } catch (\Throwable $e) {
            $this->stats['errors']++;
            if ($log) {
                $log('  ' . get_string('index:providerfailed', 'local_privateai', server_exception::detail_of($e)));
            }
            debugging('local_privateai: provider failed: ' . server_exception::detail_of($e), DEBUG_DEVELOPER);
        }
    }

    /**
     * What the search model reads of each passage: the label and the text, without personal details when the model runs
     * outside the network of the site. The passages stored in Moodle keep the full text.
     *
     * @param document $document Document.
     * @param string[] $texts Passages.
     * @return string[]
     */
    private function inputs(document $document, array $texts): array {
        $courseid = (int)$document->courseid;
        if (!array_key_exists($courseid, $this->scrubbers)) {
            $context = $courseid ? \context_course::instance($courseid, IGNORE_MISSING) : false;
            // Only the course in progress is kept: the names of a large course take memory.
            $this->scrubbers = [$courseid => scrubber::for_vectors($this->client, 0, $context ?: null)];
        }
        $scrubber = $this->scrubbers[$courseid];
        return array_map(static function (string $text) use ($document, $scrubber): string {
            $input = $document->label . "\n" . $text;
            return $scrubber ? $scrubber->mask($input) : $input;
        }, $texts);
    }

    /**
     * Index a single document.
     *
     * @param document $document Document.
     * @param int $time Time stamp for the stored chunks.
     * @param callable|null $log Logger.
     * @return bool True when the document changed.
     */
    public function index_document(document $document, int $time, ?callable $log = null): bool {
        $this->stats['documents']++;
        $texts = self::chunk_text($document->text);
        $inputs = $this->inputs($document, $texts);
        // A passage that is sent without its personal details gets a hash of its own, so vectors made before the filter
        // covered them, or before a person joined the course, are made again.
        $hashes = array_map(fn($t, $input) => sha1($this->model . "\n" . $document->label . "\n" . $t
            . ($input === $document->label . "\n" . $t ? '' : "\n" . $input)), $texts, $inputs);

        if ($hashes === $this->store->get_source_hashes($document->sourcetype, $document->sourceid)) {
            $this->store->touch_source($document, $time);
            $this->stats['unchanged']++;
            return false;
        }

        $known = $this->store->get_embeddings_for_hashes($hashes);
        $missing = [];
        foreach ($hashes as $i => $hash) {
            if (!isset($known[$hash])) {
                $missing[$i] = $inputs[$i];
            }
        }
        foreach (array_chunk($missing, self::EMBED_BATCH, true) as $batch) {
            $vectors = $this->client->embed(array_values($batch), $this->model);
            foreach (array_keys($batch) as $n => $i) {
                $known[$hashes[$i]] = $vectors[$n];
            }
            $this->stats['embedded'] += count($batch);
        }

        $chunks = [];
        $label = \core_text::substr($document->label, 0, 255);
        foreach ($texts as $i => $text) {
            $chunks[] = (object)[
                'courseid' => $document->courseid,
                'cmid' => $document->cmid,
                'userid' => $document->userid,
                'groupid' => $document->groupid,
                'sourcetype' => $document->sourcetype,
                'sourceid' => $document->sourceid,
                'chunkindex' => $i,
                'isprivate' => $document->isprivate ? 1 : 0,
                'contenthash' => $hashes[$i],
                'sourcelabel' => $label,
                'sourceurl' => $document->url,
                'chunktext' => $text,
                'embedding' => $known[$hashes[$i]],
                'timemodified' => $time,
            ];
        }
        $this->store->replace_source($document->sourcetype, $document->sourceid, $chunks);
        $this->stats['chunks'] += count($chunks);
        if ($log) {
            $log('  ' . $document->sourcetype . ' ' . $document->sourceid . ': ' . count($chunks));
        }
        return true;
    }
}
