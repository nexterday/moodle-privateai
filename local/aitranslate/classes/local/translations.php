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

namespace local_aitranslate\local;

use local_aitranslate\event\translation_shown;
use local_aitranslate\event\translation_withdrawn;
use local_aitranslate\task\translate_item;
use local_privateai\api;

/**
 * Translations: what is waiting, what teachers work on, and what learners read.
 *
 * Passages are found by the hash of their original. A passage that changes has no translation any more, so learners see its
 * original.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translations {
    /** @var string Component. */
    public const COMPONENT = 'local_aitranslate';

    /** @var string Capability of teachers. */
    public const CAPABILITY = 'local/aitranslate:manage';

    /** @var string Task of the engine. */
    public const TASK = 'translate_texts';

    /** @var string Table of the texts. */
    public const ITEMS = 'local_aitranslate_item';

    /** @var string Table of the passages. */
    public const PARTS = 'local_aitranslate_part';

    /** @var string Status: waiting or being worked on. */
    public const QUEUED = 'queued';

    /** @var string Status: ready for the teacher. */
    public const DRAFT = 'draft';

    /** @var string Status: given up. */
    public const FAILED = 'failed';

    /** @var int Longest translation of a passage. */
    private const LONGEST = 20000;

    /**
     * Why nothing can be translated here.
     *
     * @param \context $context Context.
     * @return array Keys message (empty when it works) and url (page where the user can solve it, or null).
     */
    public static function obstacle(\context $context): array {
        if (!api::is_enabled_for($context, 'teachertools') || !api::is_client_enabled(self::COMPONENT)) {
            return ['message' => get_string('off', self::COMPONENT), 'url' => null];
        }
        $engine = api::get_engine_state(self::TASK);
        return $engine['ready'] ? ['message' => '', 'url' => null] : ['message' => $engine['message'], 'url' => $engine['url']];
    }

    /**
     * A translation.
     *
     * @param int $id Translation.
     * @return \stdClass|null
     */
    public static function by_id(int $id): ?\stdClass {
        global $DB;
        return $DB->get_record(self::ITEMS, ['id' => $id]) ?: null;
    }

    /**
     * Translation of a text.
     *
     * @param int $cmid Activity.
     * @param int $partid Chapter.
     * @param string $lang Language.
     * @return \stdClass|null
     */
    public static function get(int $cmid, int $partid, string $lang): ?\stdClass {
        global $DB;
        return $DB->get_record(self::ITEMS, ['cmid' => $cmid, 'partid' => $partid, 'lang' => $lang]) ?: null;
    }

    /**
     * Translations of a course in a language.
     *
     * @param int $courseid Course.
     * @param string $lang Language.
     * @return \stdClass[] By activity and chapter, such as "12-0".
     */
    public static function of_course(int $courseid, string $lang): array {
        global $DB;
        $found = [];
        foreach ($DB->get_records(self::ITEMS, ['courseid' => $courseid, 'lang' => $lang]) as $item) {
            $found[$item->cmid . '-' . $item->partid] = $item;
        }
        return $found;
    }

    /**
     * Languages in which learners can read a text. The language of the user comes first.
     *
     * @param int $cmid Activity.
     * @param int $partid Chapter.
     * @return string[]
     */
    public static function shown_languages(int $cmid, int $partid): array {
        global $DB;
        $key = ['cmid' => $cmid, 'partid' => $partid, 'shown' => 1];
        $select = 'cmid = :cmid AND partid = :partid AND shown = :shown';
        $languages = array_values($DB->get_fieldset_select(self::ITEMS, 'lang', $select, $key));
        $own = languages::tag(current_language());
        usort($languages, static fn(string $a, string $b): int => [$a !== $own, $a] <=> [$b !== $own, $b]);
        return $languages;
    }

    /**
     * Have a text translated, or only its passages without a translation.
     *
     * @param material $material Text.
     * @param string $lang Language.
     * @param int $userid Teacher.
     * @param string|null $notes Wishes, null to keep those of last time.
     * @return bool False when there is nothing to do.
     */
    public static function request(material $material, string $lang, int $userid, ?string $notes = null): bool {
        global $DB;
        if ($material->is_multilang()) {
            return false;
        }
        $key = ['cmid' => (int)$material->cm->id, 'partid' => $material->partid, 'lang' => $lang];
        $item = self::get(...$key);
        if ($item && ($item->status === self::QUEUED || !self::open($item, $material))) {
            return false;
        }
        $now = time();
        $data = ['status' => self::QUEUED, 'attempts' => 0, 'error' => null, 'userid' => $userid, 'timemodified' => $now];
        $data += $notes === null ? [] : ['notes' => \core_text::substr(trim($notes), 0, 1000)];
        if ($item) {
            $id = (int)$item->id;
            $DB->update_record(self::ITEMS, (object)(['id' => $id] + $data));
        } else {
            $data += $key + ['courseid' => (int)$material->cm->course, 'timecreated' => $now];
            $id = (int)$DB->insert_record(self::ITEMS, (object)$data);
        }
        translate_item::queue($id);
        return true;
    }

    /**
     * Passages of a translation.
     *
     * @param int $itemid Translation.
     * @return \stdClass[] By hash.
     */
    public static function parts(int $itemid): array {
        global $DB;
        $parts = [];
        foreach ($DB->get_records(self::PARTS, ['itemid' => $itemid], 'id') as $part) {
            $parts[$part->hash] = $part;
        }
        return $parts;
    }

    /**
     * Passages of a text that have no translation yet.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @return string[] By hash.
     */
    public static function open(\stdClass $item, material $material): array {
        $done = array_filter(self::parts((int)$item->id), static fn(\stdClass $part): bool => (string)$part->translation !== '');
        return array_diff_key($material->passages(), $done);
    }

    /**
     * Store the translation of a passage.
     *
     * @param int $itemid Translation.
     * @param string $original Passage.
     * @param string $translation Its translation.
     * @param string[] $problems What a teacher should look at first.
     * @param bool $edited Whether a teacher wrote it.
     */
    public static function store(int $itemid, string $original, string $translation, array $problems, bool $edited = false): void {
        global $DB;
        $key = ['itemid' => $itemid, 'hash' => passages::hash($original)];
        $data = ['translation' => \core_text::substr(trim($translation), 0, self::LONGEST),
            'problems' => implode(',', $problems) ?: null, 'edited' => (int)$edited];
        $id = $DB->get_field(self::PARTS, 'id', $key);
        if ($id) {
            $DB->update_record(self::PARTS, (object)(['id' => $id] + $data));
        } else {
            $DB->insert_record(self::PARTS, (object)($key + ['original' => $original] + $data));
        }
    }

    /**
     * Save what a teacher changed. Learners do not see it before it is approved.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @param string[] $texts Translations by hash.
     */
    public static function save(\stdClass $item, material $material, array $texts): void {
        $parts = self::parts((int)$item->id);
        foreach ($material->passages() as $hash => $original) {
            $text = trim(str_replace("\r\n", "\n", (string)($texts[$hash] ?? '')));
            if (!isset($texts[$hash]) || $text === (string)($parts[$hash]->translation ?? '')) {
                continue;
            }
            $lost = $text !== '' && !marks::match($original, $text);
            self::store((int)$item->id, $original, $text, $lost ? ['marks'] : [], true);
        }
        self::update($item, ['timemodified' => time()]);
    }

    /**
     * Let learners read a translation as it is now. Passages that are no longer in the original are deleted.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @param int $userid Teacher.
     */
    public static function approve(\stdClass $item, material $material, int $userid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $passages = $material->passages();
        foreach (self::parts((int)$item->id) as $hash => $part) {
            if (isset($passages[$hash])) {
                $DB->update_record(self::PARTS, (object)['id' => $part->id, 'shown' => $part->translation, 'problems' => null]);
            } else {
                $DB->delete_records(self::PARTS, ['id' => $part->id]);
            }
        }
        self::update($item, ['shown' => 1, 'approvedby' => $userid, 'timeapproved' => time()]);
        $transaction->allow_commit();
        translation_shown::create_from_item($item, $material->cm->context)->trigger();
    }

    /**
     * Take a translation away from learners. The draft stays.
     *
     * @param \stdClass $item Translation.
     * @param \context $context Activity.
     */
    public static function withdraw(\stdClass $item, \context $context): void {
        self::update($item, ['shown' => 0]);
        translation_withdrawn::create_from_item($item, $context)->trigger();
    }

    /**
     * What learners read, or what the teacher works on.
     *
     * @param \stdClass $item Translation.
     * @param bool $draft Whether to take the draft.
     * @return string[] Translations by hash.
     */
    public static function texts(\stdClass $item, bool $draft = false): array {
        $field = $draft ? 'translation' : 'shown';
        return array_filter(array_map(static fn(\stdClass $part): string => (string)$part->$field, self::parts((int)$item->id)));
    }

    /**
     * Change a translation.
     *
     * @param \stdClass $item Translation.
     * @param array $changes Fields.
     */
    public static function update(\stdClass $item, array $changes): void {
        global $DB;
        $DB->update_record(self::ITEMS, (object)(['id' => $item->id] + $changes));
    }

    /**
     * Delete translations.
     *
     * @param array $conditions Fields and values.
     */
    public static function forget(array $conditions): void {
        global $DB;
        $ids = $DB->get_fieldset_select(
            self::ITEMS,
            'id',
            implode(' AND ', array_map(static fn(string $field): string => "$field = :$field", array_keys($conditions))),
            $conditions
        );
        foreach (array_chunk($ids, 500) as $chunk) {
            $DB->delete_records_list(self::PARTS, 'itemid', $chunk);
            $DB->delete_records_list(self::ITEMS, 'id', $chunk);
        }
    }

    /**
     * Page of learners.
     *
     * @param int $cmid Activity.
     * @param int $partid Chapter.
     * @param string $lang Language.
     * @return \moodle_url
     */
    public static function view_url(int $cmid, int $partid, string $lang): \moodle_url {
        $params = ['id' => $cmid, 'to' => $lang] + ($partid ? ['part' => $partid] : []);
        return new \moodle_url('/local/aitranslate/view.php', $params);
    }
}
