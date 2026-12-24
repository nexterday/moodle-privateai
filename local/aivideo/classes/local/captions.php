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

/**
 * Stores transcripts and writes them as WebVTT captions.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class captions {
    /** @var string File area. */
    public const AREA = 'captions';

    /** @var string Name of the caption file. */
    public const FILENAME = 'captions.vtt';

    /** @var int Characters in one line of a caption. */
    private const LINE = 42;

    /** @var int Lines shown at the same time. */
    private const LINES = 2;

    /** @var int Characters people read in a second, for sentences without an end time. */
    private const READING_SPEED = 15;

    /**
     * Replace the transcript of a job.
     *
     * @param \stdClass $job Job.
     * @param array[] $segments List of start, end and text.
     */
    public static function save_segments(\stdClass $job, array $segments): void {
        global $DB;
        $records = [];
        foreach (array_values($segments) as $i => $segment) {
            $records[] = (object)['jobid' => $job->id, 'contextid' => $job->contextid, 'itemid' => $i,
                'starttime' => $segment['start'], 'endtime' => $segment['end'], 'segmenttext' => $segment['text']];
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(jobs::SEGMENTS, ['jobid' => $job->id]);
        $DB->insert_records(jobs::SEGMENTS, $records);
        $transaction->allow_commit();
    }

    /**
     * The transcript of a job.
     *
     * @param int $jobid Job id.
     * @return array[] List of start, end and text.
     */
    public static function segments(int $jobid): array {
        return array_values(array_map(
            static fn(\stdClass $row): array => ['start' => (float)$row->starttime, 'end' => (float)$row->endtime,
                'text' => $row->segmenttext],
            self::records($jobid)
        ));
    }

    /**
     * The transcript of a job as it is stored.
     *
     * @param int $jobid Job id.
     * @return \stdClass[] Records with id, itemid, starttime, endtime and segmenttext, in order.
     */
    public static function records(int $jobid): array {
        global $DB;
        return $DB->get_records(jobs::SEGMENTS, ['jobid' => $jobid], 'itemid', 'id, itemid, starttime, endtime, segmenttext');
    }

    /**
     * Write the caption file of a job. The file names no person, because it belongs to the course.
     *
     * @param \stdClass $job Job.
     * @param array[]|null $segments List of start, end and text, null for the transcript of the job.
     */
    public static function save_file(\stdClass $job, ?array $segments = null): void {
        $fs = get_file_storage();
        $fs->delete_area_files($job->contextid, 'local_aivideo', self::AREA, $job->id);
        $vtt = self::vtt($segments ?? self::segments($job->id));
        if ($vtt !== '') {
            $fs->create_file_from_string(['contextid' => $job->contextid, 'component' => 'local_aivideo',
                'filearea' => self::AREA, 'itemid' => $job->id, 'filepath' => '/', 'filename' => self::FILENAME], $vtt);
        }
    }

    /**
     * Address of the caption file of a job.
     *
     * @param \stdClass $job Job.
     * @param bool $download Whether to save the file instead of showing it.
     * @return \moodle_url|null Null when the worker gave no times, so there are no captions.
     */
    public static function url(\stdClass $job, bool $download = false): ?\moodle_url {
        $fs = get_file_storage();
        if (!$fs->file_exists($job->contextid, 'local_aivideo', self::AREA, $job->id, '/', self::FILENAME)) {
            return null;
        }
        return \moodle_url::make_pluginfile_url(
            $job->contextid,
            'local_aivideo',
            self::AREA,
            $job->id,
            '/',
            self::FILENAME,
            $download
        );
    }

    /**
     * Captions in the WebVTT format.
     *
     * @param array[] $segments List of start, end and text.
     * @return string Empty when there are no times to show the text at.
     */
    public static function vtt(array $segments): string {
        $cues = [];
        foreach ($segments as $i => $segment) {
            $end = self::end_of($segment, $segments[$i + 1] ?? null, count($segments));
            if ($end <= $segment['start']) {
                continue;
            }
            foreach (self::cues((float)$segment['start'], $end, $segment['text']) as [$from, $to, $lines]) {
                $text = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], implode("\n", $lines));
                $cues[] = self::time($from) . ' --> ' . self::time($to) . "\n" . $text . "\n";
            }
        }
        return $cues ? "WEBVTT\n\n" . implode("\n", $cues) : '';
    }

    /**
     * Time for a caption: 01:02:03.450.
     *
     * @param float $seconds Seconds.
     * @return string
     */
    public static function time(float $seconds): string {
        $ms = (int)round($seconds * 1000);
        return sprintf(
            '%02d:%02d:%02d.%03d',
            intdiv($ms, HOURSECS * 1000),
            intdiv($ms, MINSECS * 1000) % 60,
            intdiv($ms, 1000) % 60,
            $ms % 1000
        );
    }

    /**
     * Time for people: 1:02:03 or 2:03.
     *
     * @param float $seconds Seconds.
     * @return string
     */
    public static function short_time(float $seconds): string {
        $s = (int)$seconds;
        $rest = sprintf('%02d', $s % 60);
        return $s >= HOURSECS ? sprintf('%d:%02d:%s', intdiv($s, HOURSECS), intdiv($s, MINSECS) % 60, $rest)
            : intdiv($s, MINSECS) . ':' . $rest;
    }

    /**
     * Language code of what a worker answers: "en", "pt-BR" or "english".
     *
     * @param string $language Answer of the worker.
     * @return string Empty when unknown.
     */
    public static function language_code(string $language): string {
        $language = \core_text::strtolower(trim($language));
        if (preg_match('/^([a-z]{2,3})(?:[_-][a-z0-9_-]+)?$/', $language, $match)) {
            return $match[1];
        }
        foreach ($language === '' ? [] : get_string_manager()->get_list_of_languages('en') as $code => $name) {
            if (in_array($language, preg_split('/\s*[;,(]\s*/', \core_text::strtolower($name)), true)) {
                return (string)$code;
            }
        }
        return '';
    }

    /**
     * Name of a language in the language of the user.
     *
     * @param string|null $code Language code.
     * @return string Empty when unknown.
     */
    public static function language_name(?string $code): string {
        return $code ? (string)(get_string_manager()->get_list_of_languages()[$code] ?? '') : '';
    }

    /**
     * When a sentence ends. Some workers leave the end out.
     *
     * @param array $segment Sentence.
     * @param array|null $next Next sentence.
     * @param int $count Number of sentences.
     * @return float Seconds. Not after the start when the worker gave no times at all.
     */
    private static function end_of(array $segment, ?array $next, int $count): float {
        $start = (float)$segment['start'];
        if ($segment['end'] > $start || $count === 1) {
            return (float)$segment['end'];
        }
        $end = $start + max(1, \core_text::strlen($segment['text']) / self::READING_SPEED);
        return $next && $next['start'] > $start ? min($end, (float)$next['start']) : $end;
    }

    /**
     * Cut a sentence into captions that fit on the screen. Longer parts are shown for longer.
     *
     * @param float $start Seconds.
     * @param float $end Seconds.
     * @param string $text Text.
     * @return array[] List of start, end and lines.
     */
    private static function cues(float $start, float $end, string $text): array {
        $screens = array_chunk(self::lines($text), self::LINES);
        $lengths = array_map(static fn(array $lines): int => \core_text::strlen(implode('', $lines)), $screens);
        $total = array_sum($lengths);
        $cues = [];
        $done = 0;
        foreach ($screens as $i => $lines) {
            $from = $start + ($end - $start) * $done / $total;
            $done += $lengths[$i];
            $cues[] = [$from, $start + ($end - $start) * $done / $total, $lines];
        }
        return $cues;
    }

    /**
     * Break a text into lines. Languages without spaces are broken between characters.
     *
     * @param string $text Text.
     * @return string[]
     */
    private static function lines(string $text): array {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', fix_utf8($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            foreach (mb_str_split($word, self::LINE) as $i => $part) {
                $joined = $line . ($line === '' || $i ? '' : ' ') . $part;
                if (\core_text::strlen($joined) <= self::LINE) {
                    $line = $joined;
                    continue;
                }
                $lines[] = $line;
                $line = $part;
            }
        }
        return $line === '' ? $lines : [...$lines, $line];
    }
}
