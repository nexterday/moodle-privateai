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

use local_privateai\api;

/**
 * A picture in a text of the course that has no description. A teacher writes one, or checks what a model suggests.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class picture {
    /** @var string Task of the engine. */
    public const TASK = 'write_alt_text';

    /** @var int Longest description. */
    public const LONGEST = 500;

    /** @var int Largest file that is shown and sent. */
    private const MAX_BYTES = 10 * 1024 * 1024;

    /** @var int Models see no more than this many pixels in a row. */
    private const MAX_WIDTH = 1600;

    /**
     * Constructor.
     *
     * @param \stdClass $finding Finding with decoded details.
     * @param array $text Text with the picture, see course_scan::texts().
     * @param string $tag The picture in the text.
     */
    private function __construct(
        /** @var \stdClass Finding. */
        public readonly \stdClass $finding,
        /** @var array Text. */
        private readonly array $text,
        /** @var string Tag. */
        private readonly string $tag
    ) {
    }

    /**
     * Pictures of a text that say nothing to somebody who does not see them.
     *
     * @param string $html Text.
     * @return string[] Names of the files by key.
     */
    public static function undescribed(string $html): array {
        $found = [];
        foreach (html::tags($html, 'img') as $tag) {
            if (self::is_undescribed($tag)) {
                $found[self::key($tag)] = self::name($tag);
            }
        }
        return $found;
    }

    /**
     * Whether a picture lacks a description. An empty one says that the picture is only decoration.
     *
     * @param string $tag Tag.
     * @return bool
     */
    private static function is_undescribed(string $tag): bool {
        $alt = html::attribute($tag, 'alt');
        $ishidden = in_array(html::attribute($tag, 'role'), ['presentation', 'none'], true)
            || html::attribute($tag, 'aria-hidden') === 'true';
        return !$ishidden && trim((string)html::attribute($tag, 'src')) !== ''
            && ($alt === null || preg_match('~^[^<>]*\.(?:png|jpe?g|gif|svg|webp|bmp|tiff?)$~i', trim($alt)));
    }

    /**
     * What tells a picture from others in the same text.
     *
     * @param string $tag Tag.
     * @return string
     */
    private static function key(string $tag): string {
        return sha1((string)html::attribute($tag, 'src'));
    }

    /**
     * Name of the file.
     *
     * @param string $tag Tag.
     * @return string
     */
    private static function name(string $tag): string {
        $src = (string)html::attribute($tag, 'src');
        return str_starts_with($src, 'data:') ? '-' : shorten_text(urldecode(basename((string)strtok($src, '?#'))), 80, true);
    }

    /**
     * Load the picture of a finding, for somebody who may change the text.
     *
     * @param \stdClass $course Course.
     * @param int $id Finding.
     * @param int $userid User.
     * @return self|null Null when the picture is no longer there.
     */
    public static function load(\stdClass $course, int $id, int $userid): ?self {
        global $DB;
        $finding = $DB->get_record(checkup::FINDINGS, ['id' => $id, 'courseid' => $course->id, 'type' => 'noalt']);
        if (!$finding) {
            return null;
        }
        if (!page::may_change((int)$finding->cmid, $finding->fix, $course, $userid)) {
            throw new \required_capability_exception(
                $finding->cmid ? \context_module::instance($finding->cmid) : \context_course::instance($course->id),
                $finding->cmid ? 'moodle/course:manageactivities' : 'moodle/course:update',
                'nopermissions',
                ''
            );
        }
        $finding->detail = json_decode($finding->detail, true) ?: [];
        foreach ((new course_scan($course))->texts() as $text) {
            $isplace = $text['cmid'] === (int)$finding->cmid && $text['sectionid'] === (int)$finding->sectionid
                && $text['fix'] === $finding->fix;
            foreach ($isplace ? html::tags($text['html'], 'img') : [] as $tag) {
                if (self::key($tag) === $finding->detail['key'] && (self::is_undescribed($tag) || self::is_ours($tag, $finding))) {
                    return new self($finding, $text, $tag);
                }
            }
        }
        return null;
    }

    /**
     * Whether a picture still has the description that was saved here.
     *
     * @param string $tag Tag.
     * @param \stdClass $finding Finding.
     * @return bool
     */
    private static function is_ours(string $tag, \stdClass $finding): bool {
        return isset($finding->detail['alt']) && html::attribute($tag, 'alt') === $finding->detail['alt'];
    }

    /**
     * The description that was saved here.
     *
     * @return string|null Empty for decoration, null when nothing was saved.
     */
    public function saved(): ?string {
        return self::is_ours($this->tag, $this->finding) ? $this->finding->detail['alt'] : null;
    }

    /**
     * The picture as an address with its content, so that every place of a course shows it in the same way.
     *
     * @return string Empty when the file is not on this site.
     */
    public function preview(): string {
        $file = $this->file();
        return $file ? 'data:' . $file->get_mimetype() . ';base64,' . base64_encode($file->get_content()) : '';
    }

    /**
     * The words around the picture, which say what it is for.
     *
     * @return string
     */
    public function around(): string {
        $html = $this->text['html'];
        $place = (int)strpos($html, $this->tag);
        $before = html::words(substr($html, 0, $place));
        $after = html::words(substr($html, $place + strlen($this->tag)));
        return trim(\core_text::substr($before, -min(600, \core_text::strlen($before))) . ' ' . \core_text::substr($after, 0, 600));
    }

    /**
     * Whether a model can look at the picture.
     *
     * @return bool
     */
    public function is_readable(): bool {
        return (bool)$this->file()?->is_valid_image();
    }

    /**
     * Have a model suggest a description. Nothing is saved.
     *
     * @param \context $context Course.
     * @param int $userid User.
     * @return string
     */
    public function suggest(\context $context, int $userid): string {
        $file = $this->file();
        $info = $file && $this->is_readable() ? $file->get_imageinfo() : null;
        if (!$info) {
            throw new \moodle_exception('alt:unreadable', checkup::COMPONENT);
        }
        $image = $info['width'] > self::MAX_WIDTH ? $file->resize_image(self::MAX_WIDTH, null) : $file;
        $language = api::get_settings($context)['language'] ?? '';
        $answer = api::run_task(self::TASK, ['around' => $this->around(), 'language' => $language ?: current_language()], [
            'component' => checkup::COMPONENT,
            'userid' => $userid,
            'context' => $context,
            'images' => [$image ?: $file],
        ]);
        $text = is_string($answer['text'] ?? null) ? trim(clean_param($answer['text'], PARAM_TEXT)) : '';
        if ($text === '') {
            throw new \moodle_exception('alt:noanswer', checkup::COMPONENT);
        }
        return \core_text::substr($text, 0, self::LONGEST);
    }

    /**
     * Write a description into the text, wherever it shows this picture without one.
     *
     * @param string $alt Description, empty when the picture is only decoration.
     */
    public function describe(string $alt): void {
        $alt = trim($alt);
        $saved = $this->saved();
        $detail = ['alt' => $alt] + $this->finding->detail;
        // A name of a file that stood there comes back with undo.
        $detail['before'] = $saved === null ? html::attribute($this->tag, 'alt') : ($this->finding->detail['before'] ?? null);
        $role = $alt === '' ? ['role' => 'presentation'] : ($saved === '' ? ['role' => null] : []);
        $this->save($detail, ['alt' => $alt] + $role);
    }

    /**
     * Take back what was saved.
     */
    public function undo(): void {
        if ($this->saved() === null) {
            return;
        }
        $detail = $this->finding->detail;
        $before = $detail['before'] ?? null;
        unset($detail['alt'], $detail['before']);
        $this->save($detail, ['alt' => $before] + ($this->saved() === '' ? ['role' => null] : []));
    }

    /**
     * Save the text and what is known about the picture.
     *
     * @param array $detail New details of the finding.
     * @param array $values New attributes.
     */
    private function save(array $detail, array $values): void {
        global $DB;
        $key = $this->finding->detail['key'];
        $html = html::replace($this->text['html'], 'img', function (string $tag) use ($key, $values): string {
            $ischanged = self::key($tag) === $key && (self::is_undescribed($tag) || self::is_ours($tag, $this->finding));
            return $ischanged ? html::change($tag, $values) : $tag;
        });
        $transaction = $DB->start_delegated_transaction();
        text_store::save((int)$this->finding->courseid, $this->text, $html);
        $DB->set_field(checkup::FINDINGS, 'detail', json_encode($detail), ['id' => $this->finding->id]);
        $transaction->allow_commit();
    }

    /**
     * The file in the text.
     *
     * @return \stored_file|null Null when it is on another site, missing or too large.
     */
    private function file(): ?\stored_file {
        $src = (string)html::attribute($this->tag, 'src');
        if (!preg_match('~^@@PLUGINFILE@@(/[^?#]+)~', $src, $match)) {
            return null;
        }
        $path = urldecode($match[1]);
        $file = get_file_storage()->get_file(...[...$this->text['files'], rtrim(dirname($path), '/') . '/', basename($path)]);
        $isimage = $file && str_starts_with((string)$file->get_mimetype(), 'image/');
        return $isimage && $file->get_filesize() <= self::MAX_BYTES ? $file : null;
    }
}
