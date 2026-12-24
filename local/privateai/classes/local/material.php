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

use local_privateai\source\registry;

/**
 * Reads teaching material as plain text, for plugins that make something new from it.
 *
 * Activities are read by the same providers that fill the search index, so every plugin that adds content there adds it here.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material {
    /**
     * The teaching material of an activity.
     *
     * @param \context_module $context Activity.
     * @param int $userid User the material is for.
     * @return array[] List of label, text and url.
     * @throws \moodle_exception When the user cannot open the activity, or AI is switched off in it.
     */
    public static function of_activity(\context_module $context, int $userid): array {
        $course = get_course((int)$context->get_course_context()->instanceid);
        $cm = get_fast_modinfo($course, $userid)->get_cms()[$context->instanceid] ?? null;
        if (!$cm || !$cm->uservisible || $cm->deletioninprogress) {
            throw new \moodle_exception('nopermissiontoviewpage');
        }
        if (!context_settings::is_available($context)) {
            throw new \moodle_exception('error:notavailablehere', 'local_privateai');
        }
        $texts = [];
        foreach (registry::for_module($cm->modname) as $provider) {
            // The user chose the activity, hidden or not. What is private beyond that is a hidden part of it.
            foreach ($provider->get_cm_documents(get_fast_modinfo($course, -1)->get_cm($cm->id), false) as $document) {
                if (!$document->isprivate && !$document->userid && !$document->groupid) {
                    $texts[] = ['label' => $document->label, 'text' => $document->text, 'url' => $document->url];
                }
            }
        }
        return $texts;
    }

    /**
     * The text of a document.
     *
     * @param \stored_file $file Document.
     * @return string|null Null while text recognition is still working on it, empty when there is no text.
     */
    public static function of_file(\stored_file $file): ?string {
        $readable = extractor::supports($file->get_filename(), $file->get_mimetype())
            || extractor::is_code($file->get_filename());
        $text = $readable ? trim(extractor::extract($file)) : '';
        if ($text !== '' || !ocr::supports($file)) {
            return $text;
        }
        $text = ocr::text_for($file);
        $failed = (ocr::statuses([(int)$file->get_id()])[$file->get_id()] ?? '') === ocr::FAILED;
        return $text === null && $failed ? '' : $text;
    }
}
