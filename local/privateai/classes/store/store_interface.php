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

namespace local_privateai\store;

use local_privateai\source\document;

/**
 * Contract for chunk storage backends.
 *
 * A chunk is a stdClass with the fields of the local_privateai_chunks table. On write, "embedding" holds a float
 * array. Search results carry the chunk fields (without the embedding) plus a "score" field.
 *
 * A store object works on one generation, that is one build of the index. Only deletions by course, module, person or
 * source reach every generation, so nothing that was removed comes back when a new build takes over.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface store_interface {
    /**
     * Backend name for diagnostics.
     *
     * @return string
     */
    public function get_name(): string;

    /**
     * Content hashes stored for a source, in chunk order.
     *
     * @param string $sourcetype Source type.
     * @param int $sourceid Source id.
     * @return string[]
     */
    public function get_source_hashes(string $sourcetype, int $sourceid): array;

    /**
     * Stored embeddings for content hashes, so unchanged text is never embedded twice.
     *
     * @param string[] $hashes Content hashes.
     * @return array<string, float[]> Embedding per hash found.
     */
    public function get_embeddings_for_hashes(array $hashes): array;

    /**
     * Replace every chunk of a source in one transaction.
     *
     * @param string $sourcetype Source type.
     * @param int $sourceid Source id.
     * @param \stdClass[] $chunks New chunks.
     */
    public function replace_source(string $sourcetype, int $sourceid, array $chunks): void;

    /**
     * Update the time stamp of an unchanged source so stale-entry cleanup keeps it, and who may read it: that can change
     * while the text stays the same.
     *
     * @param document $document Document.
     * @param int $time Time stamp.
     */
    public function touch_source(document $document, int $time): void;

    /**
     * Delete chunks matching all given conditions, in every generation.
     *
     * @param array $conditions Any of courseid, cmid, userid, sourcetype, sourceid.
     * @return int Number of deleted chunks.
     */
    public function delete_where(array $conditions): int;

    /**
     * Delete chunks of a course not refreshed since a time stamp.
     *
     * @param int $courseid Course id.
     * @param int $before Time stamp.
     * @param int|null $cmid Limit to one course module.
     * @param string[] $keep Source types that stay, because something else refreshes them.
     * @return int Number of deleted chunks.
     */
    public function delete_stale(int $courseid, int $before, ?int $cmid = null, array $keep = []): int;

    /**
     * Delete chunks of a source type not refreshed since a time stamp (external knowledge sources).
     *
     * @param string $sourcetype Source type.
     * @param int $before Time stamp.
     * @return int Number of deleted chunks.
     */
    public function delete_stale_type(string $sourcetype, int $before): int;

    /**
     * Delete every chunk of a course that is linked to a person (privacy requests), in every generation.
     *
     * @param int $courseid Course id.
     * @return int Number of deleted chunks.
     */
    public function delete_user_linked(int $courseid): int;

    /**
     * Hybrid search with reciprocal rank fusion of vector and keyword ranks.
     *
     * @param float[] $vector Query embedding.
     * @param string $text Query text for keyword ranking.
     * @param int[] $courseids Courses to search; an empty list returns nothing.
     * @param int $cmid Limit to a course module, 0 for none.
     * @param int $limit Maximum results.
     * @return \stdClass[] Chunks ordered by score.
     */
    public function search(array $vector, string $text, array $courseids, int $cmid, int $limit): array;

    /**
     * Chunk counts per source type.
     *
     * @return array<string, int>
     */
    public function count_by_sourcetype(): array;

    /**
     * Chunks linked to a user, for privacy export.
     *
     * @param int $userid User id.
     * @return \stdClass[]
     */
    public function get_user_chunks(int $userid): array;

    /**
     * People with chunks linked to them in a course, for privacy requests.
     *
     * @param int $courseid Course.
     * @return int[] User ids.
     */
    public function get_linked_users(int $courseid): array;

    /**
     * Newest change of the indexed content of each course that has any.
     *
     * @param int[] $courseids Courses, at most a few hundred.
     * @return int[] Time of the newest chunk by course id; courses without chunks are left out.
     */
    public function course_index_times(array $courseids): array;

    /**
     * Which of the given sources have chunks.
     *
     * @param string $sourcetype Source type.
     * @param int[] $sourceids Source ids, at most a few hundred.
     * @return int[] Ids that have chunks.
     */
    public function indexed_sources(string $sourcetype, array $sourceids): array;

    /**
     * Chunks of a source in their order, without embeddings.
     *
     * @param string $sourcetype Source type.
     * @param int $sourceid Source id.
     * @return \stdClass[]
     */
    public function get_source_chunks(string $sourcetype, int $sourceid): array;

    /**
     * Whether this generation holds no chunks.
     *
     * @return bool
     */
    public function is_empty(): bool;

    /**
     * Delete whole generations.
     *
     * @param int[] $keep Generations that stay.
     */
    public function drop_generations_except(array $keep): void;
}
