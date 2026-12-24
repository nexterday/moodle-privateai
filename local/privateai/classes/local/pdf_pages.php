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

use local_privateai\ocr\vision;

/**
 * Pictures of the pages of a PDF.
 *
 * Uses pdftoppm (poppler-utils, next to pdftotext), Ghostscript, which Moodle needs for annotations in assignments anyway,
 * or the PHP extension Imagick. The first one that is there is taken. Many Linux distributions forbid Imagick to read PDF
 * files, so it comes last and has to show that it can.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdf_pages {
    /** @var int Resolution, dots per inch. */
    public const DPI = 150;

    /** @var int Resolution for finding the size of a page. */
    private const PROBE_DPI = 10;

    /** @var int Longest side of a picture in pixels. */
    private const MAX_SIDE = 7000;

    /**
     * How pages can be turned into pictures here.
     *
     * @return string pdftoppm, ghostscript, imagick or an empty string.
     */
    public static function renderer(): string {
        if (is_executable(vision::pdftoppm())) {
            return 'pdftoppm';
        }
        if (is_executable(self::ghostscript())) {
            return 'ghostscript';
        }
        return self::imagick_reads_pdf() ? 'imagick' : '';
    }

    /**
     * Whether Imagick is there and the server lets it read PDF files.
     *
     * @return bool
     */
    private static function imagick_reads_pdf(): bool {
        static $reads = null;
        if ($reads === null) {
            $reads = false;
            if (class_exists('Imagick')) {
                try {
                    $image = new \Imagick();
                    $image->setResolution(self::PROBE_DPI, self::PROBE_DPI);
                    $image->readImageBlob("%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
                        . "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
                        . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 72 72]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
                    $reads = $image->getNumberImages() > 0;
                } catch (\ImagickException) {
                    $reads = false;
                }
            }
        }
        return $reads;
    }

    /**
     * Pictures of some pages.
     *
     * @param string $path PDF on disk.
     * @param int $first First page, from 1.
     * @param int $count Most pages.
     * @param bool $photo Whether to make JPEG images, which are much smaller for scans, and not PNG images.
     * @return string[] Images. Fewer than asked for when the PDF ends before.
     */
    public static function render(string $path, int $first, int $count, bool $photo = false): array {
        $last = $first + $count - 1;
        $renderer = self::renderer();
        if ($renderer === 'imagick') {
            return self::imagick($path, $first, $last, $photo);
        }
        if ($renderer === '') {
            throw new \moodle_exception('error:ocrnorender', 'local_privateai');
        }
        $dir = make_request_directory();
        // A page can be metres wide, so a small picture shows its size first.
        extractor::run(self::command($renderer, $path, $first, $last, self::PROBE_DPI, true, $dir . '/size'));
        $longest = 1;
        foreach (glob($dir . '/size*') ?: [] as $file) {
            $longest = max($longest, ...array_slice(getimagesize($file) ?: [1, 1], 0, 2));
            @unlink($file);
        }
        $dpi = self::dpi_for($longest);
        extractor::run(self::command($renderer, $path, $first, $last, $dpi, $photo, $dir . '/page'));
        $files = glob($dir . '/page*') ?: [];
        natsort($files);
        return array_values(array_filter(array_map(static function (string $file): string {
            $image = (string)file_get_contents($file);
            @unlink($file);
            return $image;
        }, $files)));
    }

    /**
     * Resolution at which a page stays within the limit.
     *
     * @param int $longest Longest side in pixels at the resolution for finding the size.
     * @return int
     */
    private static function dpi_for(int $longest): int {
        return max(1, (int)min(self::DPI, floor(self::MAX_SIDE * self::PROBE_DPI / max(1, $longest))));
    }

    /**
     * Command that writes pictures of pages.
     *
     * @param string $renderer pdftoppm or ghostscript.
     * @param string $path PDF on disk.
     * @param int $first First page.
     * @param int $last Last page.
     * @param int $dpi Resolution.
     * @param bool $photo Whether to make JPEG images.
     * @param string $target Beginning of the paths of the pictures.
     * @return string[]
     */
    private static function command(
        string $renderer,
        string $path,
        int $first,
        int $last,
        int $dpi,
        bool $photo,
        string $target
    ): array {
        return $renderer === 'pdftoppm'
            ? [vision::pdftoppm(), '-r', (string)$dpi, $photo ? '-jpeg' : '-png', '-f', (string)$first, '-l', (string)$last, '-q',
                $path, $target]
            : [self::ghostscript(), '-q', '-dNOPAUSE', '-dBATCH', '-dSAFER', '-sDEVICE=' . ($photo ? 'jpeg' : 'png16m'),
                '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', '-r' . $dpi, "-dFirstPage=$first", "-dLastPage=$last",
                "-sOutputFile=$target%05d.img", $path];
    }

    /**
     * Render pages with Imagick.
     *
     * @param string $path PDF on disk.
     * @param int $first First page.
     * @param int $last Last page.
     * @param bool $photo Whether to make JPEG images.
     * @return string[]
     */
    private static function imagick(string $path, int $first, int $last, bool $photo): array {
        $pages = [];
        for ($i = $first - 1; $i < $last; $i++) {
            $image = new \Imagick();
            try {
                $image->setResolution(self::PROBE_DPI, self::PROBE_DPI);
                $image->pingImage($path . '[' . $i . ']');
                $dpi = self::dpi_for(max($image->getImageWidth(), $image->getImageHeight()));
                $image->clear();
                $image->setResolution($dpi, $dpi);
                $image->readImage($path . '[' . $i . ']');
            } catch (\ImagickException) {
                // Past the last page.
                break;
            }
            if ($photo) {
                $image->setImageBackgroundColor('white');
                $image = $image->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            }
            $image->setImageFormat($photo ? 'jpeg' : 'png');
            $pages[] = $image->getImageBlob();
            $image->clear();
        }
        return $pages;
    }

    /**
     * Path of Ghostscript, as set for the whole site.
     *
     * @return string
     */
    private static function ghostscript(): string {
        global $CFG;
        return trim((string)($CFG->pathtogs ?? '/usr/bin/gs'));
    }
}
