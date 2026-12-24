<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\CsvReport;
use App\Services\LibraryFines;
use App\Services\LibraryLoans;
use App\Services\LibraryReportDocument;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class LibraryReportsController extends ResourceController
{
    protected $format = 'json';
    private const LIMIT = 10000;
    private const BATCH = 250;
    private const PDF_LIMIT = 500;

    public function export($kind)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        $format = $this->request->getGet('format') ?? 'csv';
        if (!in_array($format, ['csv', 'pdf', 'xlsx'], true)) return $this->failValidationErrors(['format' => 'Choose CSV, PDF, or Excel.']);
        $service = $kind === 'loans' ? new LibraryLoans() : new LibraryFines();
        $columns = $kind === 'loans' ? [
            'id' => 'Loan ID', 'title' => 'Book', 'barcode' => 'Barcode', 'display_name' => 'Borrower',
            'issued_at' => 'Issued at (UTC)', 'due_at' => 'Due at (UTC)', 'returned_at' => 'Returned at (UTC)',
        ] : [
            'id' => 'Fine ID', 'loan_id' => 'Loan ID', 'invoice_id' => 'Invoice ID', 'title' => 'Book', 'barcode' => 'Barcode',
            'display_name' => 'Borrower', 'amount' => 'Amount', 'currency' => 'Currency', 'paid' => 'Paid', 'balance' => 'Outstanding',
            'invoice_status' => 'Invoice status', 'overdue_days' => 'Chargeable days', 'daily_rate' => 'Daily rate',
            'grace_days' => 'Grace days', 'cap_amount' => 'Cap', 'created_at' => 'Assessed at (UTC)',
            'waived_at' => 'Waived at (UTC)', 'waiver_reason' => 'Waiver reason',
        ];
        $db = db_connect();
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if (!$db->transBegin()) return $this->failServerError('The report could not be prepared.');
        $committed = false;
        try {
            $first = $service->listing($identity, 1, self::BATCH);
            $limit = $format === 'pdf' ? self::PDF_LIMIT : self::LIMIT;
            if ($first['meta']['total'] > $limit) throw new DomainException('This report exceeds the ' . number_format($limit) . '-row limit for ' . strtoupper($format) . '.', 409);
            $rows = function () use ($service, $identity, $first, $columns) {
                yield array_values($columns);
                $batch = $first;
                for ($page = 1; ; $page++) {
                    foreach ($batch['data'] as $record) {
                        yield array_map(static fn ($key) => $record[$key] ?? '', array_keys($columns));
                    }
                    if ($page * self::BATCH >= $first['meta']['total']) break;
                    $batch = $service->listing($identity, $page + 1, self::BATCH);
                }
            };
            if ($format === 'csv') $response = CsvReport::attachment($this->response, 'library-' . $kind . '.csv', $rows());
            else {
                $document = new LibraryReportDocument();
                $body = $format === 'pdf' ? $document->pdf($kind, $identity['tenant_name'], $columns, $rows()) : $document->xlsx($kind, $rows());
                $response = $this->response->setContentType($format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                    ->setHeader('Content-Disposition', 'attachment; filename="library-' . $kind . '.' . $format . '"')
                    ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($body);
            }
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The report could not be prepared.');
            return $response;
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
