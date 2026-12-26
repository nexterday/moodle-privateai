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
 * Finds the audio and video files teachers put into a course, and starts their transcripts.
 *
 * Only places that teachers write to are searched. Work of learners, such as submissions and forum posts, is never listed.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class recordings {
    /** @var string[][] File areas with teaching material by component. The introduction of every activity is added. */
    private const AREAS = [
        'course' => ['section'],
        'mod_book' => ['chapter'],
        'mod_folder' => ['content'],
        'mod_lesson' => ['page_contents'],
        'mod_page' => ['content'],
        'mod_resource' => ['content'],
    ];

    /**
     * The recordings of a course that a user may see, in the order of the course page.
     *
     * @param \stdClass $course Course.
     * @param int $userid User.
     * @return array[] Keys file (stdClass from the file table), place (name of the activity or section), cmid (0 for a
     *                 section) and job (latest transcript job or null).
     */
    public static function in_course(\stdClass $course, int $userid): array {
        $modinfo = get_fast_modinfo($course, $userid);
        $order = array_flip(array_keys($modinfo->get_cms()));
        $jobs = self::jobs_by_recording((int)$course->id);
        $list = [];
        foreach (self::files(\context_course::instance($course->id)) as $file) {
            $cmid = (int)$file->contextlevel === CONTEXT_MODULE ? (int)$file->instanceid : 0;
            $place = self::place($modinfo, $cmid, (int)$file->itemid);
            if ($place === null) {
                continue;
            }
            $list[] = ['file' => $file, 'place' => $place, 'cmid' => $cmid,
                'job' => $jobs[self::key((int)$file->contextid, $file->contenthash)] ?? null];
        }
        $position = static fn(array $row): array => [$row['cmid'] ? $order[$row['cmid']] + 1 : 0, $row['file']->filename];
        usort($list, static fn(array $a, array $b): int => $position($a) <=> $position($b));
        return $list;
    }

    /**
     * Start the transcript of a recording. A recording that has one, or is being worked on, is not done twice.
     *
     * The caller has checked that the user may enter the activity.
     *
     * @param int $fileid File id.
     * @param string $language Language that is spoken, empty to let the worker find out.
     * @param int $userid Who asks for it.
     * @return int Job id, of the existing job if there is one.
     * @throws \moodle_exception When the file is no recording of a course, or no worker is set up.
     */
    public static function transcribe(int $fileid, string $language, int $userid): int {
        $file = get_file_storage()->get_file_by_id($fileid) ?: null;
        $context = $file ? self::context($file) : null;
        if (!$context) {
            throw new \moodle_exception('error:norecording', 'local_aivideo');
        }
        return self::start_once($context, $file->get_contenthash(), [
            'title' => $file->get_filename(),
            'language' => $language === '' ? null : $language,
            'sourcefileid' => (int)$file->get_id(),
        ], $userid);
    }

    /**
     * Start a transcript unless there is one already.
     *
     * @param \context $context Activity or course of the recording.
     * @param string $hash What identifies the recording in this place.
     * @param array $data Further fields of the job.
     * @param int $userid Who asks for it, 0 for automatic work.
     * @return int Job id, of the existing job if there is one.
     * @throws \moodle_exception When the user may not do this, or no worker is set up.
     */
    public static function start_once(\context $context, string $hash, array $data, int $userid): int {
        if ($userid) {
            require_capability('local/aivideo:transcribe', $context, $userid);
        }
        if (!in_array('transcribe', api::get_capabilities()['features'], true)) {
            throw new \moodle_exception('notice:noworker', 'local_aivideo');
        }
        $key = self::key((int)$context->id, $hash);
        $lock = \core\lock\lock_config::get_lock_factory('local_aivideo')->get_lock('recording' . $key, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $job = self::find_job((int)$context->id, $hash);
            if ($job && self::is_current($job)) {
                return (int)$job->id;
            }
            return jobs::create('transcribe', $context, $data + ['sourcehash' => $hash], $userid);
        } finally {
            $lock->release();
        }
    }

    /**
     * The recording of a job. Saving an activity can give its files new ids, so the content counts.
     *
     * @param \stdClass $job Job.
     * @return \stored_file|null Null when it was removed or replaced.
     */
    public static function of_job(\stdClass $job): ?\stored_file {
        global $DB;
        $fs = get_file_storage();
        $file = $job->sourcefileid ? $fs->get_file_by_id($job->sourcefileid) : false;
        if ($file && (int)$file->get_contextid() === $job->contextid && $file->get_contenthash() === $job->sourcehash) {
            return $file;
        }
        $records = $DB->get_records('files', ['contextid' => $job->contextid, 'contenthash' => (string)$job->sourcehash], 'id');
        foreach ($records as $record) {
            $file = $fs->get_file_instance($record);
            if (self::context($file)) {
                return $file;
            }
        }
        return null;
    }

    /**
     * Address of a recording, as the activity itself would write it.
     *
     * @param \stored_file $file Recording.
     * @return \moodle_url
     */
    public static function url(\stored_file $file): \moodle_url {
        return \moodle_url::make_pluginfile_url(
            $file->get_contextid(),
            $file->get_component(),
            $file->get_filearea(),
            $file->get_filearea() === 'intro' ? null : $file->get_itemid(),
            $file->get_filepath(),
            $file->get_filename()
        );
    }

    /**
     * Find the recording a player on a course page uses.
     *
     * @param string $url Address of the media file.
     * @return \stored_file|null Null when it is not a recording of a course in this site.
     */
    public static function from_url(string $url): ?\stored_file {
        $args = explode('/', trim(clean_param(self::file_argument($url), PARAM_PATH), '/'));
        if (count($args) < 4) {
            return null;
        }
        [$contextid, $component, $area] = array_splice($args, 0, 3);
        // Most activities put a revision number where the item id would be, and store the files under item 0.
        $itemid = $area === 'intro' ? 0 : (int)array_shift($args);
        $itemid = $area === 'content' ? 0 : $itemid;
        $filename = (string)array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
        $file = get_file_storage()->get_file((int)$contextid, $component, $area, $itemid, $filepath, $filename);
        return $file && self::context($file) ? $file : null;
    }

    /**
     * The part of an address that names the file, with or without slash arguments.
     *
     * @param string $url Address.
     * @return string Empty when the address does not lead to a file of an activity or course.
     */
    private static function file_argument(string $url): string {
        [, $path] = explode('/pluginfile.php', (string)parse_url($url, PHP_URL_PATH), 2) + [1 => null];
        if ($path !== '') {
            return rawurldecode((string)$path);
        }
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        return is_string($query['file'] ?? null) ? $query['file'] : '';
    }

    /**
     * The finished transcript of a recording.
     *
     * @param \stored_file $file Recording.
     * @return \stdClass|null Job.
     */
    public static function ready_job(\stored_file $file): ?\stdClass {
        $job = self::find_job((int)$file->get_contextid(), $file->get_contenthash());
        return $job && $job->status === jobs::READY ? jobs::get((int)$job->id) : null;
    }

    /**
     * Finished transcripts of an activity or of the sections of a course that the assistant may answer from.
     *
     * Transcripts of recordings that were removed or replaced are left out, and so is what the activity itself shows to some
     * people only: hidden chapters of a book, and lesson pages, which learners reach one by one.
     *
     * @param \context $context Activity or course.
     * @return array[] List of job and stored_file.
     */
    public static function searchable(\context $context): array {
        global $DB;
        $found = [];
        $conditions = ['contextid' => $context->id, 'jobkind' => 'transcribe', 'status' => jobs::READY];
        foreach (array_keys($DB->get_records(jobs::TABLE, $conditions, 'id', 'id')) as $jobid) {
            $job = jobs::get((int)$jobid);
            $file = self::of_job($job);
            if ($file && self::is_open($file)) {
                $found[] = [$job, $file];
            }
        }
        return $found;
    }

    /**
     * Whether a user may read the transcript of a recording: only when Moodle would play the recording for this user.
     *
     * Learners reach the pages of a lesson one by one, so there the page has to have been open in this session.
     *
     * @param \stdClass $job Job.
     * @param int $userid User.
     * @return bool
     */
    public static function may_read(\stdClass $job, int $userid): bool {
        global $SESSION, $USER;
        $context = \context::instance_by_id($job->contextid);
        $file = self::of_job($job);
        if (!$file) {
            // Nobody can say any more where it was.
            return files::can_see_jobs($context->get_course_context(), $userid);
        }
        $modinfo = get_fast_modinfo($job->courseid, $userid);
        if ($context instanceof \context_course) {
            return (bool)$modinfo->get_section_info_by_id((int)$file->get_itemid())?->uservisible;
        }
        if (!($modinfo->cms[$context->instanceid] ?? null)?->uservisible) {
            return false;
        }
        return self::is_open($file) || match ($file->get_component()) {
            'mod_book' => has_capability('mod/book:viewhiddenchapters', $context, $userid),
            default => has_capability('mod/lesson:manage', $context, $userid)
                || ((int)$USER->id === $userid && isset($SESSION->local_aivideo_shown[$job->id])),
        };
    }

    /**
     * Remember that the current user has the page with a recording open.
     *
     * Moodle plays a file of a lesson for everybody who knows its address, and only the page tells it.
     *
     * @param \stdClass $job Job.
     */
    public static function mark_shown(\stdClass $job): void {
        global $SESSION;
        if (!isset($SESSION->local_aivideo_shown[$job->id])) {
            $SESSION->local_aivideo_shown = [$job->id => true] + ($SESSION->local_aivideo_shown ?? []);
        }
    }

    /**
     * Whether everybody who may enter the activity can get to a recording in it.
     *
     * @param \stored_file $file Recording.
     * @return bool
     */
    private static function is_open(\stored_file $file): bool {
        global $DB;
        return match ($file->get_component() . '/' . $file->get_filearea()) {
            'mod_lesson/page_contents' => false,
            'mod_book/chapter' => $DB->record_exists('book_chapters', ['id' => $file->get_itemid(), 'hidden' => 0]),
            default => true,
        };
    }

    /**
     * Whether a course has any finished transcript.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function has_transcripts(int $courseid): bool {
        global $DB;
        return $DB->record_exists(jobs::TABLE, ['courseid' => $courseid, 'status' => jobs::READY, 'jobkind' => 'transcribe']);
    }

    /**
     * Whether a job makes another one for the same recording unnecessary.
     *
     * @param \stdClass|null $job Job.
     * @return bool
     */
    public static function is_current(?\stdClass $job): bool {
        return $job !== null && ($job->status === jobs::READY || jobs::is_active($job));
    }

    /**
     * Whether a file is an audio or video file in the teaching material of a course, and not a copy kept by another plugin.
     *
     * @param \stored_file $file File.
     * @return bool
     */
    public static function is_material(\stored_file $file): bool {
        return self::context($file) !== null;
    }

    /**
     * Context of a file when it is an audio or video file in the teaching material of a course.
     *
     * @param \stored_file $file File.
     * @return \context|null Null for all other files.
     */
    private static function context(\stored_file $file): ?\context {
        $component = (string)$file->get_component();
        $area = (string)$file->get_filearea();
        $known = in_array($area, self::AREAS[$component] ?? [], true)
            || ($area === 'intro' && str_starts_with($component, 'mod_'));
        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!$known || $file->is_directory() || !in_array($extension, self::extensions(), true)) {
            return null;
        }
        $context = \context::instance_by_id((int)$file->get_contextid(), IGNORE_MISSING);
        return $context && $context->get_course_context(false) ? $context : null;
    }

    /**
     * File extensions the hub can listen to.
     *
     * @return string[]
     */
    private static function extensions(): array {
        return api::get_capabilities()['media']['extensions'];
    }

    /**
     * Name of the place a file is in.
     *
     * @param \course_modinfo $modinfo Course for the user.
     * @param int $cmid Activity, 0 for a section.
     * @param int $sectionid Section id for files of a section.
     * @return string|null Null when the user cannot see it.
     */
    private static function place(\course_modinfo $modinfo, int $cmid, int $sectionid): ?string {
        if ($cmid) {
            $cm = $modinfo->get_cms()[$cmid] ?? null;
            return $cm && $cm->uservisible && !$cm->deletioninprogress ? $cm->get_formatted_name() : null;
        }
        $section = $modinfo->get_section_info_by_id($sectionid);
        return $section && $section->uservisible ? get_section_name($modinfo->get_course(), $section) : null;
    }

    /**
     * Audio and video files in the teaching material below a course.
     *
     * @param \context_course $context Course.
     * @return \stdClass[]
     */
    private static function files(\context_course $context): array {
        global $DB;
        $params = ['courseid' => $context->id, 'path' => $context->path . '/%', 'intro' => 'intro', 'mod' => 'mod\_%'];
        $areas = ['(f.filearea = :intro AND ' . $DB->sql_like('f.component', ':mod') . ')'];
        foreach (self::AREAS as $component => $names) {
            [$insql, $inparams] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, 'area');
            $areas[] = "(f.component = :$component AND f.filearea $insql)";
            $params += $inparams + [$component => $component];
        }
        $types = [];
        foreach (self::extensions() as $extension) {
            $types[] = $DB->sql_like('f.filename', ":type$extension", false);
            $params["type$extension"] = '%.' . $extension;
        }
        return $DB->get_records_sql(
            'SELECT f.id, f.contextid, f.component, f.filearea, f.itemid, f.filename, f.contenthash, f.filesize,
                    ctx.contextlevel, ctx.instanceid
               FROM {files} f
               JOIN {context} ctx ON ctx.id = f.contextid
              WHERE (ctx.id = :courseid OR ' . $DB->sql_like('ctx.path', ':path') . ') AND f.filesize > 0
                    AND (' . implode(' OR ', $areas) . ') AND (' . implode(' OR ', $types) . ')
           ORDER BY f.id',
            $params
        );
    }

    /**
     * The job that counts for every recording of a course: a finished or active one, otherwise the latest.
     *
     * @param int $courseid Course id.
     * @return \stdClass[] By key().
     */
    public static function jobs_by_recording(int $courseid): array {
        global $DB;
        $found = [];
        $records = $DB->get_records(
            jobs::TABLE,
            ['courseid' => $courseid, 'jobkind' => 'transcribe'],
            'id',
            'id, contextid, sourcehash, status, progress, errormessage, jobkind'
        );
        foreach ($records as $job) {
            $key = self::key((int)$job->contextid, (string)$job->sourcehash);
            if (self::is_current($job) || !self::is_current($found[$key] ?? null)) {
                $found[$key] = $job;
            }
        }
        return $found;
    }

    /**
     * The finished or active job of a recording.
     *
     * @param int $contextid Context of the recording.
     * @param string $contenthash Content of the recording.
     * @return \stdClass|null
     */
    private static function find_job(int $contextid, string $contenthash): ?\stdClass {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal([jobs::READY, ...jobs::ACTIVE], SQL_PARAMS_NAMED, 'status');
        $jobs = $DB->get_records_select(
            jobs::TABLE,
            "sourcehash = :hash AND contextid = :contextid AND jobkind = :kind AND status $insql",
            $params + ['hash' => $contenthash, 'contextid' => $contextid, 'kind' => 'transcribe'],
            'id DESC',
            'id, status',
            0,
            1
        );
        return $jobs ? reset($jobs) : null;
    }

    /**
     * Key of a recording: the same file in two activities has two transcripts, because access differs.
     *
     * @param int $contextid Context id.
     * @param string $contenthash Content hash.
     * @return string
     */
    public static function key(int $contextid, string $contenthash): string {
        return $contextid . '_' . $contenthash;
    }
}
