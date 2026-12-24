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

final class InvoiceReportDocument
{
    public function xlsx(iterable $rows): string
    {
        $options = new ExcelOptions();
        $options->DEFAULT_ROW_STYLE->setFontSize(11)->setShouldWrapText();
        $options->setColumnWidth(24, ...range(1, 11));
        $writer = new Writer($options);
        $file = tmpfile();
        if (!$file) throw new RuntimeException('The invoice report could not be prepared.');
        try {
            $writer->openToFile(stream_get_meta_data($file)['uri']);
            try {
                $writer->getCurrentSheet()->setName('Fee invoices');
                $heading = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('26334D');
                $money = (new Style())->setFormat('0.00');
                $first = true;
                foreach ($rows as $values) {
                    $cells = [];
                    foreach ($values as $index => $value) {
                        $cells[] = !$first && in_array($index, [8, 9, 10], true)
                            ? Cell::fromValue((float) $value, $money) : new StringCell((string) ($value ?? ''), null);
                    }
                    $writer->addRow(new Row($cells, $first ? $heading : null));
                    $first = false;
                }
            } finally { $writer->close(); }
            rewind($file);
            $contents = stream_get_contents($file);
            if (!$contents) throw new RuntimeException('The invoice report could not be read.');
            return $contents;
        } finally { fclose($file); }
    }

    public function pdf(string $institution, array $columns, iterable $rows): string
    {
        SharedHosting::requireFeature('PDF export');
        $values = iterator_to_array($rows, false);
        array_shift($values);
        $records = array_map(static fn ($row) => array_combine(array_keys($columns), $row), $values);
        $pdf = new Dompdf(new PdfOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false,
            'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('reports/invoice_report_pdf', ['institution' => $institution, 'records' => $records]), 'UTF-8');
        $pdf->render();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
        $pdf->getCanvas()->page_text(24, 565, 'Invoice balance report', $font, 9);
        $pdf->getCanvas()->page_text(735, 565, '{PAGE_NUM} / {PAGE_COUNT}', $font, 9);
        return $pdf->output();
    }
}
