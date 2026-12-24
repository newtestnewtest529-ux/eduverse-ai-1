<?php
namespace App\Services;

use DomainException;
use RuntimeException;

final class PaymentReversals
{
    public function reverse(array $identity, int $id, string $reason): array
    {
        if (!FinanceAccess::manage($identity)) throw new DomainException('Finance manager required.', 403);
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $candidate = $db->table('fee_payments')->select('invoice_id')->where(['tenant_id' => $tenant, 'id' => $id])->get()->getRowArray();
        if (!$candidate) throw new DomainException('Payment not found.', 404);
        if (!$db->transBegin()) throw new RuntimeException('Payment could not be reversed.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$tenant])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            $invoice = $db->query('SELECT * FROM fee_invoices WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $candidate['invoice_id']])->getRowArray();
            $payment = $db->query('SELECT * FROM fee_payments WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $id])->getRowArray();
            if (!$invoice || !$payment) throw new DomainException('Payment not found.', 404);
            if ($payment['provider'] !== 'manual') throw new DomainException('This payment requires its provider refund workflow.', 409);
            $existing = $db->table('fee_payment_reversals')->where(['tenant_id' => $tenant, 'payment_id' => $id])->get()->getRowArray();
            $replayed = $payment['status'] === 'reversed' && $existing !== null;
            if (!$replayed) {
                if ($payment['status'] !== 'paid' || $invoice['status'] === 'void' || $payment['currency'] !== $invoice['currency']) throw new DomainException('This payment entry cannot be reversed.', 409);
                $now = gmdate('Y-m-d H:i:s');
                if (!$db->table('fee_payment_reversals')->insert(['tenant_id' => $tenant, 'payment_id' => $id,
                    'actor_user_id' => $identity['user_id'], 'reason' => $reason, 'created_at' => $now])) throw new RuntimeException('Payment could not be reversed.');
                $reversalId = (int) $db->insertID();
                if (!$db->table('fee_payments')->where(['tenant_id' => $tenant, 'id' => $id])->update(['status' => 'reversed'])) throw new RuntimeException('Payment could not be reversed.');
                $balance = (new FeeBalances())->apply($tenant, [$invoice])[0];
                $status = Money::minor($balance['balance']) === 0 ? 'paid' : (Money::minor($balance['paid']) > 0 ? 'partial' : 'open');
                if (!$db->table('fee_invoices')->where(['tenant_id' => $tenant, 'id' => $invoice['id']])->update(['status' => $status])
                    || !$db->table('audit_logs')->insert(['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'],
                        'entity_type' => 'fee_payment', 'entity_id' => $id, 'action' => 'fee.payment_reversed',
                        'metadata' => json_encode(['invoice_id' => (int) $invoice['id'], 'reversal_id' => $reversalId], JSON_THROW_ON_ERROR), 'created_at' => $now])) throw new RuntimeException('Payment could not be reversed.');
            } else $reversalId = (int) $existing['id'];
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('Payment could not be reversed.');
            return ['id' => $id, 'invoice_id' => (int) $invoice['id'], 'reversal_id' => $reversalId, 'reversed' => true, 'replayed' => $replayed];
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
