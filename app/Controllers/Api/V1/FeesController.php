<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\InAppAlerts;
use App\Services\InstitutionProfile;
use App\Services\Money;
use App\Services\FeeBalances;
use App\Services\FinanceAccess;
use App\Services\PaymentReversals;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use DomainException;
use RuntimeException;

final class FeesController extends ResourceController
{
    protected $format = 'json';
    private const MAX_MINOR = Money::MAX_MINOR;
    private const CURRENCIES = Money::CURRENCIES;

    public function students()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = $this->identity();
        if (!$this->canManage($identity)) return $this->failForbidden();
        $db = db_connect();
        $query = $db->table('student_profiles p')->select('p.id, p.student_number, u.display_name')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where('p.tenant_id', $identity['tenant_id']);
        $search=$this->request->getGet('search');
        if($search!==null){if(!is_string($search)||mb_strlen($search)>100)return $this->failValidationErrors(['search'=>'Use up to 100 characters.']);$query->groupStart()->like('u.display_name',$search)->orLike('p.student_number',$search)->groupEnd()->limit(50);}
        $students=$query->orderBy('u.display_name')->get()->getResultArray();
        $currency = InstitutionProfile::read($db, $identity['tenant_id'])['currency'] ?? '';
        return $this->respond(['data' => $students, 'default_currency' => in_array($currency, self::CURRENCIES, true) ? $currency : 'INR']);
    }

    public function index()
    {
        $identity = $this->identity();
        if (!$this->canRead($identity)) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = $this->invoices($identity);
        $count = $query->countAllResults(false);
        $invoices = $query->orderBy('i.id', 'DESC')->get(25, 25 * ($page - 1))->getResultArray();
        if ($invoices) $invoices = $this->withBalances($identity['tenant_id'], $invoices);
        return $this->respond(['data' => $invoices, 'meta' => ['total' => $count, 'page' => $page, 'per_page' => 25]]);
    }

    public function show($id = null)
    {
        $identity = $this->identity();
        if (!$this->canRead($identity)) return $this->failForbidden();
        $invoice = $this->invoices($identity)->where('i.id', $id)->get()->getRowArray();
        if (!$invoice) return $this->failNotFound('Invoice not found.');
        $db = db_connect();
        $key = ['tenant_id' => $identity['tenant_id'], 'invoice_id' => $id];
        return $this->respond([
            'data' => $this->withBalances($identity['tenant_id'], [$invoice])[0],
            'items' => $db->table('fee_invoice_items')->select('description, amount')->where($key)->orderBy('id')->get()->getResultArray(),
            'payments' => $db->table('fee_payments')->select('id, amount, currency, provider, paid_at')
                ->where($key + ['status' => 'paid', 'currency' => $invoice['currency']])->orderBy('id')->get()->getResultArray(),
            'reversals' => $db->table('fee_payment_reversals r')->select('r.id,r.payment_id,r.reason,r.created_at AS reversed_at,p.amount,p.currency,p.provider,p.paid_at')
                ->join('fee_payments p', 'p.id=r.payment_id AND p.tenant_id=r.tenant_id')
                ->where(['r.tenant_id' => $identity['tenant_id'], 'p.invoice_id' => $id, 'p.currency' => $invoice['currency']])
                ->orderBy('r.id')->get()->getResultArray(),
        ]);
    }

    public function create()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = $this->identity();
        if (!$this->canManage($identity)) return $this->failForbidden();
        if (strlen($this->request->getBody()) > 300000) return $this->fail('Request exceeds 300 KB.', 413);
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'A JSON object is required.']);
        if (!$this->validateData($data, [
            'student_id' => 'required|is_natural_no_zero', 'issued_on' => 'required|valid_date[Y-m-d]',
            'due_on' => 'required|valid_date[Y-m-d]', 'currency' => 'required|in_list[' . implode(',', self::CURRENCIES) . ']',
        ])) return $this->failValidationErrors($this->validator->getErrors());
        if ($data['due_on'] < $data['issued_on']) return $this->failValidationErrors(['due_on' => 'Due date cannot precede the issue date.']);
        $items = $data['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 20) {
            return $this->failValidationErrors(['items' => 'Provide one to twenty invoice items.']);
        }
        $lines = [];
        $total = 0;
        foreach ($items as $index => $item) {
            $label = is_array($item) && is_string($item['description'] ?? null) ? trim($item['description']) : '';
            $amount = is_array($item) ? $this->minor($item['amount'] ?? null) : null;
            if ($label === '' || mb_strlen($label) > 180 || !$amount) {
                return $this->failValidationErrors(['items' => 'Item ' . ($index + 1) . ' requires a description and a positive amount with two decimal places at most.']);
            }
            $lines[] = ['description' => $label, 'amount' => $this->decimal($amount)];
            $total += $amount;
        }
        if ($total > self::MAX_MINOR) return $this->failValidationErrors(['items' => 'Invoice total exceeds the supported limit.']);
        $requestKey = null;
        if (array_key_exists('request_key', $data)) {
            try { $requestKey = \App\Services\LearningDelivery::key($data['request_key']); }
            catch (DomainException $error) { return $this->fail($error->getMessage(), $error->getCode() ?: 400); }
        }
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        if (!$db->table('student_profiles')->where(['tenant_id' => $tenant, 'id' => $data['student_id']])->countAllResults()) {
            return $this->failNotFound('Student not found.');
        }
        return $this->transaction($db, function () use ($db, $identity, $tenant, $data, $lines, $total, $requestKey) {
            $receiptKey = null; $hash = null;
            if ($requestKey !== null) {
                // Serialize keyed financial writes without locking shared tenant/FK rows.
                \App\Services\FeePlans::lock((int) $tenant);
                $receiptKey = ['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'request_key' => $requestKey];
                $hash = hash('sha256', json_encode([(int) $data['student_id'], $data['issued_on'], $data['due_on'], $data['currency'], $lines, $data['custom_forms'] ?? []], JSON_THROW_ON_ERROR));
                $receipt = $db->query('SELECT * FROM invoice_creation_receipts WHERE tenant_id=? AND actor_user_id=? AND request_key=? FOR UPDATE', array_values($receiptKey))->getRowArray();
                if ($receipt) {
                    if (!hash_equals($receipt['request_hash'], $hash)) throw new DomainException('This request key belongs to different invoice details.', 409);
                    if (!$receipt['invoice_id']) throw new DomainException('This invoice was removed. Its creation cannot be replayed.', 410);
                    return ['id' => (int) $receipt['invoice_id'], 'invoice_number' => $receipt['invoice_number'], 'total' => $receipt['total']];
                }
            }
            $number = 'INV-' . strtoupper(bin2hex(random_bytes(8)));
            $id = $this->insert($db, 'fee_invoices', [
                'tenant_id' => $tenant, 'student_id' => $data['student_id'], 'invoice_number' => $number,
                'issued_on' => $data['issued_on'], 'due_on' => $data['due_on'], 'currency' => $data['currency'],
                'status' => 'open', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            foreach ($lines as $line) $this->insert($db, 'fee_invoice_items', ['tenant_id' => $tenant, 'invoice_id' => $id] + $line);
            $this->audit($db, $identity, $id, 'fee.invoice_created');
            \App\Services\DynamicForms::capture($identity,'invoice',(int)$id,$data['custom_forms']??[]);
            InAppAlerts::student($db, $tenant, $data['student_id'], 'New fee invoice', 'Open Finance to review the invoice.');
            if ($receiptKey !== null) $this->insert($db, 'invoice_creation_receipts', $receiptKey + ['request_hash' => $hash, 'invoice_id' => $id, 'invoice_number' => $number, 'total' => $this->decimal($total)]);
            return ['id' => $id, 'invoice_number' => $number, 'total' => $this->decimal($total)];
        }, 201);
    }

    public function recordPayment($invoiceId)
    {
        $identity = $this->identity();
        if (!$this->canManage($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, [
            'reference' => 'required|max_length[120]', 'paid_on' => 'required|valid_date[Y-m-d]',
        ])) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        $reference = trim($data['reference']);
        $amount = $this->minor($data['amount'] ?? null);
        if (!$amount) return $this->failValidationErrors(['amount' => 'Enter a positive payment amount with at most two decimal places.']);
        if ($reference === '') return $this->failValidationErrors(['reference' => 'Enter a payment reference.']);
        if ($data['paid_on'] > gmdate('Y-m-d')) return $this->failValidationErrors(['paid_on' => 'Payment date cannot be in the future.']);
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        return $this->transaction($db, function () use ($db, $identity, $tenant, $invoiceId, $amount, $reference, $data) {
            $invoice = $db->query('SELECT * FROM fee_invoices WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $invoiceId])->getRowArray();
            if (!$invoice) throw new DomainException('Invoice not found.', 404);
            $existing = $db->table('fee_payments')->where([
                'tenant_id' => $tenant, 'provider' => 'manual', 'provider_reference' => $reference,
            ])->get()->getRowArray();
            if ($existing) {
                if ($existing['status'] !== 'paid') throw new DomainException('This reference belongs to a reversed or inactive payment. Use a new reference.', 409);
                if ((int) $existing['invoice_id'] === (int) $invoiceId && $this->minor($existing['amount']) === $amount
                    && substr($existing['paid_at'] ?? '', 0, 10) === $data['paid_on']) {
                    return ['id' => (int) $existing['id'], 'recorded' => true, 'replayed' => true];
                }
                throw new DomainException('This payment reference is already in use.', 409);
            }
            if (!in_array($invoice['status'], ['open', 'partial', 'paid'], true)) throw new DomainException('This invoice cannot receive payments.', 409);
            $balance = $this->withBalances($tenant, [$invoice])[0];
            $remaining = $this->minor($balance['balance']);
            if ($amount > $remaining) throw new DomainException('Payment exceeds the outstanding balance.', 409);
            $id = $this->insert($db, 'fee_payments', [
                'tenant_id' => $tenant, 'invoice_id' => $invoiceId, 'amount' => $this->decimal($amount),
                'currency' => $invoice['currency'], 'provider' => 'manual', 'provider_reference' => $reference,
                'status' => 'paid', 'paid_at' => $data['paid_on'] . ' 00:00:00', 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            if (!$db->table('fee_invoices')->where(['tenant_id' => $tenant, 'id' => $invoiceId])->update([
                'status' => $amount === $remaining ? 'paid' : 'partial',
            ])) throw new RuntimeException('Invoice status could not be updated.');
            $this->audit($db, $identity, (int) $invoiceId, 'fee.payment_recorded');
            return ['id' => $id, 'recorded' => true, 'replayed' => false];
        });
    }

    private function invoices(array $identity): \CodeIgniter\Database\BaseBuilder
    {
        return (new \App\Services\FeeInvoices())->query($identity, $this->request->getGet('student_id'));
    }

    public function reversePayment($id)
    {
        $identity = $this->identity();
        if (!$this->canManage($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $reason = is_array($data) && is_string($data['reason'] ?? null) ? trim($data['reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 1000) return $this->failValidationErrors(['reason' => 'Enter a reversal reason of up to 1000 characters.']);
        try {
            return $this->respond((new PaymentReversals())->reverse($identity, (int) $id, $reason));
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }

    private function withBalances(int $tenant, array $rows): array
    {
        return (new FeeBalances())->apply($tenant, $rows);
    }

    private function minor(mixed $amount): ?int
    {
        return Money::minor($amount);
    }

    private function decimal(int $minor): string
    {
        return Money::decimal($minor);
    }

    private function identity(): array
    {
        return (new AuthService())->authenticate($this->request);
    }

    private function canRead(array $identity): bool
    {
        return FinanceAccess::read($identity);
    }

    private function canManage(array $identity): bool
    {
        return FinanceAccess::manage($identity);
    }

    private function audit(BaseConnection $db, array $identity, int $id, string $action): void
    {
        $this->insert($db, 'audit_logs', [
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'action' => $action, 'entity_type' => 'fee_invoice', 'entity_id' => $id, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function insert(BaseConnection $db, string $table, array $row): int
    {
        if (!$db->table($table)->insert($row)) throw new RuntimeException('Fee record could not be saved.', (int) $db->error()['code']);
        return (int) $db->insertID();
    }

    private function transaction(BaseConnection $db, callable $operation, int $status = 200)
    {
        if (!$db->transBegin()) return $this->failServerError('The change could not be saved.');
        $committed = false;
        try {
            $result = $operation();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond($result, $status) : $this->failServerError('The change could not be saved.');
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        } catch (RuntimeException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('This payment reference is already in use.', 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
