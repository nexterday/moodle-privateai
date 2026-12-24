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

use local_privateai\local\context_settings;
use local_privateai\local\release;
use local_privateai\local\scrubber;
use local_privateai\local\teacher_questions;
use local_privateai\local\tracer;
use local_privateai\store\store_interface;

/**
 * Finds the course content relevant to a question, limited to what the asking user may see.
 *
 * Access is enforced in three layers: the search only runs in courses the user is actively enrolled in (or the one
 * course they are viewing, if they can access it) and has local/privateai:use in; every hit in a course module is
 * checked against the user's modinfo (hidden, restricted and not-yet-available modules drop out); and group and
 * private entries are checked against group membership, ownership and local/privateai:readprivate.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class context_collector {
    /** @var store_interface Store. */
    private store_interface $store;

    /** @var backend\backend_interface Embedding backend. */
    private backend\backend_interface $client;

    /**
     * Constructor.
     *
     * @param store_interface|null $store Store.
     * @param backend\backend_interface|null $client Embedding backend, defaults to the site route for embeddings.
     */
    public function __construct(?store_interface $store = null, ?backend\backend_interface $client = null) {
        $this->store = $store ?? db_manager::get_store();
        $this->client = $client ?? backend\factory::for_purpose('embed');
    }

    /**
     * Courses a user may search across.
     *
     * @param int $userid User id.
     * @return int[]
     */
    public static function get_accessible_course_ids(int $userid): array {
        $cache = \cache::make('local_privateai', 'accesscourses');
        $cached = $cache->get($userid);
        if (is_array($cached)) {
            return $cached;
        }
        $ids = [];
        foreach (enrol_get_users_courses($userid, true, 'id, visible') as $course) {
            $context = \context_course::instance((int)$course->id);
            if (!$course->visible && !has_capability('moodle/course:viewhiddencourses', $context, $userid)) {
                continue;
            }
            if (has_capability('local/privateai:use', $context, $userid)) {
                $ids[] = (int)$course->id;
            }
        }
        $cache->set($userid, $ids);
        return $ids;
    }

    /**
     * Courses to search for a request.
     *
     * @param int $userid User id.
     * @param int $courseid Course scope, 0 for all of the user's courses.
     * @return int[]
     * @throws \moodle_exception When the user may not use the assistant in the course.
     */
    public static function resolve_scope(int $userid, int $courseid): array {
        // The site course holds site-wide knowledge from external sources, open to every user of the assistant.
        if ($courseid === (int)SITEID) {
            return config::get('globalknowledge', 1) ? [(int)SITEID] : [];
        }
        if ($courseid) {
            $course = get_course($courseid);
            $context = \context_course::instance($courseid);
            if (!can_access_course($course, $userid, '', true)) {
                throw new \moodle_exception('error:nocourseaccess', 'local_privateai');
            }
            require_capability('local/privateai:use', $context, $userid);
            return [$courseid];
        }
        // A course that switched the assistant off, or is outside its time window, is no part of "all my courses".
        return array_values(array_filter(self::get_accessible_course_ids($userid), static fn(int $id): bool
            => context_settings::is_available(\context_course::instance($id), 'chat')));
    }

    /**
     * Embed a query, with caching.
     *
     * @param string $query Query text.
     * @return float[]
     */
    public function embed_query(string $query): array {
        $cache = \cache::make('local_privateai', 'queryembeddings');
        $key = sha1(($this->client->get_model('embed') ?: config::embed_model()) . "\n" . $query);
        $vector = $cache->get($key);
        if (!is_array($vector)) {
            $vector = $this->client->embed([$query])[0];
            $cache->set($key, $vector);
        }
        return $vector;
    }

    /**
     * Search and filter.
     *
     * @param string $query Question.
     * @param int $userid User id.
     * @param int $courseid Course scope, 0 for all of the user's courses.
     * @param int $cmid Course module scope, 0 for none.
     * @param int|null $limit Number of chunks, defaults to the setting.
     * @return \stdClass[] Chunks the user may see, best first.
     */
    public function collect(string $query, int $userid, int $courseid = 0, int $cmid = 0, ?int $limit = null): array {
        $limit = $limit ?? config::context_chunks();
        $courseids = self::resolve_scope($userid, $courseid);
        if (!$courseids) {
            return [];
        }
        $context = $courseid ? \context_course::instance($courseid) : null;
        $scrubber = scrubber::for_vectors($this->client, $userid, $context);
        // The search for words runs in the database of the site and keeps the full question.
        $vector = $this->embed_query($scrubber ? $scrubber->mask($query) : $query);
        // Over-fetch so access filtering still leaves enough results.
        $hits = $this->store->search($vector, $query, $courseids, $cmid, $limit * 3);
        $visible = $this->filter_visible($hits, $userid);
        $chunks = array_slice($visible, 0, $limit);
        tracer::note(['found' => count($hits), 'allowed' => count($visible), 'used' => count($chunks)]);
        return $chunks;
    }

    /**
     * Remove chunks the user may not see and add absolute URLs.
     *
     * @param \stdClass[] $chunks Chunks.
     * @param int $userid User id.
     * @return \stdClass[]
     */
    public function filter_visible(array $chunks, int $userid): array {
        $result = [];
        $modinfos = [];
        $answers = [];
        foreach ($chunks as $chunk) {
            $courseid = (int)$chunk->courseid;
            try {
                $modinfos[$courseid] ??= get_fast_modinfo($courseid, $userid);
            } catch (\Throwable $e) {
                // The course was deleted after indexing.
                continue;
            }
            $modinfo = $modinfos[$courseid];
            $context = \context_course::instance($courseid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            if ((int)$chunk->isprivate === 1 && !self::may_read_private($chunk, $context, $userid)) {
                continue;
            }
            if ($chunk->sourcetype === teacher_questions::SOURCE) {
                // An answer can be withdrawn, end or belong to a group. The index may not know yet.
                $answers[$courseid] ??= teacher_questions::visible($courseid, $userid);
                if (!isset($answers[$courseid][(int)$chunk->sourceid])) {
                    continue;
                }
            }
            if ((int)$chunk->cmid > 0) {
                $cm = $modinfo->get_cms()[(int)$chunk->cmid] ?? null;
                if (!$cm || !$cm->uservisible || !context_settings::is_available($cm->context)) {
                    continue;
                }
                if (!release::is_open($chunk, $cm, $userid)) {
                    continue;
                }
                if (
                    (int)$chunk->groupid > 0 && groups_get_activity_groupmode($cm) == SEPARATEGROUPS
                        && !has_capability('moodle/site:accessallgroups', $cm->context, $userid)
                        && !groups_is_member((int)$chunk->groupid, $userid)
                ) {
                    continue;
                }
            }
            $chunk->url = $chunk->sourceurl ? (new \moodle_url((string)$chunk->sourceurl))->out(false) : '';
            $result[] = $chunk;
        }
        return $result;
    }

    /**
     * Whether a person may read a passage that is not for everybody in the course.
     *
     * @param \stdClass $chunk Chunk.
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    private static function may_read_private(\stdClass $chunk, \context_course $context, int $userid): bool {
        $owner = (int)$chunk->userid;
        if ($owner === $userid) {
            return $chunk->sourcetype !== 'grades' || self::may_read_own_grades($context, $userid);
        }
        if (!has_capability('local/privateai:readprivate', $context, $userid)) {
            return false;
        }
        if ($chunk->sourcetype !== 'grades') {
            return true;
        }
        $course = get_course((int)$context->instanceid);
        if (!has_capability('moodle/grade:viewall', $context, $userid)) {
            return false;
        }
        return groups_get_course_groupmode($course) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $context, $userid)
            || array_intersect_key(
                groups_get_all_groups($course->id, $userid, 0, 'g.id', false, true),
                groups_get_all_groups($course->id, $owner, 0, 'g.id', false, true)
            );
    }

    /**
     * Whether learners may read the summary of their own grades now. A grade can be hidden after the summary was written.
     *
     * @param \context_course $context Course.
     * @param int $userid Learner.
     * @return bool
     */
    private static function may_read_own_grades(\context_course $context, int $userid): bool {
        $courseid = (int)$context->instanceid;
        return get_course($courseid)->showgrades
            && has_capability('moodle/grade:view', $context, $userid)
            && (has_capability('moodle/grade:viewhidden', $context, $userid)
                || !local\grade_breakdown::has_hidden_part($courseid, $userid));
    }
}
