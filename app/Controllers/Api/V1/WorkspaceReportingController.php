<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;

final class WorkspaceReportingController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $reports = $db->table('workspace_reporting_links l')->select('l.id,t.id AS tenant_id,t.name')
            ->join('tenants t', 't.id=l.sharing_tenant_id')->where(['l.viewer_tenant_id' => $tenant, 'l.revoked_at' => null, 't.access_status' => 'active'])
            ->orderBy('t.name')->get()->getResultArray();
        $sharing = $db->table('workspace_reporting_links l')->select('l.id,t.name')
            ->join('tenants t', 't.id=l.viewer_tenant_id')->where(['l.sharing_tenant_id' => $tenant, 'l.revoked_at' => null])
            ->orderBy('t.name')->get()->getResultArray();
        return $this->respond([
            'workspace' => ['name' => $identity['tenant_name']] + $this->counts($db, $tenant),
            'reports' => array_map(fn (array $row): array => [
                'id' => (int) $row['id'], 'name' => $row['name'],
            ] + $this->counts($db, (int) $row['tenant_id']), $reports),
            'sharing' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'], 'name' => $row['name'],
            ], $sharing),
        ]);
    }

    public function invite()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $code = bin2hex(random_bytes(24));
        $expires = gmdate('Y-m-d H:i:s', time() + 900);
        if (!db_connect()->table('workspace_reporting_invites')->insert([
            'tenant_id' => $identity['tenant_id'], 'code_hash' => hash('sha256', $code), 'expires_at' => $expires,
        ])) return $this->failServerError('The reporting code could not be created.');
        return $this->respondCreated(['code' => $code, 'expires_at' => $expires]);
    }

    public function connect()
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $code = is_array($data) ? ($data['code'] ?? null) : null;
        if (!is_string($code) || !preg_match('/\A[0-9a-f]{48}\z/', strtolower(trim($code)))) {
            return $this->failValidationErrors(['code' => 'Enter a valid reporting code.']);
        }
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('The reporting link could not be saved.');
        $committed = false;
        try {
            $now = gmdate('Y-m-d H:i:s');
            $invite = $db->query('SELECT id,tenant_id FROM workspace_reporting_invites
                WHERE code_hash=? AND used_at IS NULL AND expires_at > ? FOR UPDATE',
                [hash('sha256', strtolower(trim($code))), $now])->getRowArray();
            if (!$invite) return $this->failNotFound('Reporting code expired, already used, or unavailable.');
            if (!$db->table('tenants')->where(['id' => $invite['tenant_id'], 'access_status' => 'active'])->countAllResults()) {
                return $this->failNotFound('Reporting code expired, already used, or unavailable.');
            }
            if ((int) $invite['tenant_id'] === $identity['tenant_id']) return $this->failValidationErrors(['code' => 'Use a code from a different workspace.']);
            if (!$db->query('INSERT INTO workspace_reporting_links (viewer_tenant_id,sharing_tenant_id,linked_at) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE revoked_at=NULL, linked_at=?',
                [$identity['tenant_id'], $invite['tenant_id'], $now, $now])
                || !$db->table('workspace_reporting_invites')->where('id', $invite['id'])->update(['used_at' => $now])) {
                return $this->failServerError('The reporting link could not be saved.');
            }
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['connected' => true]) : $this->failServerError('The reporting link could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function disconnect($id)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$db->table('workspace_reporting_links')->where(['id' => $id, 'revoked_at' => null])
            ->groupStart()->where('viewer_tenant_id', $tenant)->orWhere('sharing_tenant_id', $tenant)->groupEnd()
            ->update(['revoked_at' => gmdate('Y-m-d H:i:s')])) return $this->failServerError('The reporting link could not be revoked.');
        if (!$db->affectedRows()) return $this->failNotFound('Active reporting link not found.');
        return $this->respond(['disconnected' => true]);
    }

    private function counts(BaseConnection $db, int $tenant): array
    {
        return [
            'learners' => $db->table('student_profiles')->where('tenant_id', $tenant)->countAllResults(),
            'batches' => $db->table('sections')->where('tenant_id', $tenant)->countAllResults(),
            'published_courses' => $db->table('courses')->where(['tenant_id' => $tenant, 'status' => 'published'])->countAllResults(),
        ];
    }

    private function manager(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
