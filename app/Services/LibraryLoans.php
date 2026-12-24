<?php
namespace App\Services;

use DomainException;

final class LibraryLoans
{
    public function listing(array $identity, int $page, int $perPage = 25, string $status = 'all', string $search = ''): array
    {
        $manager = LibraryReservations::manager($identity);
        if (!$manager && !in_array($identity['role'], ['student', 'teacher'], true)) throw new DomainException('Staff or learner account required.', 403);
        $query = db_connect()->table('library_loans l')->select('l.id,l.issued_at,l.due_at,l.returned_at,c.barcode,b.title,u.display_name')
            ->join('library_copies c', 'c.id=l.copy_id AND c.tenant_id=l.tenant_id')
            ->join('library_books b', 'b.id=c.book_id AND b.tenant_id=c.tenant_id')
            ->join('users u', 'u.id=l.borrower_user_id AND u.tenant_id=l.tenant_id')->where('l.tenant_id', $identity['tenant_id']);
        if (!$manager) $query->where('l.borrower_user_id', $identity['user_id']);
        if($status==='active')$query->where('l.returned_at',null);
        elseif($status==='returned')$query->where('l.returned_at IS NOT NULL');
        if($search!=='')$query->groupStart()->like('b.title',$search)->orLike('c.barcode',$search)->orLike('u.display_name',$search)->groupEnd();
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('l.returned_at IS NOT NULL', 'ASC', false)->orderBy('l.issued_at', 'DESC')->orderBy('l.id')
            ->get($perPage, ($page - 1) * $perPage)->getResultArray();
        return ['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total]];
    }
}
