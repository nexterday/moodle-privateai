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

namespace local_privateai\source;

use local_privateai\config;
use local_privateai\local\extractor;
use local_privateai\local\ocr;

/**
 * Indexes files of File and Folder activities (PDF, Word, PowerPoint, OpenDocument, text, Markdown, CSV and HTML).
 *
 * Files without a text layer, such as scans and photographed worksheets, use the text that text recognition found. A
 * file it has not read yet is queued for it and indexed once its text is there.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class file_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'file';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('files');
    }

    #[\Override]
    public function get_modnames(): array {
        return ['resource', 'folder'];
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        $fs = get_file_storage();
        $files = $fs->get_area_files($cm->context->id, 'mod_' . $cm->modname, 'content', false, 'sortorder DESC, id ASC', false);
        $maxbytes = (int)config::get('maxfilesize', 20) * 1024 * 1024;
        foreach ($files as $file) {
            if ($file->get_filesize() > $maxbytes) {
                continue;
            }
            $readable = extractor::supports($file->get_filename(), $file->get_mimetype());
            $text = $readable ? extractor::extract($file) : '';
            if (trim($text) === '' && ($readable || ocr::supports($file))) {
                $text = (string)ocr::text_for($file);
            }
            if (trim($text) === '') {
                continue;
            }
            $url = \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                $file->get_component(),
                $file->get_filearea(),
                $cm->modname === 'resource' ? 0 : $file->get_itemid(),
                $file->get_filepath(),
                $file->get_filename()
            );
            $label = $cm->get_formatted_name(['escape' => false]) . ($cm->modname === 'folder' ? ': ' . $file->get_filename() : '');
            yield new document(
                'file',
                (int)$file->get_id(),
                (int)$cm->course,
                (int)$cm->id,
                $label,
                $file->get_filename() . "\n" . $text,
                $url->out_as_local_url(false),
                0,
                0,
                $isprivate
            );
        }
    }
}
