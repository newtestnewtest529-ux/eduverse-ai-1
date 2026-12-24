<?php
namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use DomainException;
use RuntimeException;

final class LibraryReservations
{
    public static function manager(array $identity): bool
    {
        return LibraryAccess::manage($identity);
    }

    public function listing(array $identity, int $page): array
    {
        $this->authorize($identity);
        $db = db_connect();
        $query = $db->table('library_reservations r')->where(['r.tenant_id' => $identity['tenant_id'], 'r.status' => 'active']);
        if (!self::manager($identity)) $query->where('r.borrower_user_id', $identity['user_id']);
        $total = $query->countAllResults(false);
        $rows = $query->select('r.id,r.book_id,r.created_at,b.title,u.display_name,p.student_number')
            ->select('(SELECT COUNT(*) FROM library_reservations q WHERE q.tenant_id=r.tenant_id AND q.book_id=r.book_id AND q.status=\'active\' AND q.id<=r.id) AS position', false)
            ->join('library_books b', 'b.id=r.book_id AND b.tenant_id=r.tenant_id')
            ->join('users u', 'u.id=r.borrower_user_id AND u.tenant_id=r.tenant_id')
            ->join('student_profiles p', 'p.user_id=u.id AND p.tenant_id=r.tenant_id')
            ->orderBy('r.id')->get(25, ($page - 1) * 25)->getResultArray();
        return ['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total]];
    }

    public function place(array $identity, int $book, ?string $number): array
    {
        return $this->change($identity, $book, function (BaseConnection $db) use ($identity, $book, $number): array {
            $student = $db->table('student_profiles p')->select('p.user_id')
                ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
                ->where(['p.tenant_id' => $identity['tenant_id'], 'u.status' => 'active']);
            if (self::manager($identity)) $student->where('p.student_number', $number ?? '');
            else $student->where('p.user_id', $identity['user_id']);
            $borrower = $student->get()->getRowArray();
            if (!$borrower) throw new DomainException('Learner not found.', 404);
            $borrowerId = (int) $borrower['user_id'];
            if ($db->table('library_loans l')->join('library_copies c', 'c.id=l.copy_id AND c.tenant_id=l.tenant_id')
                ->where(['l.tenant_id' => $identity['tenant_id'], 'l.borrower_user_id' => $borrowerId, 'l.returned_at' => null, 'c.book_id' => $book])->countAllResults()) throw new DomainException('Return your existing loan of this book before reserving it.', 409);
            $key = ['tenant_id' => $identity['tenant_id'], 'book_id' => $book, 'borrower_user_id' => $borrowerId, 'status' => 'active'];
            $existing = $db->table('library_reservations')->where($key)->get()->getRowArray();
            if ($existing) return ['id' => (int) $existing['id'], 'reserved' => true, 'replayed' => true];
            if (!$db->table('library_reservations')->insert($key + ['active_slot' => 1, 'created_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('Reservation could not be saved.');
            $id = (int) $db->insertID();
            self::audit($db, $identity, $id, 'library.reservation_created');
            return ['id' => $id, 'reserved' => true, 'replayed' => false];
        });
    }

    public function cancel(array $identity, int $id): array
    {
        $this->authorize($identity);
        $query = db_connect()->table('library_reservations')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id]);
        if (!self::manager($identity)) $query->where('borrower_user_id', $identity['user_id']);
        $candidate = $query->get()->getRowArray();
        if (!$candidate) throw new DomainException('Reservation not found.', 404);
        return $this->change($identity, (int) $candidate['book_id'], function (BaseConnection $db) use ($identity, $id): array {
            $row = $db->table('library_reservations')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->get()->getRowArray();
            if (!$row) throw new DomainException('Reservation not found.', 404);
            if ($row['status'] === 'fulfilled') throw new DomainException('This reservation has already been fulfilled.', 409);
            if ($row['status'] === 'active') self::finish($db, $identity, $id, 'cancelled');
            return ['cancelled' => true];
        });
    }

    public static function first(BaseConnection $db, int $tenant, int $book): ?array
    {
        return $db->table('library_reservations')->select('id,borrower_user_id')
            ->where(['tenant_id' => $tenant, 'book_id' => $book, 'status' => 'active'])->orderBy('id')->get(1)->getRowArray();
    }

    public static function finish(BaseConnection $db, array $identity, int $id, string $status): void
    {
        if (!$db->table('library_reservations')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])
            ->update(['status' => $status, 'active_slot' => null, 'finished_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('Reservation could not be saved.');
        self::audit($db, $identity, $id, 'library.reservation_' . $status);
    }

    private function change(array $identity, int $book, callable $operation): array
    {
        $this->authorize($identity);
        $db = db_connect();
        if (!$db->transBegin()) throw new RuntimeException('Reservation could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            if (!$db->query('SELECT id FROM library_books WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $book])->getRowArray()) throw new DomainException('Book not found.', 404);
            $result = $operation($db);
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('Reservation could not be saved.');
            return $result;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function authorize(array $identity): void
    {
        if (!self::manager($identity) && $identity['role'] !== 'student') throw new DomainException('Learner or library staff required.', 403);
    }

    private static function audit(BaseConnection $db, array $identity, int $id, string $action): void
    {
        if (!$db->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'entity_type' => 'library_reservation', 'entity_id' => $id, 'action' => $action, 'created_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('Reservation could not be saved.');
    }
}
