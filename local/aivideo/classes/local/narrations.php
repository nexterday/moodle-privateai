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

namespace local_aivideo\local;

use local_privateai\api;

/**
 * Audio versions of Pages and of the chapters of Books.
 *
 * An audio version belongs to one state of a text. When the text changes, the old sound is not played any more.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class narrations {
    /** @var string File area. */
    public const AREA = 'narrations';

    /** @var string Name of the sound file. */
    public const FILENAME = 'listen.mp3';

    /** @var string[] Permission to read the text, by activity. */
    private const READ = ['page' => 'mod/page:view', 'book' => 'mod/book:read'];

    /**
     * Whether texts can be read aloud right now.
     *
     * @return bool
     */
    public static function is_available(): bool {
        return api::is_available() && in_array('speak', api::get_capabilities()['features'], true);
    }

    /**
     * The text of a Page, or of a chapter of a Book, as it is stored.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @return \stdClass|null Keys title, content, contentformat, hidden and hash, null when there is no such text.
     */
    public static function text(\context $context, int $chapterid): ?\stdClass {
        global $DB;
        $cm = $context instanceof \context_module ? get_coursemodule_from_id('', $context->instanceid) : false;
        $text = match ($cm ? $cm->modname : '') {
            'page' => $chapterid ? false
                : $DB->get_record('page', ['id' => $cm->instance], 'name AS title, content, contentformat, 0 AS hidden'),
            'book' => $DB->get_record(
                'book_chapters',
                ['id' => $chapterid, 'bookid' => $cm->instance],
                'title, content, contentformat, hidden'
            ),
            default => false,
        };
        if (!$text) {
            return null;
        }
        $text->hidden = (bool)$text->hidden;
        $text->hash = sha1($chapterid . '|' . $text->title . '|' . $text->contentformat . '|' . $text->content);
        return $text;
    }

    /**
     * What a voice should say, in pieces.
     *
     * @param \context $context Activity.
     * @param \stdClass $text From text().
     * @param string $language Language, decides about texts in several languages.
     * @return string[]
     */
    public static function pieces(\context $context, \stdClass $text, string $language): array {
        $installed = get_string_manager()->translation_exists($language, false);
        $before = force_current_language($installed ? $language : '');
        try {
            return spoken_text::pieces(
                html_entity_decode(format_string($text->title, true, ['context' => $context]), ENT_QUOTES | ENT_HTML5),
                format_text((string)$text->content, $text->contentformat, ['context' => $context, 'noclean' => true])
            );
        } finally {
            force_current_language($before);
        }
    }

    /**
     * The language a text is most likely in: that of the activity, the course or the site.
     *
     * @param \context $context Activity.
     * @return string Moodle language code.
     */
    public static function language(\context $context): string {
        global $CFG;
        $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, MUST_EXIST);
        return (string)($cm->lang ?? '') ?: (string)get_course($cm->course)->lang ?: $CFG->lang;
    }

    /**
     * Have a text read aloud. A text that has an audio version, or is being worked on, is not done twice.
     *
     * The caller has checked that the user may enter the activity.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @param string $language Language of the text, empty for that of the activity.
     * @param int $userid Who asks for it.
     * @return int Job id, of the existing job if there is one.
     * @throws \moodle_exception When there is no such text, the user may not do this, or no worker is set up.
     */
    public static function start(\context $context, int $chapterid, string $language, int $userid): int {
        require_capability(jobs::KINDS['narrate'], $context, $userid);
        if (!self::is_available()) {
            throw new \moodle_exception('listen:noworker', 'local_aivideo');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo')->get_lock("narrate{$context->id}_$chapterid", 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $text = self::text($context, $chapterid) ?? throw new \moodle_exception('error:textgone', 'local_aivideo');
            foreach (self::jobs($context, $chapterid) as $job) {
                if ($job->sourcehash === $text->hash && recordings::is_current($job)) {
                    return (int)$job->id;
                }
            }
            return jobs::create('narrate', $context, [
                'title' => format_string($text->title, true, ['context' => $context, 'escape' => false]),
                'language' => $language === '' ? self::language($context) : $language,
                'chapterid' => $chapterid,
                'sourcehash' => $text->hash,
            ], $userid);
        } finally {
            $lock->release();
        }
    }

    /**
     * Have all chapters of a Book read aloud that learners can see and that have no audio version yet.
     *
     * @param \context $context Activity.
     * @param string $language Language of the text, empty for that of the activity.
     * @param int $userid Who asks for it.
     * @return int Number of chapters that are being worked on now.
     */
    public static function start_all(\context $context, string $language, int $userid): int {
        global $DB;
        $cm = get_coursemodule_from_id('book', $context->instanceid, 0, false, MUST_EXIST);
        $started = 0;
        foreach ($DB->get_fieldset_select('book_chapters', 'id', 'bookid = ? AND hidden = 0', [$cm->instance]) as $chapterid) {
            $job = jobs::get(self::start($context, (int)$chapterid, $language, $userid));
            $started += jobs::is_active($job) ? 1 : 0;
        }
        return $started;
    }

    /**
     * Jobs for a text, the latest first.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @return \stdClass[]
     */
    public static function jobs(\context $context, int $chapterid): array {
        global $DB;
        $conditions = ['contextid' => $context->id, 'jobkind' => 'narrate', 'chapterid' => $chapterid];
        return array_map(
            static fn(string|int $id): \stdClass => jobs::get((int)$id),
            array_keys($DB->get_records(jobs::TABLE, $conditions, 'id DESC', 'id'))
        );
    }

    /**
     * Whether a user may listen to a finished audio version: they may read the text, and it still says the same.
     *
     * @param \stdClass $job Finished job.
     * @param \context $context Activity.
     * @param int $userid User.
     * @return bool
     */
    public static function can_listen(\stdClass $job, \context $context, int $userid): bool {
        $text = self::text($context, $job->chapterid);
        if (!$text || $text->hash !== $job->sourcehash) {
            return false;
        }
        return has_capability(self::READ[$job->chapterid ? 'book' : 'page'], $context, $userid)
            && (!$text->hidden || has_capability('mod/book:viewhiddenchapters', $context, $userid));
    }

    /**
     * Address of the sound.
     *
     * @param \stdClass $job Finished job.
     * @return \moodle_url
     */
    public static function audio_url(\stdClass $job): \moodle_url {
        return \moodle_url::make_pluginfile_url($job->contextid, 'local_aivideo', self::AREA, $job->id, '/', self::FILENAME);
    }

    /**
     * Address of the text.
     *
     * @param \context $context Activity.
     * @param int $chapterid Chapter, 0 for a Page.
     * @return \moodle_url
     */
    public static function page_url(\context $context, int $chapterid): \moodle_url {
        return $chapterid
            ? new \moodle_url('/mod/book/view.php', ['id' => $context->instanceid, 'chapterid' => $chapterid])
            : new \moodle_url('/mod/page/view.php', ['id' => $context->instanceid]);
    }

    /**
     * Remove what a new audio version replaces.
     *
     * @param int $jobid Finished job.
     */
    public static function replace_older(int $jobid): void {
        $job = jobs::get($jobid);
        if ($job) {
            jobs::delete_where(
                "contextid = :contextid AND chapterid = :chapterid AND jobkind = 'narrate' AND id < :id",
                ['contextid' => $job->contextid, 'chapterid' => $job->chapterid, 'id' => $job->id]
            );
        }
    }
}
