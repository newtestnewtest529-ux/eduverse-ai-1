<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options as PdfOptions;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as ExcelOptions;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

final class ReportCardDocument
{
    public function pdf(array $report): string
    {
        SharedHosting::requireFeature('PDF export');
        $options = new PdfOptions([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('reports/report_card_pdf', ['report' => $report]), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(512, 810, '{PAGE_NUM} / {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9, [0.26, 0.34, 0.43]);
        return $pdf->output();
    }

    public function xlsx(array $report): string
    {
        $options = new ExcelOptions();
        $options->DEFAULT_ROW_STYLE->setFontSize(11)->setShouldWrapText();
        $options->setColumnWidth(24, 1, 2);
        $options->setColumnWidth(37, 3);
        $options->setColumnWidth(20, 4, 5, 6);
        if (!empty($report['graded'])) $options->setColumnWidth(23, 7);
        $writer = new Writer($options);
        $file = tmpfile();
        if ($file === false) throw new RuntimeException('The spreadsheet could not be prepared.');
        try {
            $writer->openToFile(stream_get_meta_data($file)['uri']);
            try {
                $writer->getCurrentSheet()->setName('Report card');
                $this->writeReport($writer, $options, $report);
            } finally {
                $writer->close();
            }
            rewind($file);
            $contents = stream_get_contents($file);
            if ($contents === false || $contents === '') throw new RuntimeException('The spreadsheet could not be read.');
            return $contents;
        } finally {
            fclose($file);
        }
    }

    private function writeReport(Writer $writer, ExcelOptions $options, array $report): void
    {
        $graded = !empty($report['graded']);
        $lastColumn = $graded ? 6 : 5;
        $heading = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('183653');
        $score = (new Style())->setFormat('0.00');
        $date = (new Style())->setFormat('yyyy-mm-dd');
        $rows = [
            $this->excelRow(['School report card'], $heading),
            $this->excelRow(['Institution', $report['institution']]),
            $this->excelRow(['Student', $report['student']['display_name'], 'Student number', (string) $report['student']['student_number']]),
            $this->excelRow(['Academic year', $report['year']['name'],
                'Start', new \DateTimeImmutable($report['year']['starts_on'], new \DateTimeZone('UTC')),
                'End', new \DateTimeImmutable($report['year']['ends_on'], new \DateTimeZone('UTC'))], null, [3 => $date, 5 => $date]),
        ];
        if ($report['view'] === 'published') {
            $publication = $report['publication'];
            $rows[] = $this->excelRow(['Published report', $publication['reference'], 'Version', (int) $publication['version_number']]);
            $rows[] = $this->excelRow(['Published (UTC)', new \DateTimeImmutable($publication['published_at'], new \DateTimeZone('UTC'))],
                null, [1 => (new Style())->setFormat('yyyy-mm-dd hh:mm:ss')]);
        } else {
            $rows[] = $this->excelRow(['Live preview']);
        }
        $options->mergeCells(0, 1, $lastColumn, 1);
        $options->mergeCells(1, 2, $lastColumn, 2);
        if (isset($report['attendance'])) {
            $attendance = $report['attendance'];
            $rows[] = $this->excelRow(['Attendance', 'Sessions marked', 'Present', 'Late', 'Absent', 'Excused'], $heading);
            $rows[] = $this->excelRow(['Totals', (int) $attendance['total'], (int) $attendance['present'],
                (int) $attendance['late'], (int) $attendance['absent'], (int) $attendance['excused']]);
        }
        if (isset($report['exams'])) {
            $columns = ['Section', 'Subject', 'Exam', 'Best score', 'Possible points', 'Finalized attempts'];
            $rows[] = $this->excelRow($graded ? [...$columns, 'Grade'] : $columns, $heading);
            foreach ($report['exams'] as $exam) {
                $row = [$exam['class_name'] . ' / ' . $exam['section_name'], $exam['subject'], $exam['title'],
                    (float) $exam['best_score'], (float) $exam['possible_points'], (int) $exam['finalized_attempts']];
                $rows[] = $this->excelRow($graded ? [...$row, $exam['grade'] ?? null] : $row, null, [3 => $score, 4 => $score]);
            }
            if ($report['exams'] === []) {
                $rows[] = $this->excelRow(['No finalized exam results.']);
                $options->mergeCells(0, count($rows), $lastColumn, count($rows));
            }
        }
        if (isset($report['comments']) && $report['comments'] !== '') {
            $rows[] = $this->excelRow(['Academic comments'], $heading);
            $options->mergeCells(0, count($rows), $lastColumn, count($rows));
            // Keep long comments readable within Excel's maximum row height.
            foreach (preg_split('/\R/u', $report['comments']) as $line) {
                foreach (mb_str_split($line, 92) ?: [''] as $part) {
                    $rows[] = $this->excelRow([$part === '' ? ' ' : $part])->setHeight(32);
                    $options->mergeCells(0, count($rows), $lastColumn, count($rows));
                }
            }
        }
        $writer->addRows($rows);
    }

    private function excelRow(array $values, ?Style $style = null, array $columnStyles = []): Row
    {
        $cells = [];
        foreach ($values as $column => $value) {
            $cellStyle = $columnStyles[$column] ?? null;
            // Cell::fromValue interprets strings beginning with "=" as formulas.
            $cells[] = is_string($value) ? new StringCell($value, $cellStyle) : Cell::fromValue($value, $cellStyle);
        }
        return new Row($cells, $style);
    }
}
