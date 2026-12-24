<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\LibraryRenewal;
use App\Services\LibraryCatalog;
use App\Services\LibraryInventory;
use App\Services\LibraryReservations;
use App\Services\LibraryLoans;
use App\Services\LibraryAccess;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\RESTful\ResourceController;

final class LibraryController extends ResourceController
{
    protected $format = 'json';

    public function listRecords($resource)
    {
        $identity = $this->identity();
        $manager = $this->manager($identity);
        if (!$manager && !in_array($identity['role'], ['student', 'teacher'], true)) return $this->failForbidden();
        if ($resource === 'loans') {
            $page = max(1, min(100000, (int) $this->request->getGet('page')));
            $status=$this->request->getGet('status')??'all';$search=$this->request->getGet('search')??'';
            if(!in_array($status,['all','active','returned'],true)||!is_string($search)||mb_strlen($search)>120)return $this->failValidationErrors(['search'=>'Choose a loan status and search up to 120 characters.']);
            return $this->respond((new LibraryLoans())->listing($identity, $page,25,$status,trim($search)));
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if ($resource === 'books') {
            $query = $db->table('library_books b')->select('b.id,b.title,b.author,b.isbn,b.category,b.revision')->where('b.tenant_id', $tenant);
            $search = $this->request->getGet('search');
            if (is_string($search) && trim($search) !== '') $query->like('b.title', mb_substr(trim($search), 0, 120));
            $query->orderBy('b.title');
        } elseif ($resource === 'copies') {
            if (!$manager) return $this->failForbidden();
            $query = $db->table('library_copies c')->select('c.id,c.book_id,c.barcode,c.status,c.revision,b.title')
                ->join('library_books b', 'b.id=c.book_id AND b.tenant_id=c.tenant_id')->where('c.tenant_id', $tenant);
            $book=$this->request->getGet('book_id');$status=$this->request->getGet('status')??'all';$search=$this->request->getGet('search')??'';
            if(($book!==null&&filter_var($book,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)||!in_array($status,['all','available','loaned','lost','withdrawn'],true)||!is_string($search)||mb_strlen($search)>120)return $this->failValidationErrors(['search'=>'Choose a valid book/status and search up to 120 characters.']);
            if($book!==null)$query->where('c.book_id',(int)$book);
            if($status!=='all')$query->where('c.status',$status);
            if(trim($search)!=='')$query->groupStart()->like('c.barcode',trim($search))->orLike('b.title',trim($search))->groupEnd();
        }
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $total = $query->countAllResults(false);
        $column = $resource === 'books' ? 'b.id' : 'c.id';
        $rows = $query->orderBy($column)->get(25, ($page - 1) * 25)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total]]);
    }

    public function createRecord($resource)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $rules = match ($resource) {
            'books' => ['title' => 'required|max_length[220]', 'author' => 'permit_empty|max_length[180]', 'isbn' => 'permit_empty|max_length[20]', 'category' => 'permit_empty|max_length[100]'],
            'copies' => ['book_id' => 'required|is_natural_no_zero', 'barcode' => 'required|max_length[80]'],
            'loans' => ['barcode' => 'required|max_length[80]', 'student_number' => 'required|max_length[60]', 'due_on' => 'required|valid_date[Y-m-d]'],
        };
        if (is_array($data)) $data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $data);
        if (!is_array($data) || !$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        if ($resource === 'loans') return $this->issue($identity, $data);
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if ($resource === 'copies' && !$db->table('library_books')->where(['tenant_id' => $tenant, 'id' => $data['book_id']])->countAllResults()) {
            return $this->failNotFound('Book not found.');
        }
        $values = ['tenant_id' => $tenant] + array_intersect_key($data, $rules);
        if ($resource === 'books') $values['created_at'] = gmdate('Y-m-d H:i:s');
        try {
            if ($db->table('library_' . $resource)->insert($values)) return $this->respondCreated(['id' => (int) $db->insertID()]);
            if ((int) $db->error()['code'] === 1062) return $this->fail(['barcode' => 'That barcode already exists.'], 409);
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail(['barcode' => 'That barcode already exists.'], 409);
            throw $error;
        }
        return $this->failServerError('The library record could not be saved.');
    }

    private function issue(array $identity, array $data)
    {
        if ($data['due_on'] < gmdate('Y-m-d')) return $this->failValidationErrors(['due_on' => 'The due date cannot be in the past.']);
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        $student = $db->table('student_profiles p')->select('p.user_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')->where([
                'p.tenant_id' => $tenant, 'p.student_number' => $data['student_number'], 'u.status' => 'active',
            ])->get()->getRowArray();
        if (!$student) return $this->failNotFound('Learner not found.');
        $candidate = $db->table('library_copies')->select('book_id')->where(['tenant_id' => $tenant, 'barcode' => $data['barcode']])->get()->getRowArray();
        if (!$candidate) return $this->failNotFound('Copy not found.');
        if (!$db->transBegin()) return $this->failServerError('The loan could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$tenant])->getRowArray()) return $this->failForbidden();
            if (!$db->query('SELECT id FROM library_books WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $candidate['book_id']])->getRowArray()) return $this->failNotFound('Book not found.');
            $copy = $db->query('SELECT id,status FROM library_copies WHERE tenant_id=? AND barcode=? AND book_id=? FOR UPDATE', [$tenant, $data['barcode'], $candidate['book_id']])->getRowArray();
            if (!$copy) return $this->failNotFound('Copy not found.');
            if ($copy['status'] !== 'available') return $this->fail(['barcode' => 'This copy is not available to borrow.'], 409);
            $reservation = LibraryReservations::first($db, $tenant, (int) $candidate['book_id']);
            if ($reservation && (int) $reservation['borrower_user_id'] !== (int) $student['user_id']) return $this->fail('Another learner is first in the reservation queue.', 409);
            if (!$db->table('library_loans')->insert([
                'tenant_id' => $tenant, 'copy_id' => $copy['id'], 'borrower_user_id' => $student['user_id'],
                'issued_by_user_id' => $identity['user_id'], 'issued_at' => gmdate('Y-m-d H:i:s'),
                'due_at' => $data['due_on'] . ' 23:59:59',
            ])) return $this->failServerError('The loan could not be saved.');
            $id = (int) $db->insertID();
            if ($reservation) LibraryReservations::finish($db, $identity, (int) $reservation['id'], 'fulfilled');
            $committed = $db->table('library_copies')->where(['tenant_id' => $tenant, 'id' => $copy['id']])->update(['status' => 'loaned', 'revision' => new RawSql('revision + 1')])
                && $db->table('audit_logs')->insert(['tenant_id'=>$tenant,'actor_user_id'=>$identity['user_id'],'action'=>'library.loan_issued','entity_type'=>'library_loan','entity_id'=>$id,'metadata'=>json_encode(['copy_id'=>$copy['id'],'borrower_user_id'=>$student['user_id'],'due_at'=>$data['due_on'].' 23:59:59'],JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')])
                && $db->transStatus() && $db->transCommit();
            return $committed ? $this->respondCreated(['id' => $id]) : $this->failServerError('The loan could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function returnLoan($id)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $key = ['tenant_id' => $tenant, 'id' => $id];
        $loan = $db->table('library_loans')->where($key)->get()->getRowArray();
        if (!$loan) return $this->failNotFound('Loan not found.');
        if (!$db->transBegin()) return $this->failServerError('The return could not be saved.');
        $committed = false;
        try {
            $copy = $db->query('SELECT id FROM library_copies WHERE tenant_id=? AND id=? FOR UPDATE', [$tenant, $loan['copy_id']])->getRowArray();
            if (!$copy) return $this->failNotFound('Copy not found.');
            if (!$db->table('library_loans')->where($key + ['returned_at' => null])->update(['returned_at' => gmdate('Y-m-d H:i:s')])) {
                return $this->failServerError('The return could not be saved.');
            }
            $changed = $db->affectedRows() > 0;
            if($changed&&!$db->table('audit_logs')->insert(['tenant_id'=>$tenant,'actor_user_id'=>$identity['user_id'],'action'=>'library.loan_returned','entity_type'=>'library_loan','entity_id'=>$id,'metadata'=>json_encode(['copy_id'=>$copy['id']],JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]))return $this->failServerError('The return could not be audited.');
            $committed = (!$changed || $db->table('library_copies')->where(['tenant_id' => $tenant, 'id' => $copy['id']])
                ->update(['status' => 'available', 'revision' => new RawSql('revision + 1')])) && $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['returned' => true]) : $this->failServerError('The return could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function identity(): array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return (new AuthService())->authenticate($this->request);
    }

    public function renewLoan($id)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['due_on' => 'required|valid_date[Y-m-d]',
            'expected_due_at' => 'required|valid_date[Y-m-d H:i:s]'])) return $this->failValidationErrors(['due_on' => 'Choose a valid due date and reload the latest loan details.']);
        try {
            return $this->respond((new LibraryRenewal())->renew($identity, (int) $id, $data['due_on'], $data['expected_due_at']));
        } catch (\DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }

    public function updateBook($id)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data)) return $this->failValidationErrors(['body' => 'Enter book details.']);
        foreach (['title', 'author', 'isbn', 'category'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field])) return $this->failValidationErrors([$field => 'Enter text for this field.']);
            $data[$field] = trim($data[$field]);
        }
        if (!$this->validateData($data, ['title' => 'required|max_length[220]', 'author' => 'permit_empty|max_length[180]',
            'isbn' => 'permit_empty|max_length[20]', 'category' => 'permit_empty|max_length[100]', 'revision' => 'required|is_natural_no_zero'])) {
            return $this->failValidationErrors($this->validator->getErrors());
        }
        try {
            return $this->respond((new LibraryCatalog())->update($identity, (int) $id, $data));
        } catch (\DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }

    private function manager(array $identity): bool
    {
        return LibraryAccess::manage($identity);
    }

    public function updateCopy($id)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !is_string($data['barcode'] ?? null)) return $this->failValidationErrors(['barcode' => 'Enter a copy barcode.']);
        $data['barcode'] = trim($data['barcode']);
        if (!$this->validateData($data, ['barcode' => 'required|max_length[80]', 'status' => 'required|in_list[available,lost,withdrawn]', 'revision' => 'required|is_natural_no_zero'])) return $this->failValidationErrors($this->validator->getErrors());
        try {
            return $this->respond((new LibraryInventory())->update($identity, (int) $id, $data));
        } catch (\DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }
}
