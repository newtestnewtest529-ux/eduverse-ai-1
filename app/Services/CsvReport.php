<?php

namespace App\Services;

use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

final class CsvReport
{
    public static function attachment(ResponseInterface $response, string $filename, iterable $rows): ResponseInterface
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) throw new RuntimeException('The report could not be prepared.');
        try {
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                $cells = array_map(static function ($value): string {
                    $text = (string) ($value ?? '');
                    return preg_match('/^[\s\x{FEFF}]*[=+\-@]|^[\t\r\n]/u', $text) ? "'" . $text : $text;
                }, $row);
                if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) throw new RuntimeException('The report could not be written.');
            }
            rewind($stream);
            $contents = stream_get_contents($stream);
            if ($contents === false) throw new RuntimeException('The report could not be read.');
            return $response->setContentType('text/csv', 'UTF-8')
                ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
                ->setHeader('Cache-Control', 'no-store')
                ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($contents);
        } finally {
            fclose($stream);
        }
    }
}
