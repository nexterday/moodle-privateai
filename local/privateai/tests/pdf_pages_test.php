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

namespace local_privateai;

use local_privateai\local\pdf_pages;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(pdf_pages::class)]
/**
 * Tests for turning pages of a PDF into pictures.
 *
 * @package    local_privateai
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_privateai\local\pdf_pages
 */
final class pdf_pages_test extends \advanced_testcase {
    /**
     * Only the pages asked for are read, and a range past the end is no error.
     */
    public function test_render(): void {
        global $CFG;
        $this->resetAfterTest();
        if (!api::can_render_pdf()) {
            $this->markTestSkipped('No program for PDF pages on this server.');
        }
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        foreach ([1, 2, 3] as $page) {
            $pdf->AddPage($page === 2 ? 'L' : 'P', 'A5');
            $pdf->Write(10, 'Page ' . $page);
        }
        $path = make_request_directory() . '/three pages.pdf';
        file_put_contents($path, $pdf->Output('', 'S'));
        $pages = pdf_pages::render($path, 2, 5);
        $this->assertCount(2, $pages);
        [$width, $height, $type] = getimagesizefromstring($pages[0]);
        $this->assertGreaterThan($height, $width);
        $this->assertSame(IMAGETYPE_PNG, $type);
        $photo = pdf_pages::render($path, 1, 1, true);
        $this->assertCount(1, $photo);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring($photo[0])[2]);
        // A page of five metres gets a lower resolution.
        $poster = new \pdf('P', 'mm', [5000, 5000]);
        $poster->AddPage();
        file_put_contents($path, $poster->Output('', 'S'));
        $this->assertLessThanOrEqual(7000, getimagesizefromstring(pdf_pages::render($path, 1, 1)[0])[0]);
    }
}
