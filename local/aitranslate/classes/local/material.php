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
 * A text of an activity that can be translated: a page, a chapter or the description of an assignment.
 *
 * @package    local_aitranslate
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class material {
    /** @var string|null HTML of the text. */
    private ?string $html = null;

    /**
     * Constructor.
     *
     * @param \cm_info $cm Activity.
     * @param int $partid Chapter, 0 when the activity has one text.
     * @param string $title Title as it was written.
     * @param string $text Text as it was written.
     * @param int $format Format of the text.
     * @param array $area File area of the text: component, area and item (null for none).
     * @param \moodle_url $url Page with the original.
     * @param bool $hidden Whether only teachers see it.
     */
    public function __construct(
        /** @var \cm_info Activity. */
        public readonly \cm_info $cm,
        /** @var int Chapter. */
        public readonly int $partid,
        /** @var string Title. */
        public readonly string $title,
        /** @var string Text. */
        private readonly string $text,
        /** @var int Format. */
        private readonly int $format,
        /** @var array File area. */
        private readonly array $area,
        /** @var \moodle_url Page with the original. */
        public readonly \moodle_url $url,
        /** @var bool Whether only teachers see it. */
        public readonly bool $hidden = false,
    ) {
    }

    /**
     * Whether the text already holds several languages.
     *
     * @return bool
     */
    public function is_multilang(): bool {
        return passages::is_multilang($this->title . $this->text);
    }

    /**
     * Everything to translate: the title, the text and the captions of its videos.
     *
     * @return string[] Passages with marks by hash.
     */
    public function passages(): array {
        $texts = $this->heading()->texts() + (new passages($this->html()))->texts();
        foreach ($this->captions() as $file) {
            $texts += (new subtitles($file->get_content()))->texts();
        }
        return $texts;
    }

    /**
     * Title in another language.
     *
     * @param string[] $translations Translations by hash.
     * @return string Plain text.
     */
    public function render_title(array $translations): string {
        return trim(html_to_text($this->heading()->render($translations), 0, false));
    }

    /**
     * Text in another language, as the activity would show it.
     *
     * @param string[] $translations Translations by hash.
     * @param \Closure $captionurl Gets the caption file and returns the address of its translation.
     * @return string HTML
     */
    public function render(array $translations, \Closure $captionurl): string {
        $html = (new passages($this->html()))->render($translations);
        foreach ($this->captions() as $file) {
            foreach (array_unique([$file->get_filename(), rawurlencode($file->get_filename())]) as $name) {
                $html = str_replace('@@PLUGINFILE@@/' . $name, s($captionurl($file)->out(false)), $html);
            }
        }
        [$component, $area, $itemid] = $this->area;
        $html = file_rewrite_pluginfile_urls($html, 'pluginfile.php', $this->cm->context->id, $component, $area, $itemid);
        // The markup is the one of the original, shown with the same rules. Translations are only ever text in it.
        return format_text($html, FORMAT_HTML, ['noclean' => true, 'overflowdiv' => true, 'context' => $this->cm->context]);
    }

    /**
     * Caption files of the videos in the text.
     *
     * @return \stored_file[]
     */
    public function captions(): array {
        if (!preg_match_all('~<track\b[^>]*\bsrc="@@PLUGINFILE@@/([^"?]+\.vtt)~i', $this->html(), $found)) {
            return [];
        }
        [$component, $area, $itemid] = $this->area;
        // Pages count the item in the address only, their files have none.
        $files = array_map(fn(string $name): \stored_file|bool => get_file_storage()->get_file(
            $this->cm->context->id,
            $component,
            $area,
            $component === 'mod_book' ? (int)$itemid : 0,
            '/',
            rawurldecode(html_entity_decode($name))
        ), array_unique($found[1]));
        return array_values(array_filter($files));
    }

    /**
     * The title as a text with passages.
     *
     * @return passages
     */
    private function heading(): passages {
        return new passages(s($this->title));
    }

    /**
     * The text as HTML, before links to files and filters.
     *
     * @return string
     */
    private function html(): string {
        return $this->html ??= $this->format === (int)FORMAT_HTML ? $this->text
            : format_text($this->text, $this->format, ['filter' => false, 'noclean' => true, 'para' => true,
                'context' => $this->cm->context]);
    }
}
