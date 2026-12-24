<?php

namespace App\Controllers\Api\V1;

use App\Services\AccountLinks;
use App\Services\AccountMail;
use App\Services\AuthService;
use App\Services\StudentProvisioner;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\RESTful\ResourceController;
use RuntimeException;
use Throwable;

final class AccountAccessController extends ResourceController
{
    protected $format = 'json';
    private const SLUG = 'required|alpha_dash|max_length[100]';
    private const EMAIL = 'required|valid_email|max_length[254]';

    public function requestVerification()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!$identity) return $this->failUnauthorized();
        if (!AccountMail::available()) return $this->fail('Email delivery has not been configured.', 503);
        if (!service('throttler')->check('verify-email-' . $identity['user_id'], 3, 900)) {
            return $this->fail('Please wait before requesting another confirmation email.', 429);
        }
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            $tenant = $db->query("SELECT slug FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray();
            $user = $db->query("SELECT email FROM users WHERE id=? AND tenant_id=? AND status='active' FOR UPDATE",
                [$identity['user_id'], $identity['tenant_id']])->getRowArray();
            if (!$tenant || !$user) return $this->failForbidden();
            $token = AccountLinks::issue($db, $identity['user_id'], AccountLinks::VERIFY);
            $this->audit($db, $identity['tenant_id'], $identity['user_id'], $identity['user_id'], 'account.email_verification_requested');
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError();
        } finally {
            if (!$committed) $db->transRollback();
        }
        if (!$this->deliver($db, $user['email'], $tenant['slug'], AccountLinks::VERIFY, $token)) {
            return $this->fail('The confirmation email could not be sent. Please retry.', 503);
        }
        return $this->respond(['sent' => true]);
    }

    public function confirmVerification()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $data = $this->request->getJSON(true);
        if (!$this->valid($data, ['tenant_slug' => self::SLUG, 'token' => 'required|exact_length[64]|hex'])) {
            return $this->failValidationErrors(['token' => 'Enter a valid confirmation link.']);
        }
        if (!service('throttler')->check('verify-attempt-' . hash('sha256', $this->request->getIPAddress()), 30, 60)) return $this->fail('Try again in a minute.', 429);
        $db = db_connect();
        $hash = hash('sha256', strtolower($data['token']));
        $candidate = $db->table('identity_tokens')->select('user_id')->where('token_hash', $hash)->get()->getRowArray();
        if (!$candidate) return $this->invalidLink();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            $tenant = $db->query("SELECT id FROM tenants WHERE slug=? AND access_status='active' LOCK IN SHARE MODE", [strtolower($data['tenant_slug'])])->getRowArray();
            if (!$tenant) return $this->invalidLink();
            $user = $db->query("SELECT id FROM users WHERE id=? AND tenant_id=? AND status='active' FOR UPDATE", [$candidate['user_id'], $tenant['id']])->getRowArray();
            if (!$user) return $this->invalidLink();
            $now = gmdate('Y-m-d H:i:s');
            $token = $db->query('SELECT id FROM identity_tokens WHERE user_id=? AND token_hash=? AND purpose=? AND consumed_at IS NULL AND expires_at>? FOR UPDATE',
                [$user['id'], $hash, AccountLinks::VERIFY, $now])->getRowArray();
            if (!$token) return $this->invalidLink();
            $db->table('identity_tokens')->where('id', $token['id'])->update(['consumed_at' => $now]);
            $this->audit($db, (int) $tenant['id'], (int) $user['id'], (int) $user['id'], 'account.email_verified');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['verified' => true]) : $this->failServerError();
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function invite()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'] ?? '', ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!$this->valid($data, [
            'email' => self::EMAIL, 'display_name' => 'required|min_length[2]|max_length[180]',
            'role' => 'required|in_list[teacher,student,guardian,librarian]', 'reference' => 'permit_empty|max_length[60]',
        ])) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'Enter invitation details.']);
        $reference = trim($data['reference'] ?? '');
        if ($data['role'] !== 'guardian' && $reference === '') return $this->failValidationErrors(['reference' => 'Enter a staff or learner number.']);
        if (!AccountMail::available()) return $this->fail('Email delivery has not been configured.', 503);
        $tenant = $identity['tenant_id'];
        if (!service('throttler')->check('invitations-' . $tenant, 30, 60)) return $this->fail('Try again in a minute.', 429);
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        $email = strtolower($data['email']);
        try {
            $workspace = $db->query("SELECT slug FROM tenants WHERE id=? AND access_status='active' FOR UPDATE", [$tenant])->getRowArray();
            if (!$workspace) return $this->failForbidden();
            $user = $db->query('SELECT id,status FROM users WHERE tenant_id=? AND email=? FOR UPDATE', [$tenant, $email])->getRowArray();
            if ($user) {
                $role = $db->table('tenant_memberships')->where(['tenant_id' => $tenant, 'user_id' => $user['id'], 'role' => $data['role']])->countAllResults();
                if (!in_array($user['status'], ['invited', 'invitation_revoked'], true) || !$role) {
                    return $this->fail('An account already exists for this email in this workspace.', 409);
                }
                $userId = (int) $user['id'];
                if ($user['status'] === 'invitation_revoked') {
                    $db->table('users')->where('id', $userId)->update(['status' => 'invited', 'updated_at' => gmdate('Y-m-d H:i:s')]);
                }
            } else {
                $userId = $this->createInvitedUser($db, $tenant, $data, $reference);
            }
            $token = AccountLinks::issue($db, $userId, AccountLinks::INVITE);
            $this->audit($db, $tenant, $identity['user_id'], $userId, 'account.invited');
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError('The invitation could not be saved.');
        } catch (RuntimeException $failure) {
            if ((int) $failure->getCode() === 1062) return $this->fail('That email address or account number is already in use.', 409);
            throw $failure;
        } finally {
            if (!$committed) $db->transRollback();
        }
        if (!$this->deliver($db, $email, $workspace['slug'], AccountLinks::INVITE, $token)) {
            return $this->fail('The invitation email could not be sent. Submit the invitation again to retry.', 503);
        }
        return $this->respondCreated(['sent' => true]);
    }

    public function revokeInvitation()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'] ?? '', ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!$this->valid($data, ['email' => self::EMAIL])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['email' => 'Enter the invited email address.']);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$tenant])->getRowArray()) {
                return $this->failForbidden();
            }
            $user = $db->query("SELECT id FROM users WHERE tenant_id=? AND email=? AND status='invited' FOR UPDATE",
                [$tenant, strtolower($data['email'])])->getRowArray();
            if (!$user) return $this->failNotFound('No pending invitation for this email address.');
            $now = gmdate('Y-m-d H:i:s');
            $db->table('users')->where('id', $user['id'])->update(['status' => 'invitation_revoked', 'updated_at' => $now]);
            $db->table('identity_tokens')->where(['user_id' => $user['id'], 'purpose' => AccountLinks::INVITE, 'consumed_at' => null])
                ->update(['consumed_at' => $now]);
            $this->audit($db, $tenant, $identity['user_id'], (int) $user['id'], 'account.invitation_revoked');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['revoked' => true]) : $this->failServerError('The invitation could not be revoked.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function requestReset()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $data = $this->request->getJSON(true);
        if (!$this->valid($data, ['tenant_slug' => self::SLUG, 'email' => self::EMAIL])) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'Enter your workspace and email.']);
        }
        if (!AccountMail::available()) return $this->fail('Password recovery email has not been configured.', 503);
        $slug = strtolower($data['tenant_slug']);
        $email = strtolower($data['email']);
        $accepted = ['message' => 'If these details match an account, check your email for an access link.'];
        $throttle = service('throttler');
        if (!$throttle->check('account-recovery-ip-' . hash('sha256', $this->request->getIPAddress()), 15, 900)
            || !$throttle->check('account-recovery-' . hash('sha256', $slug . '|' . $email), 4, 900)) {
            return $this->respond($accepted, 202);
        }
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            $workspace = $db->query("SELECT id FROM tenants WHERE slug=? AND access_status='active' LOCK IN SHARE MODE", [$slug])->getRowArray();
            if (!$workspace) return $this->respond($accepted, 202);
            $user = $db->query("SELECT id,status FROM users WHERE tenant_id=? AND email=? AND status IN ('active','invited') FOR UPDATE",
                [$workspace['id'], $email])->getRowArray();
            if (!$user) return $this->respond($accepted, 202);
            $purpose = $user['status'] === 'invited' ? AccountLinks::INVITE : AccountLinks::RESET;
            $token = AccountLinks::issue($db, (int) $user['id'], $purpose);
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError('The recovery request could not be processed.');
        } finally {
            if (!$committed) $db->transRollback();
        }
        $this->deliver($db, $email, $slug, $purpose, $token);
        return $this->respond($accepted, 202);
    }

    public function complete()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $data = $this->request->getJSON(true);
        if (!$this->valid($data, [
            'tenant_slug' => self::SLUG, 'token' => 'required|exact_length[64]|hex',
            'purpose' => 'required|in_list[invitation,password_reset]', 'password' => 'required|min_length[12]|max_length[72]',
        ])) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'Enter a valid access link and password.']);
        if (strlen($data['password']) > 72) return $this->failValidationErrors(['password' => 'Use a password of at most 72 bytes.']);
        if (!service('throttler')->check('account-link-attempts-' . hash('sha256', $this->request->getIPAddress()), 30, 60)) {
            return $this->fail('Try again in a minute.', 429);
        }
        $db = db_connect();
        $hash = hash('sha256', strtolower($data['token']));
        $candidate = $db->table('identity_tokens')->select('user_id')->where('token_hash', $hash)->get()->getRowArray();
        if (!$candidate) return $this->invalidLink();
        if (!$db->transBegin()) return $this->failServerError();
        $committed = false;
        try {
            $tenant = $db->query("SELECT id FROM tenants WHERE slug=? AND access_status='active' LOCK IN SHARE MODE", [strtolower($data['tenant_slug'])])->getRowArray();
            if (!$tenant) return $this->invalidLink();
            $expected = $data['purpose'] === AccountLinks::INVITE ? 'invited' : 'active';
            $user = $db->query('SELECT id FROM users WHERE id=? AND tenant_id=? AND status=? FOR UPDATE',
                [$candidate['user_id'], $tenant['id'], $expected])->getRowArray();
            if (!$user) return $this->invalidLink();
            $now = gmdate('Y-m-d H:i:s');
            $token = $db->query('SELECT id FROM identity_tokens WHERE user_id=? AND token_hash=? AND purpose=? AND consumed_at IS NULL AND expires_at>? FOR UPDATE',
                [$user['id'], $hash, $data['purpose'], $now])->getRowArray();
            if (!$token) return $this->invalidLink();
            $db->table('users')->where('id', $user['id'])->update([
                'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'status' => 'active', 'updated_at' => $now,
            ]);
            $db->table('identity_tokens')->where(['user_id' => $user['id'], 'consumed_at' => null])
                ->whereIn('purpose', [AccountLinks::INVITE, AccountLinks::RESET])->update(['consumed_at' => $now]);
            $db->table('user_sessions')->where(['user_id' => $user['id'], 'revoked_at' => null])->update(['revoked_at' => $now]);
            $db->table('agenda_subscriptions')->where(['tenant_id' => $tenant['id'], 'user_id' => $user['id']])->delete();
            $this->audit($db, (int) $tenant['id'], (int) $user['id'], (int) $user['id'],
                $expected === 'invited' ? 'account.invitation_accepted' : 'account.password_reset');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['completed' => true]) : $this->failServerError('The password could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function createInvitedUser(BaseConnection $db, int $tenant, array $data, string $reference): int
    {
        $password = bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        $name = trim($data['display_name']);
        $email = strtolower($data['email']);
        if ($data['role'] === 'student') {
            $account = (new StudentProvisioner($db))->create($tenant, [
                'email' => $email, 'display_name' => $name, 'password' => $password, 'student_number' => $reference,
            ], 'invited');
            return $account['user_id'];
        }
        $user = $this->insert($db, 'users', [
            'tenant_id' => $tenant, 'email' => $email, 'display_name' => $name, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status' => 'invited', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->insert($db, 'tenant_memberships', ['tenant_id' => $tenant, 'user_id' => $user, 'role' => $data['role'], 'created_at' => $now]);
        $profile = ['tenant_id' => $tenant, 'user_id' => $user, 'created_at' => $now];
        if (in_array($data['role'], ['teacher', 'librarian'], true)) $this->insert($db, 'staff_profiles', $profile + ['staff_number' => $reference]);
        else $this->insert($db, 'guardian_profiles', $profile);
        return $user;
    }

    private function insert(BaseConnection $db, string $table, array $row): int
    {
        if (!$db->table($table)->insert($row)) throw new RuntimeException('The invitation could not be saved.', (int) $db->error()['code']);
        return (int) $db->insertID();
    }

    private function audit(BaseConnection $db, int $tenant, int $actor, int $user, string $action): void
    {
        $this->insert($db, 'audit_logs', [
            'tenant_id' => $tenant, 'actor_user_id' => $actor, 'action' => $action,
            'entity_type' => 'user', 'entity_id' => $user, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function deliver(BaseConnection $db, string $email, string $slug, string $purpose, string $token): bool
    {
        try {
            if (AccountMail::send($email, $slug, $purpose, $token)) return true;
        } catch (Throwable) {
            // SMTP details may contain recipient information or message content.
        }
        AccountLinks::invalidate($db, $token);
        log_message('error', 'Account email delivery failed.');
        return false;
    }

    private function valid(mixed &$data, array $rules): bool
    {
        if (!is_array($data)) return false;
        foreach ($rules as $key => $_) {
            if (!array_key_exists($key, $data)) continue;
            if (!is_string($data[$key])) return false;
            if ($key !== 'password') $data[$key] = trim($data[$key]);
        }
        return $this->validateData($data, $rules);
    }

    private function invalidLink()
    {
        return $this->fail('This access link has expired or is no longer valid. Request a new link.', 400);
    }
}
