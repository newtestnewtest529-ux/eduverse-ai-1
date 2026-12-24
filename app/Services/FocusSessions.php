<?php

namespace App\Services;

use DomainException;
use RuntimeException;

final class FocusSessions
{
    public const MINUTES = 25;

    public function current(array $identity): array
    {
        $rows = db_connect()->table('focus_sessions')->select('id,status,started_at,ends_at,finished_at')
            ->where(['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id']])
            ->orderBy('id', 'DESC')->get(20)->getResultArray();
        return ['data' => $rows, 'server_time' => gmdate('Y-m-d H:i:s')];
    }

    public function save(array $identity, ?int $id = null, ?string $action = null): array
    {
        $db = db_connect();
        if (!$db->transBegin()) throw new RuntimeException('Focus session could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()
                || !$db->query("SELECT id FROM users WHERE id=? AND tenant_id=? AND status='active' FOR UPDATE", [$identity['user_id'], $identity['tenant_id']])->getRowArray()) {
                throw new DomainException('Account unavailable.', 403);
            }
            $query = $db->table('focus_sessions')->where(['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id']]);
            $session = ($id === null ? $query->where('active_slot', 1) : $query->where('id', $id))->get()->getRowArray();
            $now = gmdate('Y-m-d H:i:s');
            if ($id === null && !$session) {
                $session = ['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'], 'active_slot' => 1,
                    'status' => 'active', 'started_at' => $now, 'ends_at' => gmdate('Y-m-d H:i:s', time() + self::MINUTES * 60), 'finished_at' => null];
                if (!$db->table('focus_sessions')->insert($session)) throw new RuntimeException('Focus session could not be saved.');
                $session['id'] = (int) $db->insertID();
                $this->audit($identity, $session['id'], 'focus.started');
            } elseif ($id !== null) {
                if (!$session) throw new DomainException('Focus session not found.', 404);
                if ($session['status'] !== 'active' && $session['status'] !== $action) throw new DomainException('This focus session has already ended.', 409);
                if ($session['status'] === 'active') {
                    if ($action === 'completed' && $now < $session['ends_at']) throw new DomainException('The focus timer is still running.', 409);
                    $session = array_replace($session, ['status' => $action, 'active_slot' => null, 'finished_at' => $now]);
                    if (!$db->table('focus_sessions')->where('id', $id)->update(array_intersect_key($session, array_flip(['status', 'active_slot', 'finished_at'])))) throw new RuntimeException('Focus session could not be saved.');
                    $this->audit($identity, $id, 'focus.' . $action);
                }
            }
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('Focus session could not be saved.');
            return ['data' => array_intersect_key($session, array_flip(['id', 'status', 'started_at', 'ends_at', 'finished_at'])), 'server_time' => $now];
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function audit(array $identity, int $id, string $action): void
    {
        if (!db_connect()->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
            'entity_type' => 'focus_session', 'entity_id' => $id, 'action' => $action, 'created_at' => gmdate('Y-m-d H:i:s')])) {
            throw new RuntimeException('Focus session could not be saved.');
        }
    }
}
