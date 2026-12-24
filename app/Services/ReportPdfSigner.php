<?php

namespace App\Services;

use RuntimeException;

final class ReportPdfSigner
{
    private ?string $directory;

    public function __construct(int $tenantId)
    {
        $root = (string) env('EDUVERSE_REPORT_SIGNING_DIR', '/run/eduverse/report-signing');
        $this->directory = $root === '' ? null : rtrim($root, '/') . '/' . $tenantId;
    }

    public function configured(): bool
    {
        return $this->directory !== null && is_dir($this->directory);
    }

    public function sign(string $pdf): string
    {
        // The signer reads an authorized, server-rendered PDF and returns the signed PDF on stdout.
        $process = @proc_open([
            '/opt/eduverse-pdf/bin/python', ROOTPATH . 'scripts/sign-report-pdf.py', $this->directory,
        ], [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('The PDF signer could not start.');
        $written = @fwrite($pipes[0], $pdf);
        fclose($pipes[0]);
        $signed = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        if ($written !== strlen($pdf) || $status !== 0 || $signed === false || !str_starts_with($signed, '%PDF-')) {
            throw new RuntimeException('The published PDF could not be signed.');
        }
        return $signed;
    }
}
