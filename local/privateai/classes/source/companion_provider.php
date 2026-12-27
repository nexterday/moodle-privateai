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
use local_privateai\local\companion;
use local_privateai\local\material;

/**
 * Indexes the companion files of SCORM packages and external tools, whose own content cannot be read.
 *
 * Answers cite the activity, not the file, because learners cannot open the file.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class companion_provider implements provider_interface {
    #[\Override]
    public function get_sourcetype(): string {
        return 'companion';
    }

    #[\Override]
    public function is_enabled(): bool {
        return config::source_enabled('files');
    }

    #[\Override]
    public function get_modnames(): array {
        return companion::MODULES;
    }

    #[\Override]
    public function get_course_documents(\stdClass $course): iterable {
        return [];
    }

    #[\Override]
    public function get_cm_documents(\cm_info $cm, bool $isprivate): iterable {
        $maxbytes = (int)config::get('maxfilesize', 20) * 1024 * 1024;
        foreach (companion::files($cm->context) as $file) {
            $text = $file->get_filesize() > $maxbytes ? '' : trim((string)material::of_file($file));
            if ($text === '') {
                continue;
            }
            yield new document(
                'companion',
                (int)$file->get_id(),
                (int)$cm->course,
                (int)$cm->id,
                $cm->get_formatted_name(['escape' => false]),
                $text,
                (new \moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]))->out_as_local_url(false),
                0,
                0,
                $isprivate
            );
        }
    }
}
