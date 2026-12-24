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

namespace tool_privateai_checkup\local\check;

use local_privateai\api;
use tool_privateai_checkup\local\course_scan;
use tool_privateai_checkup\local\finding;

/**
 * Links in the texts of a course and in URL activities.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class links implements check {
    /** @var int Links checked at most in one check-up. */
    private const MAX_LINKS = 300;

    /** @var int Links checked at most on one server. */
    private const MAX_PER_HOST = 30;

    /** @var float Seconds between two requests to one server. */
    private const PAUSE = 0.5;

    /** @var int Seconds for all links. */
    private const MAX_SECONDS = 900;

    /**
     * Links inside this site. No request is needed for them.
     *
     * @param course_scan $scan Course.
     * @return finding[]
     */
    #[\Override]
    public static function run(course_scan $scan): array {
        global $DB;
        $found = [];
        foreach (self::collect($scan) as [$url, $text]) {
            $path = self::path_here($url);
            if ($path === null || !preg_match('~^/(mod/[a-z0-9_]+|course)/view\.php\?(?:.*&)?id=(\d+)~', $path, $match)) {
                continue;
            }
            $id = (int)$match[2];
            $courseid = $match[1] === 'course'
                ? (int)$DB->get_field('course', 'id', ['id' => $id])
                : (int)$DB->get_field('course_modules', 'course', ['id' => $id, 'deletioninprogress' => 0]);
            if ($courseid !== (int)$scan->course->id) {
                $found[] = finding::in_text($courseid ? 'othercourse' : 'lostlink', $text, ['url' => $url]);
            }
        }
        return $found;
    }

    /**
     * Links to other servers. This takes a while, so it runs in the background.
     *
     * @param course_scan $scan Course.
     * @return array Findings, number of links with a clear answer, and number of the others.
     */
    public static function run_outside(course_scan $scan): array {
        $places = [];
        foreach (self::collect($scan) as [$url, $text]) {
            if (preg_match('~^https?://~i', $url) && self::path_here($url) === null) {
                $places[explode('#', $url)[0]][] = $text;
            }
        }
        $results = self::ask(array_map('strval', array_keys($places)));
        // Without a single good answer the site itself is probably offline.
        $online = in_array('ok', $results, true) || in_array('gone', $results, true);
        $found = [];
        $clear = 0;
        foreach ($places as $url => $texts) {
            $result = $results[$url] ?? 'unknown';
            $dead = $result === 'gone' || $result === 'nohost' && $online;
            $clear += (int)($dead || $result === 'ok');
            foreach ($dead ? $texts : [] as $text) {
                $found[] = finding::in_text('deadlink', $text, ['url' => $url, 'why' => $result]);
            }
        }
        return [$found, $clear, count($places) - $clear];
    }

    /**
     * Check addresses, with a limit and a pause for each server.
     *
     * @param string[] $urls Addresses.
     * @return string[] Results by address. Those beyond the limits are missing.
     */
    private static function ask(array $urls): array {
        $cache = \cache::make('tool_privateai_checkup', 'links');
        $results = [];
        $hosts = [];
        $until = time() + self::MAX_SECONDS;
        foreach ($urls as $url) {
            $known = $cache->get(sha1($url));
            if ($known !== false) {
                $results[$url] = $known;
                continue;
            }
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            [$count, $last] = $hosts[$host] ?? [0, 0.0];
            if ($count >= self::MAX_PER_HOST || array_sum(array_column($hosts, 0)) >= self::MAX_LINKS || time() > $until) {
                continue;
            }
            $wait = PHPUNIT_TEST ? 0 : $last + self::PAUSE - microtime(true);
            if ($wait > 0) {
                usleep((int)($wait * 1000000));
            }
            $results[$url] = api::check_url($url);
            $hosts[$host] = [$count + 1, microtime(true)];
            if ($results[$url] === 'ok' || $results[$url] === 'gone') {
                $cache->set(sha1($url), $results[$url]);
            }
        }
        return $results;
    }

    /**
     * All links of a course, each one once for each text.
     *
     * @param course_scan $scan Course.
     * @return array[] Pairs of address and text.
     */
    private static function collect(course_scan $scan): array {
        $links = [];
        foreach ($scan->texts() as $i => $text) {
            preg_match_all('~\s(?:href|src)\s*=\s*(["\'])(.+?)\1~is', $text['html'], $matches);
            foreach ($matches[2] as $url) {
                $url = trim(html_entity_decode($url));
                $links["$i $url"] = [$url, $text];
            }
        }
        foreach ($scan->activities() as $cm) {
            $url = $cm->modname === 'url' ? trim((string)$scan->instance($cm)?->externalurl) : '';
            if ($url !== '') {
                $links["cm{$cm->id}"] = [$url, ['cmid' => (int)$cm->id, 'sectionid' => 0, 'part' => '',
                    'fix' => '/course/modedit.php?update=' . $cm->id]];
            }
        }
        return array_values($links);
    }

    /**
     * The part of an address after the root of this site.
     *
     * @param string $url Address.
     * @return string|null Null when it leads to another site.
     */
    private static function path_here(string $url): ?string {
        global $CFG;
        $root = preg_replace('~^https?:~i', '', $CFG->wwwroot);
        $address = preg_replace('~^https?:~i', '', $url);
        return stripos($address, $root . '/') === 0 ? substr($address, strlen($root)) : null;
    }
}
