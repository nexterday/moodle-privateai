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

namespace local_privateai\local;

use local_privateai\assistant;
use local_privateai\config;
use local_privateai\context_collector;
use local_privateai\db_manager;
use local_privateai\local\desk\question_facts;

/**
 * The passages behind an answer: what an answer names as its sources, and reading one of them again.
 *
 * A passage is found by its source and a hash of its text. The hash in the index does not fit, because it changes with the
 * search model. Access is checked again each time, so nobody reads what they lost access to since the answer.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class passages {
    /** @var string The passage is unchanged. */
    public const OK = 'ok';

    /** @var string The source is there, but no longer holds this text. */
    public const CHANGED = 'changed';

    /** @var string The source was removed, or the user may not see it. */
    public const GONE = 'gone';

    /** @var int Number of the entry for live data of the user, which is no passage. */
    public const OWN_DATA = 0;

    /**
     * Numbered source list for an answer.
     *
     * @param \stdClass[] $chunks Chunks in prompt order.
     * @return array[] Keys: index, label, url, and for passages also type, id and hash.
     */
    public static function describe(array $chunks): array {
        $sources = [];
        foreach (array_values($chunks) as $i => $chunk) {
            $source = ['index' => $i + 1, 'label' => (string)$chunk->sourcelabel, 'url' => (string)($chunk->url ?? '')];
            $sources[] = $chunk->sourcetype === question_facts::TYPE ? $source : $source + ['type' => (string)$chunk->sourcetype,
                'id' => (int)$chunk->sourceid, 'hash' => sha1((string)$chunk->chunktext)];
        }
        return $sources;
    }

    /**
     * Entries for an answer that rests on live data of the user, such as deadlines.
     *
     * @param array[] $links Places in Moodle the data comes from: label and url.
     * @return array[]
     */
    public static function own_data(array $links = []): array {
        $links = $links ?: [['label' => get_string('passage:owndata', 'local_privateai'), 'url' => '']];
        return array_map(static fn(array $link): array => ['index' => self::OWN_DATA] + $link, array_values(
            array_column($links, null, 'url')
        ));
    }

    /**
     * Whether an answer of the model names no source at all.
     *
     * @param string $answer Answer.
     * @param array[]|null $sources Sources, null when the answer is not from the model.
     * @param array[] $cards Calculations.
     * @return bool
     */
    public static function names_none(string $answer, ?array $sources, array $cards): bool {
        if ($sources === null || $cards) {
            return false;
        }
        $known = array_column($sources, 'index');
        return !in_array(self::OWN_DATA, $known) && !array_intersect(answer_score::cited($answer), $known);
    }

    /**
     * Sources, cleaned for output. Answers from before passages could be opened have no type, id and hash.
     *
     * @param array[] $sources Sources.
     * @return array[]
     */
    public static function clean(array $sources): array {
        return array_map(static fn(array $source): array => [
            'index' => (int)$source['index'],
            'label' => \local_privateai\helper::source_label($source['label']),
            'url' => clean_param($source['url'], PARAM_URL),
            'type' => clean_param($source['type'] ?? '', PARAM_ALPHANUMEXT),
            'id' => (int)($source['id'] ?? 0),
            'hash' => clean_param($source['hash'] ?? '', PARAM_ALPHANUM),
        ], array_values($sources));
    }

    /**
     * Read a passage again.
     *
     * @param string $type Source type.
     * @param int $id Source id.
     * @param string $hash Hash of the text.
     * @param int $userid User who reads.
     * @return array Keys: state, label, url, text. Without access all but the state are empty.
     * @throws \moodle_exception While AI is paused or the user has an open quiz attempt.
     */
    public static function read(string $type, int $id, string $hash, int $userid): array {
        if (!config::is_enabled()) {
            throw new \moodle_exception('error:disabled', 'local_privateai');
        }
        policy::require_open($userid);
        $gone = ['state' => self::GONE, 'label' => '', 'url' => '', 'text' => ''];
        $chunks = db_manager::get_store()->get_source_chunks($type, $id);
        $visible = array_filter(
            (new context_collector())->filter_visible($chunks, $userid),
            static fn(\stdClass $chunk): bool => self::may_read($chunk, $userid)
        );
        if (!$visible) {
            return $gone;
        }
        $first = reset($visible);
        $courseid = (int)$first->courseid;
        policy::require_open($userid, \context_course::instance($courseid));
        if (assistant::has_open_quiz_attempt($userid, $courseid)) {
            throw new \moodle_exception('error:assessmentactive', 'local_privateai');
        }
        foreach ($visible as $chunk) {
            if (hash_equals(sha1((string)$chunk->chunktext), $hash)) {
                return ['state' => self::OK, 'label' => (string)$chunk->sourcelabel, 'url' => (string)$chunk->url,
                    'text' => (string)$chunk->chunktext];
            }
        }
        return ['state' => self::CHANGED, 'label' => (string)$first->sourcelabel, 'url' => (string)$first->url, 'text' => ''];
    }

    /**
     * Whether the user may use the assistant where a passage comes from.
     *
     * @param \stdClass $chunk Chunk that passed the checks of the activity.
     * @param int $userid User.
     * @return bool
     */
    private static function may_read(\stdClass $chunk, int $userid): bool {
        $courseid = (int)$chunk->courseid;
        if ($courseid === (int)SITEID) {
            return config::get('globalknowledge', 1) && context_collector::get_accessible_course_ids($userid);
        }
        $context = (int)$chunk->cmid ? \context_module::instance((int)$chunk->cmid, IGNORE_MISSING) : null;
        try {
            return context_collector::resolve_scope($userid, $courseid)
                && context_settings::is_available($context ?: \context_course::instance($courseid));
        } catch (\moodle_exception $e) {
            return false;
        }
    }
}
