<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\InstitutionProfile;
use CodeIgniter\RESTful\ResourceController;

final class AuthController extends ResourceController
{
    protected $format = 'json';
    private const WORKSPACE_TYPE_RULE = 'required|in_list[school,coaching_institute,training_center]';

    public function register()
    {
        $data = $this->request->getJSON(true) ?? [];
        $rules = ['tenant_name' => 'required|min_length[2]|max_length[180]', 'tenant_slug' => 'required|alpha_dash|min_length[2]|max_length[100]', 'display_name' => 'required|min_length[2]|max_length[180]', 'email' => 'required|valid_email|max_length[254]', 'password' => 'required|min_length[12]|max_length[128]'];
        if (array_key_exists('tenant_type', $data)) $rules['tenant_type'] = self::WORKSPACE_TYPE_RULE;
        if (! $this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        if (strlen($data['password']) > 72) return $this->failValidationErrors(['password' => 'Use a password of at most 72 bytes.']);
        try {
            return $this->respondCreated((new AuthService())->register($data));
        } catch (\DomainException $exception) {
            return $this->fail($exception->getMessage(), 409, 'account_exists');
        }
    }

    public function login()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $data = $this->request->getJSON(true) ?? [];
        $rules = ['tenant_slug' => 'required|alpha_dash|max_length[100]', 'email' => 'required|valid_email|max_length[254]', 'password' => 'required|max_length[128]', 'device_name' => 'permit_empty|max_length[120]'];
        if (! $this->validateData($data, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        $ip = $this->request->getIPAddress();
        $accountKey = hash('sha256', json_encode([$ip, strtolower(trim($data['tenant_slug'])), strtolower(trim($data['email']))]));
        $throttle = service('throttler');
        $accountLimit = max(1, (int) env('EDUVERSE_LOGIN_ACCOUNT_LIMIT', 20));
        $ipLimit = max(1, (int) env('EDUVERSE_LOGIN_IP_LIMIT', 120));
        if (!$throttle->check('login-ip-' . hash('sha256', $ip), $ipLimit, 60)
            || !$throttle->check('login-account-' . $accountKey, $accountLimit, 60)) {
            $this->response->setHeader('Retry-After', '60');
            return $this->fail('Too many sign-in attempts. Please wait one minute and try again.', 429);
        }
        $token = (new AuthService())->login($data);
        return $token === null
            ? $this->failUnauthorized('We couldn’t sign you in. Check your workspace slug, email address, and password.')
            : $this->respond($token);
    }

    public function me()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $db = db_connect();
        $user = $db->table('users')->select('display_name,email')->where('id', $identity['user_id'])->get()->getRowArray();
        $profile = InstitutionProfile::read($db, $identity['tenant_id']);
        $this->response->setHeader('Cache-Control', 'no-store');
        return $this->respond([...$identity, ...$user,
            'workspace_logo_url' => \App\Services\WorkspaceLogo::read($identity['tenant_id'], $profile)['url'],
            'platform_operator' => AuthService::isPlatformOperator($identity)]);
    }

    public function workspaceType()
    {
        $identity = (new AuthService())->authenticate($this->request);
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['tenant_type' => self::WORKSPACE_TYPE_RULE])) {
            return $this->failValidationErrors(['tenant_type' => 'Choose School, Coaching institute, or Training center.']);
        }
        $type = $data['tenant_type'];
        $db = db_connect();
        $db->transStart();
        $db->table('tenants')->where('id', $identity['tenant_id'])->update([
            'tenant_type' => $type, 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $db->table('audit_logs')->insert([
            'tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'action' => 'workspace.type_updated', 'entity_type' => 'tenant', 'entity_id' => $identity['tenant_id'],
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        if (!$db->transComplete()) return $this->failServerError('The workspace type could not be saved.');
        return $this->respond(['tenant_type' => $type]);
    }

    public function logout()
    {
        (new AuthService())->revoke($this->request);
        return $this->respondNoContent();
    }
}
