<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\ModuleAccess;
use CodeIgniter\RESTful\ResourceController;

final class SubscriptionsController extends ResourceController
{
    protected $format = 'json';

    public function modules()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        return $this->respond(ModuleAccess::describe($identity['tenant_id']));
    }

    public function show($id = null)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!AuthService::isPlatformOperator($identity)) return $this->failForbidden();
        $workspace = db_connect()->table('tenants')->select('id,name,slug')->where('id', $id)->get()->getRowArray();
        if (!$workspace) return $this->failNotFound('Workspace not found.');
        return $this->respond(['workspace' => $workspace, ...ModuleAccess::describe((int) $id)]);
    }

    public function update($id = null)
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!AuthService::isPlatformOperator($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !in_array($data['plan'] ?? null, ['basic', 'growth', 'enterprise'], true)
            || !is_int($data['revision'] ?? null) || $data['revision'] < 0 || !is_string($data['reason'] ?? null)
            || trim($data['reason']) === '' || mb_strlen($data['reason']) > 500
            || !is_array($data['addons'] ?? null) || !array_is_list($data['addons']) || count($data['addons']) > count(ModuleAccess::ADDONS)
            || count(array_filter($data['addons'], static fn ($value) => !is_string($value) || !in_array($value, ModuleAccess::ADDONS, true))) > 0
            || !array_key_exists('expires_at', $data)) return $this->failValidationErrors(['subscription' => 'Provide a plan, supported add-ons, expiry or null, current revision, and a reason of up to 500 characters.']);
        $expiry = $data['expires_at'];
        if ($expiry !== null && (!is_string($expiry) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $expiry)
            || ($date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiry)) === false || $date->format('Y-m-d H:i:s') !== $expiry || $expiry < '1000-01-01 00:00:00')) return $this->failValidationErrors(['expires_at' => 'Use a valid UTC timestamp or null.']);
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Subscription could not be saved.');
        $committed = false;
        try {
            $workspace = $db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE', [$id])->getRowArray();
            if (!$workspace) return $this->failNotFound('Workspace not found.');
            if (!$db->query('SELECT user_id FROM platform_operators WHERE user_id=? LOCK IN SHARE MODE', [$identity['user_id']])->getRowArray()) return $this->failForbidden();
            $current = ModuleAccess::subscription((int) $id);
            if ($current['revision'] !== $data['revision']) return $this->fail('This subscription changed. Reload before saving.', 409);
            $record = ['plan' => $data['plan'], 'addons' => json_encode(array_values(array_unique($data['addons'])), JSON_THROW_ON_ERROR),
                'expires_at' => $expiry, 'revision' => $current['revision'] + 1, 'updated_at' => gmdate('Y-m-d H:i:s')];
            $saved = $current['revision'] === 0 ? $db->table('tenant_module_access')->insert(['tenant_id' => $id] + $record)
                : $db->table('tenant_module_access')->where('tenant_id', $id)->update($record);
            if (!$saved || !$db->table('audit_logs')->insert(['tenant_id' => $id, 'actor_user_id' => $identity['user_id'],
                'action' => 'platform.subscription_updated', 'entity_type' => 'tenant', 'entity_id' => $id,
                'metadata' => json_encode(['before' => $current, 'after' => $record, 'reason' => trim($data['reason'])], JSON_THROW_ON_ERROR), 'created_at' => gmdate('Y-m-d H:i:s')])) return $this->failServerError('Subscription could not be audited.');
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError('Subscription could not be saved.');
            return $this->respond(ModuleAccess::describe((int) $id));
        } finally { if (!$committed) $db->transRollback(); }
    }
}
