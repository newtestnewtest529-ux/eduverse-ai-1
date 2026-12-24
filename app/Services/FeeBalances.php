<?php
namespace App\Services;

final class FeeBalances
{
    public function apply(int $tenant, array $rows): array
    {
        if (!$rows) return [];
        $db = db_connect();
        $ids = array_column($rows, 'id');
        $totals = $db->table('fee_invoice_items')->select('invoice_id')->selectSum('amount', 'total')
            ->where('tenant_id', $tenant)->whereIn('invoice_id', $ids)->groupBy('invoice_id')->get()->getResultArray();
        $payments = $db->table('fee_payments p')->select('p.invoice_id')->selectSum('p.amount', 'total')
            ->join('fee_invoices i', 'i.id=p.invoice_id AND i.tenant_id=p.tenant_id AND i.currency=p.currency')
            ->where(['p.tenant_id' => $tenant, 'p.status' => 'paid'])->whereIn('p.invoice_id', $ids)
            ->groupBy('p.invoice_id')->get()->getResultArray();
        $totals = array_column($totals, 'total', 'invoice_id');
        $payments = array_column($payments, 'total', 'invoice_id');
        foreach ($rows as &$row) {
            $total = Money::minor($totals[$row['id']] ?? '0.00') ?? 0;
            $paid = Money::minor($payments[$row['id']] ?? '0.00') ?? 0;
            $row += ['total' => Money::decimal($total), 'paid' => Money::decimal($paid),
                'balance' => Money::decimal($row['status'] === 'void' ? 0 : max(0, $total - $paid))];
        }
        unset($row);
        return $rows;
    }
}
