<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\CsvReport;
use App\Services\FinanceAccess;
use App\Services\PaymentLedger;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class PaymentLedgerController extends ResourceController
{
    protected $format = 'json';
    private const BATCH = 250;
    private const LIMIT = 10000;

    public function index()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!FinanceAccess::read($identity)) return $this->failForbidden();
        try {
            $service = new PaymentLedger();
            $filters = $service->filters($this->request->getGet());
            $page = $this->request->getGet('page') ?? '1';
            if (!is_string($page) || !ctype_digit($page) || strlen($page) > 6 || (int) $page < 1 || (int) $page > 100000) throw new DomainException('Enter a page between 1 and 100000.', 400);
            $page = (int) $page;
            $query = $service->query($identity, $filters);
            $total = $query->countAllResults(false);
            $rows = $query->orderBy('pay.id', 'DESC')->get(25, 25 * ($page - 1))->getResultArray();
            return $this->respond(['data' => $rows, 'meta' => ['total' => $total, 'page' => $page, 'per_page' => 25]]);
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }

    public function export()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!FinanceAccess::read($identity)) return $this->failForbidden();
        $db = db_connect();
        $committed = false;
        $started = false;
        try {
            $service = new PaymentLedger();
            $filters = $service->filters($this->request->getGet());
            $db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $started = $db->transBegin();
            if (!$started) throw new RuntimeException('The payment ledger could not be prepared.');
            $total = $service->query($identity, $filters)->countAllResults();
            if ($total > self::LIMIT) throw new DomainException('This report exceeds the 10,000-payment limit. Narrow the payment dates or status.', 409);
            $columns = ['id' => 'Payment ID', 'invoice_number' => 'Invoice number', 'student_number' => 'Learner number',
                'display_name' => 'Learner', 'amount' => 'Original amount', 'currency' => 'Currency', 'status' => 'Entry status',
                'provider' => 'Provider', 'provider_reference' => 'Payment reference', 'paid_at' => 'Payment date (UTC)',
                'created_at' => 'Recorded at (UTC)', 'reversed_at' => 'Reversed at (UTC)', 'reversal_reason' => 'Reversal reason'];
            $rows = function () use ($service, $identity, $filters, $total, $columns) {
                yield array_values($columns);
                for ($offset = 0; $offset < $total; $offset += self::BATCH) {
                    foreach ($service->query($identity, $filters)->orderBy('pay.id', 'DESC')->get(self::BATCH, $offset)->getResultArray() as $record) {
                        yield array_map(static fn ($key) => $record[$key], array_keys($columns));
                    }
                }
            };
            $response = CsvReport::attachment($this->response, 'fee-payments.csv', $rows());
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The payment ledger could not be prepared.');
            return $response;
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } finally {
            if ($started && !$committed) $db->transRollback();
        }
    }
}
