<?php
namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use DomainException;

final class FeeInvoices
{
    public function query(array $identity, mixed $studentFilter = null, bool $idsOnly = false): BaseBuilder
    {
        if (!FinanceAccess::read($identity)) throw new DomainException('Fee access required.', 403);
        $query = db_connect()->table('fee_invoices i')
            ->select($idsOnly ? 'i.id' : 'i.id, i.invoice_number, i.issued_on, i.due_on, i.status, i.currency, p.student_number, u.display_name')
            ->join('student_profiles p', 'p.id=i.student_id AND p.tenant_id=i.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where('i.tenant_id', $identity['tenant_id']);
        if ($identity['role'] === 'student') $query->where('p.user_id', $identity['user_id']);
        if ($identity['role'] === 'librarian') $query->whereIn('i.id', db_connect()->table('library_fines')->select('invoice_id')->where('tenant_id', $identity['tenant_id']));
        $access = new GuardianAccess();
        if ($access->guardianRole($identity)) {
            $query->join('student_guardians g', 'g.student_id=i.student_id AND g.tenant_id=i.tenant_id')
                ->join('guardian_profiles gp', 'gp.id=g.guardian_id AND gp.tenant_id=g.tenant_id')
                ->where(['gp.user_id' => $identity['user_id'], 'g.can_view_fees' => 1]);
            $student = $studentFilter;
            if (is_string($student) && ctype_digit($student)) $query->where('i.student_id', $student);
        }
        return $query;
    }
}
