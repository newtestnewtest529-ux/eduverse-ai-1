<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\RESTful\ResourceController;

final class AcademicsController extends ResourceController
{
    protected $format = 'json';

    public function years()
    {
        $identity = (new AuthService())->authenticate($this->request);
        return $this->respond(['data' => db_connect()->table('academic_years')
            ->select('id, tenant_id, name, starts_on, ends_on, status')
            ->where('tenant_id', $identity['tenant_id'])->orderBy('starts_on', 'DESC')->get()->getResultArray()]);
    }

    public function createYear()
    {
        $identity = $this->manager();
        if ($identity instanceof \CodeIgniter\HTTP\ResponseInterface) return $identity;
        $data = $this->request->getJSON(true) ?? [];
        if (!$this->validateData($data, ['name' => 'required|max_length[120]', 'starts_on' => 'required|valid_date[Y-m-d]', 'ends_on' => 'required|valid_date[Y-m-d]', 'status' => 'required|in_list[planned,active,closed]'])) return $this->failValidationErrors($this->validator->getErrors());
        if ($data['ends_on'] < $data['starts_on']) return $this->failValidationErrors(['ends_on' => 'End date must follow start date.']);
        $db = db_connect(); $db->table('academic_years')->insert(['tenant_id' => $identity['tenant_id'], 'name' => $data['name'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'status' => $data['status']]);
        return $this->respondCreated(['id' => $db->insertID()]);
    }

    public function subjects()
    {
        $identity = (new AuthService())->authenticate($this->request);
        return $this->respond(['data' => db_connect()->table('subjects')->where('tenant_id', $identity['tenant_id'])->orderBy('name')->get()->getResultArray()]);
    }

    public function createSubject()
    {
        $identity = $this->manager();
        if ($identity instanceof \CodeIgniter\HTTP\ResponseInterface) return $identity;
        $data = $this->request->getJSON(true) ?? [];
        if (!$this->validateData($data, ['code' => 'required|max_length[40]', 'name' => 'required|max_length[120]', 'description' => 'permit_empty|max_length[10000]'])) return $this->failValidationErrors($this->validator->getErrors());
        $db = db_connect(); $db->table('subjects')->insert(['tenant_id' => $identity['tenant_id'], 'code' => strtoupper($data['code']), 'name' => $data['name'], 'description' => $data['description'] ?? null]);
        return $this->respondCreated(['id' => $db->insertID()]);
    }

    private function manager(): array|\CodeIgniter\HTTP\ResponseInterface
    {
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true) ? $identity : $this->failForbidden();
    }
}
