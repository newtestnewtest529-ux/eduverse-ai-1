<?php

namespace App\Services;

use DomainException;
use RuntimeException;

final class LibraryRenewal
{
    public function renew(array $identity, int $id, string $date, string $expected): array
    {
        if (!LibraryAccess::manage($identity)) throw new DomainException('Library staff required.', 403);
        $db = db_connect();
        $key = ['tenant_id' => $identity['tenant_id'], 'id' => $id];
        $candidate = $db->table('library_loans l')->select('l.copy_id,c.book_id')->join('library_copies c', 'c.id=l.copy_id AND c.tenant_id=l.tenant_id')
            ->where(['l.tenant_id' => $identity['tenant_id'], 'l.id' => $id])->get()->getRowArray();
        if (!$candidate) throw new DomainException('Loan not found.', 404);
        if (!$db->transBegin()) throw new RuntimeException('The loan could not be renewed.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            if (!$db->query('SELECT id FROM library_books WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $candidate['book_id']])->getRowArray()) throw new DomainException('Book not found.', 404);
            $copy = $db->query('SELECT status FROM library_copies WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $candidate['copy_id']])->getRowArray();
            $loan = $db->query('SELECT due_at,returned_at,borrower_user_id FROM library_loans WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $id])->getRowArray();
            if (!$copy || !$loan) throw new DomainException('Loan not found.', 404);
            if ($loan['returned_at'] !== null || $copy['status'] !== 'loaned') throw new DomainException('Only an active loan can be renewed.', 409);
            $due = $date . ' 23:59:59';
            $replayed = $expected !== $loan['due_at'] && $due === $loan['due_at'];
            if (!$replayed) {
                if ($db->table('library_reservations')->where(['tenant_id' => $identity['tenant_id'], 'book_id' => $candidate['book_id'], 'status' => 'active'])
                    ->where('borrower_user_id !=', $loan['borrower_user_id'])->countAllResults()) throw new DomainException('Another learner is waiting for this book. Return it instead of renewing.', 409);
                if ($expected !== $loan['due_at']) throw new DomainException('The due date changed. Reload the loan and try again.', 409);
                if ($date < gmdate('Y-m-d') || $due <= $loan['due_at']) throw new DomainException('Choose a due date after the current due date and on or after today.', 400);
                if (!$db->table('library_loans')->where($key)->update(['due_at' => $due])
                    || !$db->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
                        'entity_type' => 'library_loan', 'entity_id' => $id, 'action' => 'library.loan_renewed',
                        'metadata' => json_encode(['previous_due_at' => $loan['due_at'], 'due_at' => $due], JSON_THROW_ON_ERROR),
                        'created_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('The loan could not be renewed.');
            }
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The loan could not be renewed.');
            return ['id' => $id, 'due_at' => $due, 'renewed' => true, 'replayed' => $replayed];
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
