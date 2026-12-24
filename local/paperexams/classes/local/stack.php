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

namespace local_paperexams\local;

/**
 * Takes an uploaded file with scans apart.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class stack {
    /** @var int Pages that are made into pictures at a time, because pictures need memory. */
    private const PORTION = 10;

    /** @var int A model reads the pages, and the user knew that they leave the servers of the institution. */
    public const OUTSIDE = 2;

    /** @var int Longest side of a picture. More does not help to read it. */
    private const LONGEST = 2200;

    /**
     * Keep the uploaded files and have them taken apart in the background.
     *
     * @param exam $exam Exam.
     * @param int $draftid Draft area with the files.
     * @param int $userid Who uploaded them.
     * @param bool $reading Whether a model should read the pages.
     * @return int Number of files.
     */
    public static function add(exam $exam, int $draftid, int $userid, bool $reading): int {
        global $DB;
        $reads = $reading ? (reader::sends_outside() ? self::OUTSIDE : 1) : 0;
        $storage = get_file_storage();
        $files = $storage->get_area_files(
            \context_user::instance($userid)->id,
            'user',
            'draft',
            $draftid,
            'filename',
            false
        );
        foreach ($files as $file) {
            $id = $DB->insert_record(pages::STACKS, (object)['cmid' => $exam->cm->id, 'userid' => $userid,
                'filename' => $file->get_filename(), 'reading' => $reads, 'timecreated' => time()]);
            $storage->create_file_from_storedfile(['contextid' => $exam->context->id, 'component' => exam::COMPONENT,
                'filearea' => pages::UPLOADS, 'itemid' => $id, 'filepath' => '/'], $file);
            \local_paperexams\event\scan_uploaded::create(['objectid' => $id, 'context' => $exam->context, 'userid' => $userid])
                ->trigger();
            \local_paperexams\task\import_stack::queue((int)$id, $userid);
        }
        return count($files);
    }

    /**
     * Take a file apart.
     *
     * @param exam $exam Exam.
     * @param \stdClass $stack Scan.
     * @return int Number of pages.
     */
    public static function import(exam $exam, \stdClass $stack): int {
        global $DB;
        $files = get_file_storage()->get_area_files(
            $exam->context->id,
            exam::COMPONENT,
            pages::UPLOADS,
            $stack->id,
            'id',
            false
        );
        $file = reset($files);
        if (!$file) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        // After a run that broke off.
        pages::delete($exam, $DB->get_fieldset_select(pages::TABLE, 'id', 'stackid = ?', [$stack->id]));
        $total = $DB->count_records(pages::TABLE, ['cmid' => $exam->cm->id]);
        $count = 0;
        if ($file->get_mimetype() === 'application/pdf') {
            do {
                $pictures = \local_privateai\api::render_pdf($file, $count + 1, self::PORTION);
                foreach ($pictures as $picture) {
                    if ($total + $count >= pages::MOST) {
                        throw new \moodle_exception('stack:toomany', exam::COMPONENT, '', pages::MOST);
                    }
                    self::store($exam, $stack, ++$count, $picture);
                }
            } while (count($pictures) === self::PORTION);
        } else {
            self::store($exam, $stack, ++$count, $file->get_content());
        }
        if (!$count) {
            throw new \moodle_exception('stack:empty', exam::COMPONENT);
        }
        // The pages are enough. A second copy would only be more to protect.
        get_file_storage()->delete_area_files($exam->context->id, exam::COMPONENT, pages::UPLOADS, $stack->id);
        $DB->set_field(pages::STACKS, 'state', 1, ['id' => $stack->id]);
        return $count;
    }

    /**
     * Keep a page.
     *
     * @param exam $exam Exam.
     * @param \stdClass $stack Scan.
     * @param int $position Place in the scan.
     * @param string $picture Image.
     */
    private static function store(exam $exam, \stdClass $stack, int $position, string $picture): void {
        global $DB;
        $picture = self::tidy($picture);
        $id = $DB->insert_record(pages::TABLE, (object)['cmid' => $exam->cm->id, 'stackid' => $stack->id, 'position' => $position,
            'state' => $stack->reading ? pages::WAITING : pages::UNREAD]);
        get_file_storage()->create_file_from_string(['contextid' => $exam->context->id, 'component' => exam::COMPONENT,
            'filearea' => pages::AREA, 'itemid' => $id, 'filepath' => '/', 'filename' => 'page.jpg'], $picture);
    }

    /**
     * Turn a photograph upright, make it smaller and take out what the camera wrote into it, such as the place.
     *
     * @param string $picture Image.
     * @return string JPEG image.
     */
    private static function tidy(string $picture): string {
        $size = @getimagesizefromstring($picture);
        // A picture this large would need more memory than there is.
        if (!$size || $size[0] * $size[1] > 50000000) {
            throw new \moodle_exception('stack:nopicture', exam::COMPONENT);
        }
        raise_memory_limit(MEMORY_EXTRA);
        $image = @imagecreatefromstring($picture);
        if (!$image) {
            throw new \moodle_exception('stack:nopicture', exam::COMPONENT);
        }
        $turn = 0;
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($picture));
            $turn = [3 => 180, 6 => 270, 8 => 90][(int)($exif['Orientation'] ?? 0)] ?? 0;
        }
        $image = $turn ? imagerotate($image, $turn, 0) : $image;
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::LONGEST / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int)round($width * $scale)), max(1, (int)round($height * $scale)));
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        ob_start();
        imagejpeg($target, null, 85);
        return (string)ob_get_clean();
    }
}
