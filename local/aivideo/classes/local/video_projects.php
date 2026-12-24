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
 * Starts videos, and knows the choices of the wizard and the material of a video.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class video_projects {
    /** @var string[] Kinds of videos this version can plan. */
    public const TYPES = ['auto', 'slides', 'diagram', 'hybrid', 'broll'];

    /** @var string[] Kinds of videos with film clips. */
    private const FILMED = ['hybrid', 'broll'];

    /** @var string[] Ways to tell something. */
    public const STYLES = ['explainer', 'steps', 'story', 'summary'];

    /** @var int[] Lengths in minutes. */
    public const MINUTES = [1, 2, 3, 5, 8, 10];

    /** @var int Characters of what the teacher asks for. */
    public const MAX_PROMPT = 4000;

    /** @var int Characters of the audience. */
    public const MAX_AUDIENCE = 200;

    /** @var int Files, web pages and activities, of each. */
    public const MAX_SOURCES = ['files' => 5, 'urls' => 5, 'cmids' => 20];

    /** @var string[] Pictures that can be shown in a video. */
    private const IMAGES = ['gif', 'jpeg', 'jpg', 'png', 'webp'];

    /** @var string[] Activities without material of the teacher. */
    private const LEFT_OUT = ['forum', 'qbank', 'subsection'];

    /**
     * Whether a user can have videos planned in a course right now.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return bool
     */
    public static function is_possible(\context_course $context, int $userid): bool {
        return (int)$context->instanceid !== (int)SITEID && has_capability('local/aivideo:generate', $context, $userid)
            && api::is_enabled_for($context) && api::is_client_enabled('local_aivideo');
    }

    /**
     * Stop when the engine that plans videos is not connected.
     */
    public static function require_engine(): void {
        $engine = api::get_engine_state(planner::TASK);
        if (!$engine['ready']) {
            throw new \moodle_exception('error:resting', 'local_aivideo', '', $engine['message']);
        }
    }

    /**
     * Kinds of videos this site can make. Those with film clips need ComfyUI.
     *
     * @return string[]
     */
    public static function types(): array {
        return clips::is_possible() ? self::TYPES : array_values(array_diff(self::TYPES, self::FILMED));
    }

    /**
     * Start to plan a video.
     *
     * @param \context_course $context Course.
     * @param \stdClass $data Fields prompt, title, audience, cmids, urls, style, minutes, videotype, language and files (draft
     *                        area of the current user, 0 for none).
     * @param int $userid Who asks for it.
     * @return int Job id.
     */
    public static function start(\context_course $context, \stdClass $data, int $userid): int {
        global $DB;
        if (!self::is_possible($context, $userid)) {
            throw new \moodle_exception('error:novideo', 'local_aivideo');
        }
        self::require_engine();
        $title = chapters::tidy((string)$data->title, storyboard::MAX_TITLE);
        $cmids = array_intersect(array_map('intval', (array)$data->cmids), array_keys(self::activities($context, $userid)));
        // The job must not start before its files are there.
        $transaction = $DB->start_delegated_transaction();
        $jobid = jobs::create('create', $context, [
            'title' => $title,
            'videotype' => in_array($data->videotype, self::types(), true) ? $data->videotype : 'auto',
            'language' => (string)$data->language,
            'teacherprompt' => \core_text::substr(trim(fix_utf8((string)$data->prompt)), 0, self::MAX_PROMPT),
            'optionsjson' => [
                'audience' => chapters::tidy((string)$data->audience, self::MAX_AUDIENCE),
                'minutes' => in_array((int)$data->minutes, self::MINUTES, true) ? (int)$data->minutes : 3,
                'style' => in_array($data->style, self::STYLES, true) ? $data->style : self::STYLES[0],
                'named' => $title !== '',
            ],
            'sourcecmids' => array_slice(array_values($cmids), 0, self::MAX_SOURCES['cmids']),
            'sourceurls' => array_slice(self::urls((string)$data->urls), 0, self::MAX_SOURCES['urls']),
        ], $userid);
        if ($data->files) {
            $options = self::file_options();
            file_save_draft_area_files((int)$data->files, $context->id, 'local_aivideo', jobs::MATERIALAREA, $jobid, $options);
        }
        $transaction->allow_commit();
        return $jobid;
    }

    /**
     * Finished videos of a course for people who may use them, the newest first.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return \stdClass[] Jobs by id, each with the field video, a stored_file.
     */
    public static function finished(\context_course $context, int $userid): array {
        global $DB;
        if (!files::can_see_jobs($context, $userid)) {
            return [];
        }
        $found = [];
        $conditions = ['contextid' => $context->id, 'jobkind' => 'create', 'status' => jobs::READY];
        foreach ($DB->get_fieldset(jobs::TABLE, 'id', $conditions) as $id) {
            $job = jobs::get((int)$id);
            $file = get_file_storage()
                ->get_file($context->id, 'local_aivideo', production::AREA, (int)$id, '/', production::FILENAME);
            if ($job && $file) {
                $job->video = $file;
                $found[$job->id] = $job;
            }
        }
        krsort($found);
        return $found;
    }

    /**
     * Copy a finished video and its captions to the files of a text the current user is writing.
     *
     * @param \stdClass $job Job from finished().
     * @param int $draftitemid Draft area.
     * @return array Keys video (address), captions (address, empty for none), language (code, empty when unknown) and label (name
     *               of the captions).
     */
    public static function copy_to_draft(\stdClass $job, int $draftitemid): array {
        global $USER;
        $fs = get_file_storage();
        $draft = ['contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftitemid, 'filepath' => '/', 'userid' => $USER->id, 'source' => null];
        $name = trim(clean_filename(shorten_text($job->title, 80, true, ''))) ?: 'video';
        $copy = static function (?\stored_file $file, string $extension) use ($fs, $draft, $name): string {
            if (!$file) {
                return '';
            }
            $filename = $fs->get_unused_filename($draft['contextid'], 'user', 'draft', $draft['itemid'], '/', $name . $extension);
            $fs->create_file_from_storedfile(['filename' => $filename] + $draft, $file);
            return \moodle_url::make_draftfile_url($draft['itemid'], '/', $filename)->out(false);
        };
        $captions = $fs->get_file($job->contextid, 'local_aivideo', captions::AREA, $job->id, '/', captions::FILENAME) ?: null;
        $language = captions::language_code((string)$job->language);
        return ['video' => $copy($job->video, '.mp4'), 'captions' => $copy($captions, '.vtt'), 'language' => $language,
            'label' => captions::language_name($language) ?: get_string('captions:label', 'local_aivideo')];
    }

    /**
     * Activities a teacher can choose as material.
     *
     * @param \context_course $context Course.
     * @param int $userid User.
     * @return string[] Section and name by course module id, in the order of the course page.
     */
    public static function activities(\context_course $context, int $userid): array {
        $modinfo = get_fast_modinfo((int)$context->instanceid, $userid);
        $list = [];
        foreach ($modinfo->get_cms() as $cm) {
            if ($cm->uservisible && !$cm->deletioninprogress && !in_array($cm->modname, self::LEFT_OUT, true)) {
                $list[(int)$cm->id] = get_string('video:activity', 'local_aivideo', [
                    'section' => get_section_name($modinfo->get_course(), $cm->get_section_info()),
                    'name' => $cm->get_formatted_name(['escape' => false])]);
            }
        }
        return $list;
    }

    /**
     * The addresses in a text with one on each line.
     *
     * @param string $text Text.
     * @return string[]
     */
    public static function urls(string $text): array {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', fix_utf8($text)) ?: []), 'strlen')));
    }

    /**
     * Rules for the files of a video.
     *
     * @return array Options of a file manager.
     */
    public static function file_options(): array {
        global $CFG;
        $extensions = [...api::get_capabilities()['documents']['extensions'], ...self::IMAGES];
        return ['subdirs' => 0, 'maxfiles' => self::MAX_SOURCES['files'], 'maxbytes' => get_max_upload_file_size($CFG->maxbytes),
            'accepted_types' => array_map(static fn(string $extension): string => '.' . $extension, $extensions)];
    }

    /**
     * Everything a video is made from, the most important first.
     *
     * @param \stdClass $job Job.
     * @return array[] List of kind (file, url or cm) and value.
     */
    public static function sources(\stdClass $job): array {
        $sources = [];
        foreach (self::files($job) as $file) {
            $sources[] = ['file', $file];
        }
        foreach ($job->sourceurls as $url) {
            $sources[] = ['url', (string)$url];
        }
        foreach ($job->sourcecmids as $cmid) {
            $sources[] = ['cm', (int)$cmid];
        }
        return $sources;
    }

    /**
     * Pictures the teacher added, by name.
     *
     * @param \stdClass $job Job.
     * @return \stored_file[]
     */
    public static function images(\stdClass $job): array {
        $images = [];
        foreach (self::files($job) as $file) {
            if (self::is_image($file)) {
                $images[$file->get_filename()] = $file;
            }
        }
        return $images;
    }

    /**
     * Whether a file is a picture that can be shown.
     *
     * @param \stored_file $file File.
     * @return bool
     */
    public static function is_image(\stored_file $file): bool {
        $extension = \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        return in_array($extension, self::IMAGES, true) && $file->is_valid_image();
    }

    /**
     * Files the teacher added.
     *
     * @param \stdClass $job Job.
     * @return \stored_file[]
     */
    private static function files(\stdClass $job): array {
        $files = get_file_storage()->get_area_files(
            $job->contextid,
            'local_aivideo',
            jobs::MATERIALAREA,
            $job->id,
            'filename, id',
            false
        );
        return array_values($files);
    }
}
