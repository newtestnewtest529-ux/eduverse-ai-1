<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\RESTful\ResourceController;

final class CoursesController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $search = $this->request->getGet('search');
        if ($search !== null && (!is_string($search) || mb_strlen($search) > 120)) {
            return $this->failValidationErrors(['search' => 'Enter search text of at most 120 characters.']);
        }
        $perPage = min(100, max(1, (int) ($this->request->getGet('per_page') ?? 20)));
        $page = max(1, (int) ($this->request->getGet('page') ?? 1));
        $builder = db_connect()->table('courses')->where('tenant_id', $identity['tenant_id']);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) {
            $builder->groupStart()->where('status', 'published');
            if ($identity['role'] === 'teacher') $builder->orWhere('instructor_user_id', $identity['user_id']);
            $builder->groupEnd();
        }
        $status = $this->request->getGet('status');
        if (is_string($search) && trim($search) !== '') {
            $literal = db_connect()->escapeLikeString(trim($search));
            $builder->groupStart()->like('title', $literal)->orLike('description', $literal)->groupEnd();
        }
        if (is_string($status) && in_array($status, ['draft', 'published', 'archived'], true)) $builder->where('status', $status);
        $total = $builder->countAllResults(false);
        return $this->respond(['data' => $builder->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray(), 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total]]);
    }

    public function show($id = null)
    {
        $id = (int) $id;
        $identity = (new AuthService())->authenticate($this->request);
        $course = db_connect()->table('courses')->where(['id' => $id, 'tenant_id' => $identity['tenant_id']])->get()->getRowArray();
        if ($course && $course['status'] !== 'published' && !LearningController::canAuthor($identity, $course)) $course = null;
        return $course === null ? $this->failNotFound('Course not found.') : $this->respond($course);
    }

    public function create()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (! in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden('Your role cannot create courses.');
        $data = $this->request->getJSON(true) ?? [];
        if (! $this->validateData($data, ['title' => 'required|min_length[2]|max_length[180]', 'description' => 'permit_empty|max_length[10000]', 'status' => 'required|in_list[draft,published,archived]'])) return $this->failValidationErrors($this->validator->getErrors());
        $db=db_connect();if(!$db->transBegin())return $this->failServerError('Course could not be saved.');$committed=false;
        try {
            $db->table('courses')->insert(['tenant_id' => $identity['tenant_id'], 'title' => $data['title'], 'description' => $data['description'] ?? null, 'status' => $data['status'], 'instructor_user_id' => $identity['user_id'], 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
            $id=(int)$db->insertID();\App\Services\DynamicForms::capture($identity,'course',$id,$data['custom_forms']??[]);
            $committed=$db->transStatus()&&$db->transCommit();return $committed?$this->respondCreated(['id'=>$id]):$this->failServerError('Course could not be saved.');
        }catch(\DomainException $error){return $this->fail($error->getMessage(),$error->getCode()?:400);}
        finally{if(!$committed)$db->transRollback();}
    }

    public function update($id = null)
    {
        $id = (int) $id;
        $identity = (new AuthService())->authenticate($this->request);
        if (! in_array($identity['role'], ['organization_owner', 'platform_admin', 'teacher'], true)) return $this->failForbidden('Your role cannot update courses.');
        $data = $this->request->getJSON(true);
        $rules = ['title' => 'required|min_length[2]|max_length[180]', 'description' => 'permit_empty|max_length[10000]', 'status' => 'required|in_list[draft,published,archived]'];
        if (!is_array($data) || !$data || array_diff_key($data, $rules)) return $this->failValidationErrors(['body' => 'Supply title, description, or status.']);
        if (!$this->validateData($data, array_intersect_key($rules, $data))) return $this->failValidationErrors($this->validator->getErrors());
        $course = db_connect()->table('courses')->where(['id' => $id, 'tenant_id' => $identity['tenant_id']])->get()->getRowArray();
        if (!$course) return $this->failNotFound('Course not found.');
        if (!LearningController::canAuthor($identity, $course)) return $this->failForbidden();
        $data['updated_at'] = date('Y-m-d H:i:s');
        db_connect()->table('courses')->where(['id' => $id, 'tenant_id' => $identity['tenant_id']])->update($data);
        return $this->respond(['id' => $id, 'updated' => true]);
    }

    public function delete($id = null)
    {
        $id = (int) $id;
        $identity = (new AuthService())->authenticate($this->request);
        if (! in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden('Your role cannot delete courses.');
        $builder = db_connect()->table('courses')->where(['id' => $id, 'tenant_id' => $identity['tenant_id']]);
        if ($builder->countAllResults() === 0) return $this->failNotFound('Course not found.');
        if (db_connect()->table('online_exams')->where(['tenant_id' => $identity['tenant_id'], 'course_id' => $id])->countAllResults()) {
            return $this->fail('Archive the course to preserve its quizzes and attempt records.', 409);
        }
        db_connect()->table('courses')->where(['id' => $id, 'tenant_id' => $identity['tenant_id']])->delete();
        return $this->respondDeleted(['id' => $id]);
    }
}
