<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\CsvReport;
use App\Services\FeeBalances;
use App\Services\FeeInvoices;
use App\Services\FinanceAccess;
use App\Services\InvoiceReportDocument;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class FeeReportsController extends ResourceController
{
    protected $format = 'json';
    private const LIMIT = 10000;
    private const BATCH = 250;

    public function invoices()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!FinanceAccess::read($identity)) return $this->failForbidden();
        $format = $this->request->getGet('format') ?? 'csv';
        if (!in_array($format, ['csv', 'pdf', 'xlsx'], true)) return $this->failValidationErrors(['format' => 'Choose CSV, PDF, or Excel.']);
        $service = new FeeInvoices();
        $filter = $this->request->getGet('student_id');
        $db = db_connect();
        $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        if (!$db->transBegin()) return $this->failServerError('The report could not be prepared.');
        $committed = false;
        try {
            $total = $service->query($identity, $filter)->countAllResults();
            $limit = $format === 'pdf' ? 500 : self::LIMIT;
            if ($total > $limit) throw new DomainException('This report exceeds the ' . number_format($limit) . '-invoice limit for ' . strtoupper($format) . '.', 409);
            $columns = ['id' => 'Invoice ID', 'invoice_number' => 'Invoice number',
                'student_number' => 'Learner number', 'display_name' => 'Learner',
                'issued_on' => 'Issued on', 'due_on' => 'Due on', 'status' => 'Status',
                'currency' => 'Currency', 'total' => 'Total', 'paid' => 'Paid', 'balance' => 'Outstanding'];
            $rows = function () use ($service, $identity, $filter, $total, $columns) {
                yield array_values($columns);
                for ($offset = 0; $offset < $total; $offset += self::BATCH) {
                    $batch = $service->query($identity, $filter)->orderBy('i.id')->get(self::BATCH, $offset)->getResultArray();
                    $batch = (new FeeBalances())->apply($identity['tenant_id'], $batch);
                    foreach ($batch as $record) yield array_map(static fn ($key) => $record[$key], array_keys($columns));
                }
            };
            if ($format === 'csv') $response = CsvReport::attachment($this->response, 'fee-invoices.csv', $rows());
            else {
                $document = new InvoiceReportDocument();
                $body = $format === 'pdf' ? $document->pdf($identity['tenant_name'], $columns, $rows()) : $document->xlsx($rows());
                $response = $this->response->setContentType($format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                    ->setHeader('Content-Disposition', 'attachment; filename="fee-invoices.' . $format . '"')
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
