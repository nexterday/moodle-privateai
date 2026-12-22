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

namespace local_privateai\ocr;

use local_privateai\api;
use local_privateai\backend\factory;
use local_privateai\config;
use local_privateai\local\extractor;

/**
 * Reads scans with the vision model of Private AI, one page at a time.
 *
 * Images go to the model as they are. PDF pages are first turned into pictures with pdftoppm (poppler-utils, next to
 * pdftotext) or, without it, with the PHP Imagick extension. Slower than a text recognition worker, but it needs no
 * extra server and also reads handwriting and formulas reasonably well.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class vision implements driver_interface {
    /** @var string[] Images the model reads directly. */
    public const IMAGES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** @var int Resolution of page pictures, dots per inch. */
    public const DPI = 150;

    /** @var string Instruction for each page. */
    public const PROMPT = 'Transcribe all text on this page exactly as written, in reading order. Keep headings and lists '
        . 'on their own lines. Write formulas in plain text. Return only the text, without comments. If the page has no '
        . 'text, return nothing.';

    /**
     * Constructor.
     *
     * @param int $maxpages Most pages read per file.
     */
    public function __construct(
        /** @var int Most pages read per file. */
        private readonly int $maxpages = 50,
    ) {
    }

    /**
     * Whether a vision model is set.
     *
     * @return bool
     */
    public static function has_model(): bool {
        return factory::for_purpose('vision')->get_model('vision') !== '';
    }

    /**
     * How PDF pages can be turned into pictures here.
     *
     * @return string pdftoppm, imagick or an empty string.
     */
    public static function renderer(): string {
        if (is_executable(self::pdftoppm())) {
            return 'pdftoppm';
        }
        return class_exists('Imagick') ? 'imagick' : '';
    }

    #[\Override]
    public function supports(string $mimetype): bool {
        if (!self::has_model()) {
            return false;
        }
        return in_array($mimetype, self::IMAGES, true) || ($mimetype === 'application/pdf' && self::renderer() !== '');
    }

    #[\Override]
    public function recognise(\stored_file $file): array {
        if (!self::has_model()) {
            throw new \moodle_exception('error:novision', 'local_privateai');
        }
        $pages = $file->get_mimetype() === 'application/pdf' ? $this->pages($file) : [(string)$file->get_content()];
        $texts = [];
        foreach ($pages as $image) {
            $texts[] = trim(api::vision_analyze($image, self::PROMPT, ['component' => 'local_privateai', 'userid' => 0,
                'purpose' => 'ocr']));
        }
        return ['text' => implode("\n\n", array_filter($texts, fn(string $t): bool => $t !== '')), 'pages' => count($pages)];
    }

    /**
     * Pictures of the pages of a PDF.
     *
     * @param \stored_file $file PDF.
     * @return string[] PNG images.
     */
    private function pages(\stored_file $file): array {
        $renderer = self::renderer();
        if ($renderer === '') {
            throw new \moodle_exception('error:ocrnorender', 'local_privateai');
        }
        $path = $file->copy_content_to_temp('local_privateai');
        if (!$path) {
            throw new \moodle_exception('error:ocrfile', 'local_privateai');
        }
        try {
            return $renderer === 'pdftoppm' ? $this->pdftoppm_pages($path) : $this->imagick_pages($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Render pages with pdftoppm.
     *
     * @param string $path PDF on disk.
     * @return string[]
     */
    private function pdftoppm_pages(string $path): array {
        $dir = make_request_directory();
        extractor::run([self::pdftoppm(), '-r', (string)self::DPI, '-png', '-l', (string)$this->maxpages, '-q', $path,
            $dir . '/page']);
        $files = glob($dir . '/page*.png') ?: [];
        natsort($files);
        return array_values(array_map(fn(string $f): string => (string)file_get_contents($f), $files));
    }

    /**
     * Render pages with Imagick.
     *
     * @param string $path PDF on disk.
     * @return string[]
     */
    private function imagick_pages(string $path): array {
        $pages = [];
        for ($i = 0; $i < $this->maxpages; $i++) {
            $image = new \Imagick();
            $image->setResolution(self::DPI, self::DPI);
            try {
                $image->readImage($path . '[' . $i . ']');
            } catch (\ImagickException $e) {
                // Past the last page.
                break;
            }
            $image->setImageFormat('png');
            $pages[] = $image->getImageBlob();
            $image->clear();
        }
        return $pages;
    }

    /**
     * Path of pdftoppm: next to pdftotext.
     *
     * @return string
     */
    public static function pdftoppm(): string {
        $pdftotext = trim((string)config::get('pathtopdftotext', '/usr/bin/pdftotext'));
        return ($pdftotext !== '' ? dirname($pdftotext) : '/usr/bin') . '/pdftoppm';
    }
}
