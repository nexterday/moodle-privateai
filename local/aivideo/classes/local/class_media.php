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

use GuzzleHttp\Exception\GuzzleException;
use core\http_client;
use local_aivideo\permanent_exception;

/**
 * Fetches the sound of an online class from the BigBlueButton server, so the media worker can listen to it.
 *
 * The server publishes a page for people. The media files are next to it, at places that depend on the format. The copy is
 * stored with the job, never served, and removed as soon as it is not needed any more.
 *
 * @package    local_aivideo
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class class_media {
    /** @var int Seconds one file may take. */
    public const TIMEOUT = 30 * MINSECS;

    /** @var string[] Files of the format "presentation". Sound only is published when nobody used a camera. */
    private const PRESENTATION = ['audio/audio.webm', 'audio/audio.ogg', 'video/webcams.webm', 'video/webcams.mp4'];

    /** @var string[] Files of the format "video". */
    private const VIDEO = ['video-0.m4v', 'video-0.mp4', 'video-0.webm'];

    /**
     * Fetch the recording of a job.
     *
     * @param \stdClass $job Transcript job.
     * @throws \moodle_exception When the server does not answer.
     * @throws permanent_exception When trying again is of no use.
     */
    public static function fetch(\stdClass $job): void {
        $record = class_recordings::record($job->bbbrecordingid)
            ?? throw new permanent_exception('error:classgone', 'local_aivideo');
        $metadata = class_recordings::metadata([$record->recordingid])[$record->recordingid]
            ?? throw new \moodle_exception('error:classserver', 'local_aivideo');
        if (($metadata['protected'] ?? '') === 'true') {
            throw new permanent_exception('error:classprotected', 'local_aivideo');
        }
        $path = make_request_directory() . '/recording';
        foreach (self::addresses($record->recordingid, $metadata['playbacks'] ?? []) as $url) {
            if (self::download($url, $path)) {
                self::store($job, $url, $path);
                return;
            }
        }
        throw new permanent_exception('error:classnomedia', 'local_aivideo');
    }

    /**
     * The fetched recording of a job.
     *
     * @param \stdClass $job Transcript job.
     * @return \stored_file|null
     */
    public static function of_job(\stdClass $job): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            $job->contextid,
            'local_aivideo',
            jobs::SOURCEAREA,
            $job->id,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Where the media files of a recording can be, small ones first.
     *
     * @param string $recordingid Id of the server.
     * @param array[] $playbacks Playback formats by type, each with its url.
     * @return string[]
     */
    public static function addresses(string $recordingid, array $playbacks): array {
        $found = [];
        $url = static fn(string $type): string => trim((string)($playbacks[$type]['url'] ?? ''));
        if ($url('podcast') !== '') {
            $found[] = $url('podcast');
        }
        if (preg_match('~^(https?://[^/?#]+)/~i', $url('presentation'), $match)) {
            foreach (self::PRESENTATION as $file) {
                $found[] = $match[1] . '/presentation/' . rawurlencode($recordingid) . '/' . $file;
            }
        }
        if ($url('video') !== '') {
            foreach (self::VIDEO as $file) {
                $found[] = rtrim(preg_replace('/[?#].*$/', '', $url('video')), '/') . '/' . $file;
            }
        }
        return array_values(array_filter($found, static fn(string $address): bool => self::extension($address) !== ''
            && preg_match('~^https?://~i', $address)));
    }

    /**
     * Download a file. The security settings of the site for outgoing requests apply, also to redirects.
     *
     * @param string $url Address.
     * @param string $path Where to put it.
     * @return bool False when the server has no such file.
     * @throws \moodle_exception When the server cannot be reached or has a problem.
     */
    private static function download(string $url, string $path): bool {
        \core_php_time_limit::raise(self::TIMEOUT + MINSECS);
        try {
            $response = \core\di::get(http_client::class)->request('GET', $url, ['sink' => $path, 'http_errors' => false,
                'connect_timeout' => 10, 'timeout' => self::TIMEOUT]);
        } catch (GuzzleException $e) {
            // The address can hold the id of the recording, so it stays out of the task log.
            mtrace('local_aivideo: download failed: ' . get_class($e));
            throw new \moodle_exception('error:classserver', 'local_aivideo');
        }
        if ($response->getStatusCode() >= 500) {
            throw new \moodle_exception('error:classserver', 'local_aivideo');
        }
        clearstatcache(true, $path);
        // Some servers answer with a page for people instead of an error.
        return $response->getStatusCode() === 200 && filesize($path) > 0
            && !str_contains(strtolower($response->getHeaderLine('Content-Type')), 'text/html');
    }

    /**
     * Keep a downloaded file for the next step, unless the job was stopped meanwhile.
     *
     * @param \stdClass $job Claimed job.
     * @param string $url Address it came from.
     * @param string $path File.
     */
    private static function store(\stdClass $job, string $url, string $path): void {
        jobs::drop_source($job);
        get_file_storage()->create_file_from_pathname(['contextid' => $job->contextid, 'component' => 'local_aivideo',
            'filearea' => jobs::SOURCEAREA, 'itemid' => $job->id, 'filepath' => '/',
            'filename' => 'recording.' . self::extension($url)], $path);
        if (!engine::owns($job)) {
            jobs::drop_source($job);
        }
    }

    /**
     * File extension the media worker knows for an address.
     *
     * @param string $url Address.
     * @return string Empty for anything that is no recording.
     */
    private static function extension(string $url): string {
        $extension = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        return ['m4v' => 'mp4', 'mp4' => 'mp4', 'webm' => 'webm', 'ogg' => 'ogg', 'mp3' => 'mp3', 'm4a' => 'm4a'][$extension]
            ?? '';
    }
}
