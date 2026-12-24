<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\ModuleAccess;
use CodeIgniter\RESTful\ResourceController;

final class WorkspaceThemeController extends ResourceController
{
    protected $format = 'json';
    private const DEFAULTS = ['palette' => 'violet', 'density' => 'comfortable', 'text_size' => 'standard', 'revision' => 0];

    private function read(int $tenant): array
    {
        $row = db_connect()->table('tenant_settings')->where(['tenant_id' => $tenant, 'setting_key' => 'admin_theme'])->get()->getRowArray();
        return $row ? json_decode($row['setting_value'], true, 512, JSON_THROW_ON_ERROR) : self::DEFAULTS;
    }

    private function present(int $tenant): array
    {
        $theme = $this->read($tenant);
        $branding = in_array(ModuleAccess::describe($tenant)['effective_plan'], ['growth', 'enterprise', 'trial', 'legacy_all'], true);
        $effective = $theme;
        if (!$branding) $effective['palette'] = 'violet';
        return ['theme' => $theme, 'effective_theme' => $effective, 'can_brand' => $branding, 'mobile_design' => \App\Services\MobileDesign::view($tenant)];
    }

    public function index()
    {
        $identity = (new AuthService())->authenticate($this->request);
        return $this->response->setHeader('Cache-Control', 'no-store')->setJSON($this->present($identity['tenant_id']));
    }

    public function save()
    {
        $identity = (new AuthService())->authenticate($this->request);
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || array_diff_key($data, self::DEFAULTS)
            || !in_array($data['palette'] ?? null, ['violet', 'ocean', 'forest', 'slate'], true)
            || !in_array($data['density'] ?? null, ['comfortable', 'compact'], true)
            || !in_array($data['text_size'] ?? null, ['standard', 'large'], true)
            || !is_int($data['revision'] ?? null) || $data['revision'] < 0) return $this->failValidationErrors(['theme' => 'Choose a supported palette, spacing, text size, and current revision.']);
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Theme could not be saved.');
        $committed = false;
        try {
            $db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE', [$identity['tenant_id']])->getRowArray();
            $current = $this->read($identity['tenant_id']);
            if ($current['revision'] !== $data['revision']) return $this->fail('Theme changed. Reload its settings before saving.', 409);
            if ($data['palette'] !== 'violet' && !($this->present($identity['tenant_id'])['can_brand'])) return $this->failForbidden('Additional branding palettes require an active paid plan.');
            $data['revision']++;
            $db->query('INSERT INTO tenant_settings (tenant_id,setting_key,setting_value,updated_at) VALUES (?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=UTC_TIMESTAMP()',
                [$identity['tenant_id'], 'admin_theme', json_encode($data, JSON_THROW_ON_ERROR)]);
            $db->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
                'action' => 'workspace.theme_updated', 'entity_type' => 'tenant', 'entity_id' => $identity['tenant_id'],
                'metadata' => json_encode(['before' => $current, 'after' => $data], JSON_THROW_ON_ERROR), 'created_at' => gmdate('Y-m-d H:i:s')]);
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError('Theme could not be saved.');
            return $this->respond($this->present($identity['tenant_id']));
        } finally { if (!$committed) $db->transRollback(); }
    }
}
