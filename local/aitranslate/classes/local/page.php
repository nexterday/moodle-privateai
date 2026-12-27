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

/**
 * Data for the pages of the translations.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page {
    /**
     * Page of a course.
     *
     * @param int $courseid Course.
     * @param string $lang Language, empty to choose one.
     * @return \moodle_url
     */
    public static function url(int $courseid, string $lang = ''): \moodle_url {
        return new \moodle_url('/local/aitranslate/index.php', ['courseid' => $courseid] + ($lang === '' ? [] : ['to' => $lang]));
    }

    /**
     * Page to compare and change a translation.
     *
     * @param int $itemid Translation.
     * @return \moodle_url
     */
    public static function edit_url(int $itemid): \moodle_url {
        return new \moodle_url('/local/aitranslate/edit.php', ['id' => $itemid]);
    }

    /**
     * The texts of a course and their translations.
     *
     * @param \stdClass $course Course.
     * @param string $lang Language, empty when none was chosen.
     * @return array
     */
    public static function course(\stdClass $course, string $lang): array {
        $obstacle = translations::obstacle(\context_course::instance($course->id));
        $data = [
            'actionurl' => self::url((int)$course->id)->out_omit_querystring(),
            'courseid' => (int)$course->id,
            'sesskey' => sesskey(),
            'languages' => self::menu($lang),
            'lang' => $lang,
            'obstacle' => $obstacle['message'],
            'obstacleurl' => $obstacle['url']?->out(false),
            'rows' => [],
        ];
        if ($lang === '') {
            return $data;
        }
        $items = translations::of_course((int)$course->id, $lang);
        foreach (materials::of_course($course) as $material) {
            $data['rows'][] = self::row($material, $items[$material->cm->id . '-' . $material->partid] ?? null);
        }
        $canask = array_filter($data['rows'], static fn(array $row): bool => $row['canask']);
        return $data + [
            'language' => languages::name($lang),
            'unchecked' => !in_array($lang, languages::CHECKED, true),
            'hasrows' => (bool)$data['rows'],
            'canask' => $obstacle['message'] === '' && $canask,
        ];
    }

    /**
     * Languages to choose from.
     *
     * @param string $chosen Chosen language.
     * @return array[]
     */
    private static function menu(string $chosen): array {
        $menu = [];
        foreach (languages::menu() as $code => $name) {
            $menu[] = ['code' => $code, 'name' => $name, 'selected' => (string)$code === $chosen];
        }
        return $menu;
    }

    /**
     * A text of the course.
     *
     * @param material $material Text.
     * @param \stdClass|null $item Its translation.
     * @return array
     */
    private static function row(material $material, ?\stdClass $item): array {
        $c = translations::COMPONENT;
        $title = format_string($material->title, true, ['context' => $material->cm->context, 'escape' => false]);
        $row = [
            'key' => $material->cm->id . '-' . $material->partid,
            'title' => $material->partid ? $material->cm->get_formatted_name(['escape' => false]) . ': ' . $title : $title,
            'kind' => $material->cm->get_module_type_name(),
            'url' => $material->url->out(false),
            'editurl' => $item && $item->status !== translations::QUEUED ? self::edit_url((int)$item->id)->out(false) : '',
        ];
        if ($material->is_multilang()) {
            return $row + ['canask' => false, 'status' => get_string('status:multilang', $c)];
        }
        $open = $item ? translations::open($item, $material) : $material->passages();
        $status = [match (true) {
            !$item => get_string($open ? 'status:none' : 'status:empty', $c),
            $item->status === translations::QUEUED => get_string('status:queued', $c),
            $item->status === translations::FAILED => get_string('status:failed', $c, $item->error),
            (bool)$item->shown => get_string('status:shown', $c),
            default => get_string('status:draft', $c),
        }];
        if ($item && $open && $item->status !== translations::QUEUED) {
            $status[] = get_string('status:open', $c, count($open));
        }
        return $row + ['canask' => $open && (!$item || $item->status !== translations::QUEUED), 'status' => implode(' ', $status)];
    }

    /**
     * A translation next to its original.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @return array
     */
    public static function edit(\stdClass $item, material $material): array {
        $c = translations::COMPONENT;
        $parts = translations::parts((int)$item->id);
        $rows = [];
        foreach ($material->passages() as $hash => $original) {
            $part = $parts[$hash] ?? null;
            $problems = array_filter(explode(',', (string)($part->problems ?? '')));
            $translation = (string)($part->translation ?? '');
            $rows[] = [
                'number' => count($rows) + 1,
                'hash' => $hash,
                'original' => $original,
                'translation' => $translation,
                'height' => min(12, max(2, (int)ceil(\core_text::strlen($original) / 45))),
                'problems' => array_values(array_map(static fn(string $problem): array => [
                    'text' => get_string('problem:' . $problem, $c)], $problems)),
                'new' => $translation === '' && !$problems,
                'unseen' => $item->shown && $translation !== '' && $translation !== (string)$part->shown,
            ];
        }
        $obstacle = translations::obstacle($material->cm->context)['message'];
        return [
            'actionurl' => self::edit_url((int)$item->id)->out_omit_querystring(),
            'id' => (int)$item->id,
            'sesskey' => sesskey(),
            'title' => format_string($material->title, true, ['context' => $material->cm->context, 'escape' => false]),
            'language' => languages::name($item->lang),
            'tag' => $item->lang,
            'direction' => languages::direction($item->lang),
            'shown' => (bool)$item->shown,
            'rows' => $rows,
            'doubtful' => count(array_filter($rows, static fn(array $row): bool => (bool)$row['problems'])),
            'open' => count(array_filter($rows, static fn(array $row): bool => $row['translation'] === '')),
            'cantranslate' => $obstacle === '',
            'originalurl' => $material->url->out(false),
            'previewurl' => (new \moodle_url(
                translations::view_url((int)$item->cmid, (int)$item->partid, $item->lang),
                ['draft' => 1]
            ))->out(false),
            'backurl' => self::url((int)$item->courseid, $item->lang)->out(false),
        ];
    }

    /**
     * A translation as learners read it.
     *
     * @param \stdClass $item Translation.
     * @param material $material Text.
     * @param bool $draft Whether a teacher looks at the draft.
     * @return array
     */
    public static function read(\stdClass $item, material $material, bool $draft): array {
        $texts = translations::texts($item, $draft);
        $url = static fn(\stored_file $file): \moodle_url => new \moodle_url('/local/aitranslate/captions.php', ['id' => $item->id,
            'file' => $file->get_filename()] + ($draft ? ['draft' => 1] : []));
        [$previous, $next] = self::neighbours($item, $material);
        return [
            'title' => $material->render_title($texts),
            'html' => $material->render($texts, $url),
            'language' => languages::own_name($item->lang),
            'tag' => $item->lang,
            'direction' => languages::direction($item->lang),
            'draft' => $draft,
            'mixed' => (bool)array_diff_key($material->passages(), $texts),
            'originalurl' => $material->url->out(false),
            'previousurl' => $previous,
            'nexturl' => $next,
            'editurl' => $draft ? self::edit_url((int)$item->id)->out(false) : '',
        ];
    }

    /**
     * The chapters before and after a chapter: translated, or else the original.
     *
     * @param \stdClass $item Translation.
     * @param material $material Chapter.
     * @return string[] Two addresses, empty when there is none.
     */
    private static function neighbours(\stdClass $item, material $material): array {
        if (!$material->partid) {
            return ['', ''];
        }
        $all = materials::readable($material->cm);
        $at = array_search($material->partid, array_map(static fn(material $entry): int => $entry->partid, $all), true);
        return array_map(static function (int $step) use ($all, $at, $item): string {
            $other = $all[$at + $step] ?? null;
            if ($at === false || !$other) {
                return '';
            }
            $translated = translations::get((int)$item->cmid, $other->partid, $item->lang)?->shown;
            return ($translated ? translations::view_url((int)$item->cmid, $other->partid, $item->lang) : $other->url)->out(false);
        }, [-1, 1]);
    }
}
