<?php
namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use DomainException;

final class PaymentLedger
{
    public function filters(array $input): array
    {
        $filters = [];
        foreach (['status', 'from', 'to', 'student_id'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value)) throw new DomainException('Invalid payment ledger filter.', 400);
            if ($value !== '') $filters[$key] = $value;
        }
        if (isset($filters['status']) && !in_array($filters['status'], ['all', 'paid', 'reversed'], true)) throw new DomainException('Choose all, paid, or reversed payments.', 400);
        foreach (['from', 'to'] as $key) {
            if (!isset($filters[$key])) continue;
            if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $filters[$key])) throw new DomainException('Enter valid payment dates in YYYY-MM-DD format.', 400);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$key]);
            if (!$date || $date->format('Y-m-d') !== $filters[$key] || $filters[$key] < '1000-01-01') throw new DomainException('Enter valid payment dates in YYYY-MM-DD format.', 400);
        }
        if (isset($filters['from'], $filters['to']) && $filters['from'] > $filters['to']) throw new DomainException('The end date cannot precede the start date.', 400);
        if (isset($filters['student_id']) && (!ctype_digit($filters['student_id']) || strlen($filters['student_id']) > 18 || (int) $filters['student_id'] < 1)) throw new DomainException('Enter a valid learner ID.', 400);
        return $filters;
    }

    public function query(array $identity, array $filters): BaseBuilder
    {
        $visible = (new FeeInvoices())->query($identity, null, true);
        $query = db_connect()->table('fee_payments pay')
            ->select('pay.id,pay.invoice_id,i.invoice_number,sp.student_number,u.display_name,pay.amount,pay.currency,pay.provider,pay.provider_reference,pay.status,pay.paid_at,pay.created_at,r.created_at AS reversed_at,r.reason AS reversal_reason')
            ->join('fee_invoices i', 'i.id=pay.invoice_id AND i.tenant_id=pay.tenant_id AND i.currency=pay.currency')
            ->join('student_profiles sp', 'sp.id=i.student_id AND sp.tenant_id=i.tenant_id')
            ->join('users u', 'u.id=sp.user_id AND u.tenant_id=sp.tenant_id')
            ->join('fee_payment_reversals r', 'r.payment_id=pay.id AND r.tenant_id=pay.tenant_id', 'left')
            ->where('pay.tenant_id', $identity['tenant_id'])->whereIn('pay.invoice_id', $visible)
            ->whereIn('pay.status', ['paid', 'reversed']);
        if (($filters['status'] ?? 'all') !== 'all') $query->where('pay.status', $filters['status']);
        if (isset($filters['from'])) $query->where('pay.paid_at >=', $filters['from'] . ' 00:00:00');
        if (isset($filters['to'])) $query->where('pay.paid_at <=', $filters['to'] . ' 23:59:59');
        if (isset($filters['student_id'])) $query->where('i.student_id', $filters['student_id']);
        return $query;
    }
}
