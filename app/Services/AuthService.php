<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\RequestInterface;

final class AuthService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    public function resolveTenant(string $slug): ?array
    {
        return $this->db->table('tenants')->where('slug', strtolower(trim($slug)))->get()->getRowArray();
    }

    public function activeTenant(string $slug): ?array
    {
        return $this->db->table('tenants')->where(['slug' => strtolower(trim($slug)), 'access_status' => 'active'])->get()->getRowArray();
    }

    public static function isPlatformOperator(array $identity): bool
    {
        return $identity['role'] === 'organization_owner'
            && db_connect()->table('platform_operators')->where('user_id', $identity['user_id'])->countAllResults() === 1;
    }

    public function register(array $input): array
    {
        $tenant = $this->resolveTenant((string) $input['tenant_slug']);
        if ($tenant !== null) throw new \DomainException('This tenant slug is already registered. Ask an administrator for an invitation.');
        $this->db->transStart();
        $this->db->table('tenants')->insert([
            'name' => $input['tenant_name'],
            'slug' => strtolower(trim($input['tenant_slug'])),
            'tenant_type' => $input['tenant_type'] ?? 'school',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $tenant = $this->resolveTenant((string) $input['tenant_slug']);
        $this->db->table('tenant_module_access')->insert(['tenant_id' => $tenant['id'], 'plan' => 'trial', 'addons' => '[]', 'expires_at' => gmdate('Y-m-d H:i:s', time() + 14 * 86400), 'revision' => 1, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $existing = $this->db->table('users')->where(['tenant_id' => $tenant['id'], 'email' => strtolower($input['email'])])->get()->getRowArray();
        if ($existing !== null) throw new \DomainException('An account already exists for this email in the tenant.');
        $this->db->table('users')->insert([
            'tenant_id' => $tenant['id'], 'email' => strtolower($input['email']), 'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT),
            'display_name' => $input['display_name'], 'status' => 'active', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $userId = (int) $this->db->insertID();
        $this->db->table('tenant_memberships')->insert(['tenant_id' => $tenant['id'], 'user_id' => $userId, 'role' => 'organization_owner', 'created_at' => date('Y-m-d H:i:s')]);
        $membershipId = (int) $this->db->insertID();
        $ownerRole = $this->db->table('roles')->where(['tenant_id' => $tenant['id'], 'name' => 'organization_owner'])->get()->getRowArray();
        if ($ownerRole === null) {
            $this->db->table('roles')->insert(['tenant_id' => $tenant['id'], 'name' => 'organization_owner', 'is_system' => true]);
            $ownerRole = ['id' => $this->db->insertID()];
        }
        $this->db->table('membership_roles')->insert(['tenant_id' => $tenant['id'], 'membership_id' => $membershipId, 'role_id' => $ownerRole['id']]);
        $token = $this->issueToken($userId, (int) $tenant['id'], 'First device');
        $this->db->transComplete();
        if ($this->db->transStatus() === false) throw new \RuntimeException('Workspace creation could not be completed.');
        return $token;
    }

    public function login(array $input): ?array
    {
        $tenant = $this->activeTenant((string) $input['tenant_slug']);
        if ($tenant === null) return null;
        $user = $this->db->table('users')->where(['tenant_id' => $tenant['id'], 'email' => strtolower($input['email']), 'status' => 'active'])->get()->getRowArray();
        if ($user === null || !password_verify($input['password'], $user['password_hash'])) return null;
        if (!$this->db->transBegin()) return null;
        $committed = false;
        try {
            if (!$this->db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$tenant['id']])->getRowArray()) {
                return null;
            }
            $current = $this->db->query("SELECT password_hash FROM users WHERE id=? AND status='active' LOCK IN SHARE MODE", [$user['id']])->getRowArray();
            if (!$current || !hash_equals($current['password_hash'], $user['password_hash'])) return null;
            $token = $this->issueToken((int) $user['id'], (int) $tenant['id'], $input['device_name'] ?? 'Browser');
            $committed = $this->db->transStatus() && $this->db->transCommit();
            return $committed ? $token : null;
        } finally {
            if (!$committed) $this->db->transRollback();
        }
    }

    public function authenticate(RequestInterface $request): ?array
    {
        $auth = $request->getHeaderLine('Authorization');
        $tenantSlug = $request->getHeaderLine('X-Tenant-Slug');
        if (!preg_match('/^Bearer\s+(.+)$/i', $auth, $match) || $tenantSlug === '') return null;
        $tenant = $this->activeTenant($tenantSlug);
        if ($tenant === null) return null;
        $session = $this->db->table('user_sessions s')->select('s.id,s.user_id')->join('users u', 'u.id=s.user_id')
            ->where(['s.token_hash' => hash('sha256', $match[1]), 'u.tenant_id' => $tenant['id'], 'u.status' => 'active', 's.revoked_at' => null])
            ->where('s.expires_at >=', date('Y-m-d H:i:s'))->get()->getRowArray();
        if ($session === null) return null;
        $membership = $this->db->table('tenant_memberships')->where(['tenant_id' => $tenant['id'], 'user_id' => $session['user_id']])->get()->getRowArray();
        if ($membership === null) return null;
        $this->db->table('user_sessions')->where('id', $session['id'])->update(['last_seen_at' => date('Y-m-d H:i:s')]);
        return ['user_id' => (int) $session['user_id'], 'tenant_id' => (int) $tenant['id'],
            'tenant_type' => $tenant['tenant_type'], 'tenant_name' => $tenant['name'], 'role' => $membership['role']];
    }

    public function revoke(RequestInterface $request): void
    {
        $auth = $request->getHeaderLine('Authorization');
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $match)) $this->db->table('user_sessions')->where('token_hash', hash('sha256', $match[1]))->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    private function issueToken(int $userId, int $tenantId, string $deviceName): array
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
        $this->db->table('user_sessions')->insert(['user_id' => $userId, 'token_hash' => hash('sha256', $token), 'device_name' => substr($deviceName, 0, 120), 'last_seen_at' => date('Y-m-d H:i:s'), 'expires_at' => $expiresAt]);
        return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expiresAt, 'tenant_id' => $tenantId, 'user_id' => $userId];
    }
}
