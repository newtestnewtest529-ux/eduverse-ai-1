<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use RuntimeException;

final class LibraryFines
{
    public function listing(array $identity, int $page, int $perPage = 25): array
    {
        if (!LibraryReservations::manager($identity) && $identity['role'] !== 'student') throw new DomainException('Learner or library staff required.', 403);
        $db = db_connect();
        $query = $db->table('library_fines f')->join('library_loans l', 'l.id=f.loan_id AND l.tenant_id=f.tenant_id')->where('f.tenant_id', $identity['tenant_id']);
        if (!LibraryReservations::manager($identity)) $query->where('l.borrower_user_id', $identity['user_id']);
        $total = $query->countAllResults(false);
        $rows = $query->select('f.*,i.status AS invoice_status,b.title,c.barcode,u.display_name')
            ->select('(SELECT COALESCE(SUM(p.amount),0) FROM fee_payments p WHERE p.tenant_id=f.tenant_id AND p.invoice_id=f.invoice_id AND p.currency=f.currency AND p.status=\'paid\') AS paid', false)
            ->join('fee_invoices i', 'i.id=f.invoice_id AND i.tenant_id=f.tenant_id')
            ->join('library_copies c', 'c.id=l.copy_id AND c.tenant_id=l.tenant_id')
            ->join('library_books b', 'b.id=c.book_id AND b.tenant_id=c.tenant_id')
            ->join('users u', 'u.id=l.borrower_user_id AND u.tenant_id=l.tenant_id')
            ->orderBy('f.id', 'DESC')->get($perPage, ($page - 1) * $perPage)->getResultArray();
        foreach ($rows as &$row) {
            $paid = Money::minor($row['paid']) ?? 0;
            $row['paid'] = Money::decimal($paid);
            $row['balance'] = Money::decimal($row['waived_at'] ? 0 : max(0, Money::minor($row['amount']) - $paid));
        }
        unset($row);
        return ['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total]];
    }

    public function assess(array $identity, int $loanId, array $input): array
    {
        return $this->change($identity, function ($db) use ($identity, $loanId, $input): array {
            $loan = $db->query('SELECT * FROM library_loans WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $loanId])->getRowArray();
            if (!$loan) throw new DomainException('Loan not found.', 404);
            if (!$loan['returned_at']) throw new DomainException('Return the loan before assessing its overdue charge.', 409);
            $rate = Money::minor($input['daily_rate']);
            $cap = Money::minor($input['cap_amount']);
            if (!$rate || !$cap || $rate > Money::MAX_MINOR || $cap > Money::MAX_MINOR) throw new DomainException('Enter positive rate and cap amounts with at most two decimal places.', 400);
            $existing = $db->table('library_fines')->where(['tenant_id' => $identity['tenant_id'], 'loan_id' => $loanId])->get()->getRowArray();
            if ($existing) {
                if (Money::minor($existing['daily_rate']) !== $rate || Money::minor($existing['cap_amount']) !== $cap
                    || (int) $existing['grace_days'] !== (int) $input['grace_days'] || $existing['currency'] !== $input['currency']) throw new DomainException('This loan already has a different fine assessment.', 409);
                return ['id' => (int) $existing['id'], 'invoice_id' => (int) $existing['invoice_id'], 'amount' => $existing['amount'], 'replayed' => true];
            }
            $utc = new DateTimeZone('UTC');
            $due = (new DateTimeImmutable($loan['due_at'], $utc))->setTime(0, 0);
            $returned = (new DateTimeImmutable($loan['returned_at'], $utc))->setTime(0, 0);
            $days = max(0, (int) $due->diff($returned)->format('%r%a') - (int) $input['grace_days']);
            if (!$days) throw new DomainException('There are no chargeable overdue days.', 409);
            $amount = Money::decimal(min($cap, $rate * $days));
            $student = $db->table('student_profiles')->select('id')->where(['tenant_id' => $identity['tenant_id'], 'user_id' => $loan['borrower_user_id']])->get()->getRowArray();
            if (!$student) throw new DomainException('Borrower not found.', 404);
            $now = gmdate('Y-m-d H:i:s');
            $invoice = $this->insert('fee_invoices', ['tenant_id' => $identity['tenant_id'], 'student_id' => $student['id'],
                'invoice_number' => 'LIB-' . strtoupper(bin2hex(random_bytes(8))), 'issued_on' => substr($now, 0, 10),
                'due_on' => substr($now, 0, 10), 'currency' => $input['currency'], 'status' => 'open', 'created_at' => $now]);
            $this->insert('fee_invoice_items', ['tenant_id' => $identity['tenant_id'], 'invoice_id' => $invoice,
                'description' => 'Library overdue fine for loan ' . $loanId . ' · ' . $days . ' chargeable days', 'amount' => $amount]);
            $id = $this->insert('library_fines', ['tenant_id' => $identity['tenant_id'], 'loan_id' => $loanId, 'invoice_id' => $invoice,
                'daily_rate' => Money::decimal($rate), 'cap_amount' => Money::decimal($cap), 'amount' => $amount,
                'currency' => $input['currency'], 'grace_days' => (int) $input['grace_days'], 'overdue_days' => $days, 'created_at' => $now]);
            $this->audit($identity, $id, 'library.fine_assessed');
            InAppAlerts::student($db, $identity['tenant_id'], (int) $student['id'], 'Library overdue fine', 'Open Finance to review the library fine invoice.');
            return ['id' => $id, 'invoice_id' => $invoice, 'amount' => $amount, 'replayed' => false];
        });
    }

    public function waive(array $identity, int $id, string $reason): array
    {
        return $this->change($identity, function ($db) use ($identity, $id, $reason): array {
            $fine = $db->table('library_fines')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->get()->getRowArray();
            if (!$fine) throw new DomainException('Fine not found.', 404);
            if (!$db->query('SELECT id FROM fee_invoices WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $fine['invoice_id']])->getRowArray()) throw new DomainException('Invoice not found.', 404);
            $fine = $db->query('SELECT * FROM library_fines WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $id])->getRowArray();
            if ($fine['waived_at']) return ['waived' => true];
            if ($db->query("SELECT id FROM fee_payments WHERE tenant_id=? AND invoice_id=? AND status='paid' LIMIT 1 FOR UPDATE", [$identity['tenant_id'], $fine['invoice_id']])->getRowArray()) throw new DomainException('A payment has been recorded. This fine cannot be waived.', 409);
            if (!$db->table('fee_invoices')->where('id', $fine['invoice_id'])->update(['status' => 'void'])
                || !$db->table('library_fines')->where('id', $id)->update(['waived_at' => gmdate('Y-m-d H:i:s'), 'waiver_reason' => $reason])) throw new RuntimeException('Fine could not be waived.');
            $this->audit($identity, $id, 'library.fine_waived');
            return ['waived' => true];
        });
    }

    private function change(array $identity, callable $operation): array
    {
        if (!LibraryAccess::manageFines($identity)) throw new DomainException('Administrator required.', 403);
        $db = db_connect();
        if (!$db->transBegin()) throw new RuntimeException('Fine could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            $result = $operation($db);
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('Fine could not be saved.');
            return $result;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function insert(string $table, array $row): int
    {
        if (!db_connect()->table($table)->insert($row)) throw new RuntimeException('Fine could not be saved.');
        return (int) db_connect()->insertID();
    }

    private function audit(array $identity, int $id, string $action): void
    {
        $this->insert('audit_logs', ['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'entity_type' => 'library_fine', 'entity_id' => $id, 'action' => $action, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }
}
