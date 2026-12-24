<?php
namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options as PdfOptions;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as ExcelOptions;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

final class LibraryReportDocument
{
    public function xlsx(string $kind, iterable $rows): string
    {
        $options = new ExcelOptions();
        $options->DEFAULT_ROW_STYLE->setFontSize(11)->setShouldWrapText();
        $writer = new Writer($options);
        $file = tmpfile();
        if (!$file) throw new RuntimeException('The spreadsheet could not be prepared.');
        try {
            $writer->openToFile(stream_get_meta_data($file)['uri']);
            try {
                $writer->getCurrentSheet()->setName('Library ' . $kind);
                $heading = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('26334D');
                $first = true;
                $money = (new Style())->setFormat('0.00');
                foreach ($rows as $values) {
                    if ($first) $options->setColumnWidth(24, ...range(1, count($values)));
                    $cells = [];
                    foreach ($values as $column => $value) {
                        if (!$first && $kind === 'fines' && in_array($column, [6, 8, 9, 12, 14], true)) $cells[] = Cell::fromValue((float) $value, $money);
                        elseif (!$first && $kind === 'fines' && in_array($column, [11, 13], true)) $cells[] = Cell::fromValue((int) $value);
                        else $cells[] = new StringCell((string) ($value ?? ''), null);
                    }
                    $writer->addRow(new Row($cells, $first ? $heading : null));
                    $first = false;
                }
            } finally { $writer->close(); }
            rewind($file);
            $contents = stream_get_contents($file);
            if (!$contents) throw new RuntimeException('The spreadsheet could not be read.');
            return $contents;
        } finally { fclose($file); }
    }

    public function pdf(string $kind, string $institution, array $columns, iterable $rows): string
    {
        SharedHosting::requireFeature('PDF export');
        $values = iterator_to_array($rows, false);
        array_shift($values);
        $records = array_map(static fn ($row) => array_combine(array_keys($columns), $row), $values);
        $pdf = new Dompdf(new PdfOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false,
            'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('reports/library_report_pdf', ['kind' => $kind, 'institution' => $institution, 'records' => $records]), 'UTF-8');
        $pdf->render();
        $pdf->getCanvas()->page_text(735, 565, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans'), 9);
        return $pdf->output();
    }
}
