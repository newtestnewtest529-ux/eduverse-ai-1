<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class PlatformOperator extends BaseCommand
{
    protected $group = 'Platform';
    protected $name = 'platform:operator';
    protected $description = 'Grant or revoke platform operator access for an existing workspace owner.';
    protected $usage = 'platform:operator <grant|revoke> <workspace-slug> <email>';

    public function run(array $params)
    {
        [$action, $slug, $email] = array_pad($params, 3, null);
        if (count($params) !== 3 || !in_array($action, ['grant', 'revoke'], true) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            CLI::error($this->usage);
            return EXIT_ERROR;
        }
        $db = db_connect();
        if (!$db->transBegin()) return EXIT_ERROR;
        $committed = false;
        try {
            $tenant = $db->query('SELECT id,access_status FROM tenants WHERE slug=? FOR UPDATE', [strtolower($slug)])->getRowArray();
            if (!$tenant) {
                CLI::error('Workspace not found.');
                return EXIT_ERROR;
            }
            $user = $db->table('users u')->select('u.id')->where(['u.tenant_id' => $tenant['id'], 'u.email' => strtolower($email)]);
            if ($action === 'grant') {
                $user->join('tenant_memberships m', 'm.user_id=u.id AND m.tenant_id=u.tenant_id')
                    ->where(['m.role' => 'organization_owner', 'u.status' => 'active']);
            }
            $record = $user->get()->getRowArray();
            if (!$record || ($action === 'grant' && $tenant['access_status'] !== 'active')) {
                CLI::error('An eligible account was not found in this workspace.');
                return EXIT_ERROR;
            }
            $saved = $action === 'grant'
                ? $db->query('INSERT INTO platform_operators (user_id,granted_at) VALUES (?,?) ON DUPLICATE KEY UPDATE user_id=platform_operators.user_id', [$record['id'], gmdate('Y-m-d H:i:s')])
                : $db->table('platform_operators')->where('user_id', $record['id'])->delete();
            $committed = $saved && $db->transStatus() && $db->transCommit();
            if (!$committed) return EXIT_ERROR;
            CLI::write($action === 'grant' ? 'Platform operator access granted.' : 'Platform operator access revoked.');
            return EXIT_SUCCESS;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
