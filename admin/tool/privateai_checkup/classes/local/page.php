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

namespace tool_privateai_checkup\local;

/**
 * Data for the page of a course check-up.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /** @var string[] Kinds that are certain, the most important ones first. The others are hints. */
    private const CERTAIN = ['courseends', 'closesfirst', 'beforestart', 'deadlink', 'lostlink', 'missingfile', 'nofile'];

    /**
     * Data of the page.
     *
     * @param \context_course $context Course.
     * @param \stdClass $course Course.
     * @param int $userid Who looks at it.
     * @return array Template data.
     */
    public static function export(\context_course $context, \stdClass $course, int $userid): array {
        $run = checkup::get_run((int)$course->id);
        $obstacle = checkup::obstacle($context, $userid);
        $open = [];
        $dismissed = [];
        foreach ($run ? checkup::get_findings($run) : [] as $finding) {
            $row = self::row($finding, $course, $userid);
            if ($row && $finding->timedismissed) {
                $dismissed[] = ['kind' => get_string('type:' . $finding->type, checkup::COMPONENT)] + $row;
            } else if ($row) {
                $open[$finding->type][] = $row;
            }
        }
        $groups = [];
        $types = array_unique([...self::CERTAIN, ...finding::QUICK, ...finding::LINKS, finding::CONTRADICTION]);
        foreach (array_intersect($types, array_keys($open)) as $type) {
            $groups[] = [
                'type' => $type,
                'title' => get_string('type:' . $type, checkup::COMPONENT),
                'about' => get_string('about:' . $type, checkup::COMPONENT),
                'hint' => !in_array($type, self::CERTAIN, true),
                'ai' => $type === finding::CONTRADICTION,
                'count' => count($open[$type]),
                'findings' => $open[$type],
            ];
        }
        return [
            'actionurl' => (new \moodle_url('/admin/tool/privateai_checkup/index.php'))->out(false),
            'courseid' => (int)$course->id,
            'sesskey' => sesskey(),
            'obstacle' => $obstacle['message'],
            'obstacleurl' => $obstacle['url']?->out(false) ?? '',
            'canhint' => $obstacle['message'] === '',
            'running' => checkup::is_running($run),
            'run' => $run ? self::export_run($run) : null,
            'nothing' => $run && !$groups,
            'groups' => $groups,
            'hasdismissed' => (bool)$dismissed,
            'dismissed' => $dismissed,
            'dismissedcount' => count($dismissed),
        ];
    }

    /**
     * What is known about the last check-up.
     *
     * @param \stdClass $run Check-up.
     * @return array
     */
    private static function export_run(\stdClass $run): array {
        $c = checkup::COMPONENT;
        $lost = !checkup::is_running($run);
        $links = (int)$run->linkstate;
        $hints = (int)$run->hintstate;
        $notes = [
            match (true) {
                $links === checkup::NONE => get_string('links:off', $c),
                $links === checkup::DONE => get_string('links:done', $c, ['checked' => (int)$run->linkschecked,
                    'unknown' => (int)$run->linksunknown]),
                $lost => get_string('links:failed', $c),
                default => get_string('links:waiting', $c),
            },
            match (true) {
                $hints === checkup::NONE => get_string('hints:none', $c),
                $hints === checkup::DONE => get_string($run->hintscut ? 'hints:cut' : 'hints:done', $c),
                $hints === checkup::FAILED || $lost => get_string('hints:failed', $c),
                default => get_string('hints:waiting', $c),
            },
        ];
        return ['time' => userdate($run->timestarted, get_string('strftimedatetimeshort', 'langconfig')), 'notes' => $notes];
    }

    /**
     * A finding for the page.
     *
     * @param \stdClass $finding Finding.
     * @param \stdClass $course Course.
     * @param int $userid Who looks at it.
     * @return array|null Null when the place is gone, or this user may not see it.
     */
    private static function row(\stdClass $finding, \stdClass $course, int $userid): ?array {
        $detail = $finding->detail;
        $place = self::place((int)$finding->cmid, (int)$finding->sectionid, $detail['part'] ?? '', $course, $userid);
        if ($place === null) {
            return null;
        }
        $row = ['id' => (int)$finding->id, 'place' => $place, 'text' => '', 'quotes' => [],
            'fixurl' => self::fix_url($finding->fix, (int)$finding->cmid, $course, $userid)];
        if ($finding->type === finding::CONTRADICTION) {
            foreach (['first', 'second'] as $side) {
                $quote = self::quote($detail[$side] ?? [], $course, $userid);
                if (!$quote) {
                    return null;
                }
                $row['quotes'][] = $quote;
            }
            $row['place'] = $detail['about'] !== '' ? $detail['about'] : $place;
            // Each side has its own link, because nobody knows which one is wrong.
            $row['fixurl'] = '';
            return $row;
        }
        foreach (['date', 'start', 'end', 'opens', 'closes'] as $key) {
            if (isset($detail[$key])) {
                $detail[$key] = userdate((int)$detail[$key], get_string('strftimedatetimeshort', 'langconfig'));
            }
        }
        if ($finding->type === 'noalt') {
            $row['fixurl'] = $row['fixurl'] === '' ? '' : (new \moodle_url('/admin/tool/privateai_checkup/picture.php', [
                'courseid' => $course->id,
                'id' => $finding->id,
            ]))->out(false);
            if (isset($detail['alt'])) {
                $row['text'] = $detail['alt'] === '' ? get_string('alt:isdecoration', checkup::COMPONENT)
                    : get_string('alt:saved', checkup::COMPONENT, $detail['alt']);
                return $row;
            }
        }
        $kind = $finding->type === 'deadlink' ? 'deadlink' . ($detail['why'] ?? 'gone') : $finding->type;
        $row['text'] = get_string('found:' . $kind, checkup::COMPONENT, (object)$detail);
        return $row;
    }

    /**
     * One side of a contradiction for the page.
     *
     * @param array $side Side.
     * @param \stdClass $course Course.
     * @param int $userid Who looks at it.
     * @return array|null Null when the place is gone, or this user may not see it.
     */
    private static function quote(array $side, \stdClass $course, int $userid): ?array {
        $cmid = (int)($side['cmid'] ?? 0);
        $place = self::place($cmid, (int)($side['sectionid'] ?? 0), $side['part'] ?? '', $course, $userid);
        if ($place === null) {
            return null;
        }
        $setting = !isset($side['quote']);
        $value = empty($side['time']) ? ($side['value'] ?? '')
            : userdate((int)$side['time'], get_string('strftimedatetimeshort', 'langconfig'));
        $meanings = ['deadline' => 'deadline', 'attempts allowed' => 'attempts', 'how long it takes' => 'timelimit',
            'highest points' => 'points'];
        $meaning = $meanings[$side['meaning'] ?? ''] ?? 'deadline';
        return [
            'place' => $place,
            'setting' => $setting,
            'text' => $setting ? get_string('setting:' . $meaning, checkup::COMPONENT, $value) : $side['quote'],
            'fixurl' => self::fix_url((string)($side['fix'] ?? ''), $cmid, $course, $userid),
        ];
    }

    /**
     * Name of the place of a finding.
     *
     * @param int $cmid Activity, or 0.
     * @param int $sectionid Section, or 0.
     * @param string $part Title of a chapter or page.
     * @param \stdClass $course Course.
     * @param int $userid Who looks at it.
     * @return string|null Null when the place is gone, or this user may not see it.
     */
    private static function place(int $cmid, int $sectionid, string $part, \stdClass $course, int $userid): ?string {
        $modinfo = get_fast_modinfo($course, $userid);
        if ($cmid) {
            $cm = $modinfo->get_cms()[$cmid] ?? null;
            if (!$cm || !$cm->uservisible || $cm->deletioninprogress) {
                return null;
            }
            // Mustache escapes the name.
            $name = $cm->get_formatted_name(['escape' => false]);
            return $part === '' ? $name : $name . ': ' . format_string($part, true, ['context' => $cm->context, 'escape' => false]);
        }
        if ($sectionid) {
            $section = $modinfo->get_section_info_by_id($sectionid);
            return $section?->uservisible ? html_entity_decode(get_section_name($course, $section), ENT_QUOTES) : null;
        }
        return get_string('place:course', checkup::COMPONENT);
    }

    /**
     * Link to the page where something can be changed, for those who may change it.
     *
     * @param string $fix Page.
     * @param int $cmid Activity, or 0.
     * @param \stdClass $course Course.
     * @param int $userid User.
     * @return string Empty when there is none.
     */
    private static function fix_url(string $fix, int $cmid, \stdClass $course, int $userid): string {
        return $fix !== '' && self::may_change($cmid, $fix, $course, $userid) ? (new \moodle_url($fix))->out(false) : '';
    }

    /**
     * Whether somebody may change the place of a finding.
     *
     * @param int $cmid Activity, or 0.
     * @param string $fix Page where it can be changed.
     * @param \stdClass $course Course.
     * @param int $userid User.
     * @return bool
     */
    public static function may_change(int $cmid, string $fix, \stdClass $course, int $userid): bool {
        if (!$cmid) {
            return has_capability('moodle/course:update', \context_course::instance($course->id), $userid);
        }
        $cm = get_fast_modinfo($course, $userid)->get_cms()[$cmid] ?? null;
        $capability = match (true) {
            str_starts_with($fix, '/mod/book/') => 'mod/book:edit',
            str_starts_with($fix, '/mod/lesson/') => 'mod/lesson:edit',
            default => 'moodle/course:manageactivities',
        };
        return $cm && $cm->uservisible && !$cm->deletioninprogress && has_capability($capability, $cm->context, $userid);
    }
}
