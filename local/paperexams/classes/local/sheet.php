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
 * Answer sheets to print, with a number on every page and no name.
 *
 * @package    local_paperexams
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sheet {
    /**
     * The code of a page: number of the booklet, page and a check digit, as the engine reads it.
     *
     * @param int $booklet Number.
     * @param int $page Page.
     * @return string
     */
    public static function code(int $booklet, int $page): string {
        $sum = 0;
        foreach (str_split(strrev($booklet . sprintf('%02d', $page))) as $i => $digit) {
            $sum += ($i % 2 ? 1 : 3) * (int)$digit;
        }
        return sprintf('%03d-%d-%d', $booklet, $page, (10 - $sum % 10) % 10);
    }

    /**
     * Send the sheets as a PDF file.
     *
     * @param exam $exam Exam.
     * @param int[] $numbers Booklets.
     * @param string $how Where it goes: D for a download, S for a text (tests).
     * @return string
     */
    public static function send(exam $exam, array $numbers, string $how = 'D'): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        \core_php_time_limit::raise(300);
        raise_memory_limit(MEMORY_EXTRA);
        $name = $exam->cm->get_name();
        $pdf = new \pdf('P', 'mm', 'A4');
        $pdf->setTitle($name);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setAutoPageBreak(false);
        $pdf->setMargins(15, 12, 15);
        $length = (int)$exam->record->length;
        foreach ($numbers as $number) {
            for ($page = 1; $page <= $length; $page++) {
                $pdf->AddPage();
                $pdf->setTextColor(0);
                $pdf->setFont('helvetica', '', 10);
                $pdf->setXY(15, 12);
                $pdf->Cell(110, 5, shorten_text($name, 60), 0, 2);
                $pdf->Cell(110, 5, get_string('sheet:page', exam::COMPONENT, ['page' => $page, 'of' => $length]), 0, 2);
                $pdf->setFont('helvetica', '', 8);
                $pdf->Cell(110, 5, get_string('sheet:noname', exam::COMPONENT));
                $pdf->setFont('courier', 'B', 26);
                $pdf->setXY(125, 12);
                $pdf->Cell(70, 12, self::code((int)$number, $page), 0, 0, 'R');
                $pdf->setLineStyle(['width' => 0.1, 'color' => [205, 205, 205]]);
                for ($y = 40; $y <= 285; $y += 9) {
                    $pdf->Line(15, $y, 195, $y);
                }
            }
        }
        return (string)$pdf->Output(clean_filename($name) . '.pdf', $how);
    }
}
