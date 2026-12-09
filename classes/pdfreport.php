<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_clientportal;

/**
 * Simple PDF reports: a title, some summary lines and a table. Used for acknowledgement reports and evidence packs.
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdfreport {
    /**
     * Build the PDF.
     *
     * @param string $title
     * @param string[] $lines summary lines under the title
     * @param string[] $head column headings
     * @param array[] $rows table rows (plain text)
     * @param string[] $images optional images (file contents) with captions: [[caption, content], ...]
     * @return string PDF content
     */
    public static function build(string $title, array $lines, array $head, array $rows, array $images = []): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('L', 'mm', 'A4');
        $pdf->SetTitle($title);
        $pdf->SetCreator(get_string('pluginname', 'local_clientportal'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Write(0, $title, '', false, 'L', true);
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', '', 10);
        foreach ($lines as $line) {
            $pdf->Write(0, $line, '', false, 'L', true);
        }
        $pdf->Ln(4);
        if ($head) {
            $html = '<table border="1" cellpadding="4"><thead><tr style="background-color:#eef2f7;font-weight:bold;">';
            foreach ($head as $h) {
                $html .= '<th>' . s($h) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>' . nl2br(s((string)$cell)) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
            $pdf->SetFont('helvetica', '', 9);
            $pdf->writeHTML($html, true, false, true, false, '');
        }
        foreach ($images as [$caption, $content]) {
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Write(0, $caption, '', false, 'L', true);
            $pdf->Ln(2);
            try {
                $pdf->Image('@' . $content, '', '', 0, 150, '', '', '', true, 150, '', false, false, 0, 'CT');
            } catch (\Throwable $e) {
                $pdf->SetFont('helvetica', '', 10);
                $pdf->Write(0, get_string('ev_noimage', 'local_clientportal'), '', false, 'L', true);
            }
        }
        return $pdf->Output('', 'S');
    }

    /**
     * Send a PDF to the browser.
     *
     * @param string $filename
     * @param string $content
     */
    public static function send(string $filename, string $content): void {
        send_file($content, clean_filename($filename), 0, 0, true, true, 'application/pdf');
    }
}
