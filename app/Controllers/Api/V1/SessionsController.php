<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\RESTful\ResourceController;

final class SessionsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        $page = filter_var($this->request->getGet('page') ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($page === false) return $this->failValidationErrors(['page' => 'Enter a valid page number.']);
        $db = db_connect();
        $query = $db->table('user_sessions')->where(['user_id' => $identity['user_id'], 'revoked_at' => null])
            ->where('expires_at >', date('Y-m-d H:i:s'));
        $total = $query->countAllResults(false);
        $rows = $query->select('id,device_name,last_seen_at,expires_at,token_hash')->orderBy('id', 'DESC')->get(20, ($page - 1) * 20)->getResultArray();
        $hash = $this->tokenHash();
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['current'] = hash_equals($row['token_hash'], $hash);
            unset($row['token_hash']);
        }
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function revoke($id = null)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()
                || !$db->query("SELECT id FROM users WHERE id=? AND tenant_id=? AND status='active' FOR UPDATE", [$identity['user_id'], $identity['tenant_id']])->getRowArray()) return $this->failForbidden();
            $query = $db->table('user_sessions')->where(['user_id' => $identity['user_id'], 'revoked_at' => null]);
            if ($id === null) $query->where('token_hash !=', $this->tokenHash());
            else {
                if (!$db->table('user_sessions')->where(['id' => $id, 'user_id' => $identity['user_id']])->countAllResults()) return $this->failNotFound();
                $query->where('id', $id);
            }
            $query->update(['revoked_at' => date('Y-m-d H:i:s')]);
            $db->table('audit_logs')->insert([
                'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
                'action' => $id === null ? 'account.other_sessions_revoked' : 'account.session_revoked',
                'entity_type' => 'user', 'entity_id' => $identity['user_id'], 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['revoked' => true]) : $this->failServerError();
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function tokenHash(): string
    {
        return hash('sha256', preg_replace('/^Bearer\s+/i', '', $this->request->getHeaderLine('Authorization')));
    }
}
