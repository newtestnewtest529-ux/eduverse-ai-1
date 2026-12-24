<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\RESTful\ResourceController;

final class PlatformWorkspacesController extends ResourceController
{
    protected $format = 'json';

    public function showAccess($id)
    {
        if (!$this->operator()) return $this->failForbidden();
        $db = db_connect();
        $row = $db->table('tenants')->select('id,name,slug,access_status,calendar_access,access_revision')->where('id', $id)->get()->getRowArray();
        if (!$row) return $this->failNotFound('Workspace not found.');
        $row['access_revision'] = (int) $row['access_revision'];
        $row['can_suspend'] = !$db->table('platform_operators p')->join('users u','u.id=p.user_id')->where('u.tenant_id',$id)->countAllResults();
        return $this->respond($row);
    }

    public function index()
    {
        if (!$this->operator()) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $search = $this->request->getGet('search');
        $query = db_connect()->table('tenants')->select('id,name,slug,tenant_type,access_status,calendar_access,created_at,usage_classification,classification_revision');
        if (is_string($search) && trim($search) !== '') {
            $term = mb_substr(trim($search), 0, 100);
            $query->groupStart()->like('name', $term)->orLike('slug', $term)->groupEnd();
        }
        $usage=$this->request->getGet('usage')??'all';
        if(!in_array($usage,['all','production','test','demo','unclassified'],true))return $this->fail('Choose a valid workspace classification.',400);
        if($usage!=='all')$query->where('usage_classification',$usage);
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['total' => $total, 'page' => $page, 'per_page' => 25]]);
    }

    public function setClassification($id)
    {
        $identity=$this->operator();if(!$identity)return $this->failForbidden();
        try{$data=$this->request->getJSON(true);}catch(HTTPException){$data=null;}
        if(!is_array($data)||array_diff(array_keys($data),['usage_classification','revision','reason'])||!in_array($data['usage_classification']??null,['production','test','demo','unclassified'],true)||!is_int($data['revision']??null)||$data['revision']<1||!is_string($data['reason']??null)||trim($data['reason'])===''||mb_strlen($data['reason'])>500)return $this->fail('Choose a classification, current revision and reason up to 500 characters.',400);
        $db=db_connect();$done=false;if(!$db->transBegin())return $this->failServerError('Classification storage unavailable.');
        try{$row=$db->query('SELECT usage_classification,classification_revision FROM tenants WHERE id=? FOR UPDATE',[$id])->getRowArray();if(!$row)return $this->failNotFound('Workspace not found.');if(!$db->table('platform_operators')->where('user_id',$identity['user_id'])->countAllResults())return $this->failForbidden();if($row['usage_classification']===$data['usage_classification'])return $this->respond(['usage_classification'=>$row['usage_classification'],'revision'=>(int)$row['classification_revision']]);if($data['revision']!==(int)$row['classification_revision'])return $this->fail('Classification changed. Reload before saving.',409);$revision=(int)$row['classification_revision']+1;$db->table('tenants')->where('id',$id)->update(['usage_classification'=>$data['usage_classification'],'classification_revision'=>$revision]);$db->table('audit_logs')->insert(['tenant_id'=>$id,'actor_user_id'=>$identity['user_id'],'entity_type'=>'tenant','entity_id'=>$id,'action'=>'platform.workspace_classified','metadata'=>json_encode(['from'=>$row['usage_classification'],'to'=>$data['usage_classification'],'reason'=>trim($data['reason'])]),'created_at'=>gmdate('Y-m-d H:i:s')]);$done=$db->transStatus()&&$db->transCommit();if(!$done)return $this->failServerError('Classification save failed.');return $this->respond(['usage_classification'=>$data['usage_classification'],'revision'=>$revision]);}finally{if(!$done)$db->transRollback();}
    }

    public function setStatus($id)
    {
        return $this->changeAccess($id, 'access_status', ['active', 'suspended']);
    }

    public function setCalendarAccess($id)
    {
        return $this->changeAccess($id, 'calendar_access', ['enabled', 'disabled']);
    }

    private function changeAccess($id, string $field, array $choices)
    {
        $identity = $this->operator();
        if (!$identity) return $this->failForbidden();
        try {
            $data = $this->request->getJSON(true);
        } catch (HTTPException) {
            $data = null;
        }
        if (!is_array($data) || !is_string($data['reason'] ?? null)) {
            return $this->failValidationErrors(['reason' => 'Enter a reason for the status change.']);
        }
        $data['reason'] = trim($data['reason']);
        if (array_key_exists('expected_revision',$data) && (!is_int($data['expected_revision']) || $data['expected_revision'] < 1)) return $this->failValidationErrors(['expected_revision'=>'Use the current access revision.']);
        $status = $data[$field] ?? null;
        if (!in_array($status, $choices, true)) {
            return $this->failValidationErrors([$field => 'Choose a valid access setting.']);
        }
        if (!$this->validateData($data, ['reason' => 'required|max_length[500]'])) return $this->failValidationErrors($this->validator->getErrors());
        $calendar = $field === 'calendar_access';
        $suspending = !$calendar && $status === 'suspended';
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('Workspace status could not be changed.');
        $committed = false;
        try {
            $workspace = $db->query('SELECT id,access_status,calendar_access,access_revision FROM tenants WHERE id=? FOR UPDATE', [$id])->getRowArray();
            if (!$workspace) return $this->failNotFound('Workspace not found.');
            if (!$db->query('SELECT user_id FROM platform_operators WHERE user_id=? LOCK IN SHARE MODE', [$identity['user_id']])->getRowArray()) {
                return $this->failForbidden();
            }
            if (isset($data['expected_revision']) && $data['expected_revision'] !== (int)$workspace['access_revision']) return $this->fail('Workspace access changed. Reload before saving.',409);
            if ($workspace[$field] === $status) return $this->respond([$field => $status, 'access_revision'=>(int)$workspace['access_revision']]);
            if ($suspending && $db->table('platform_operators p')->join('users u', 'u.id=p.user_id')->where('u.tenant_id', $id)->countAllResults()) {
                return $this->fail('Revoke the workspace’s platform operator access before suspending it.', 409);
            }
            $now = gmdate('Y-m-d H:i:s');
            $revision = (int)$workspace['access_revision'] + 1;
            if (!$db->table('tenants')->where('id', $id)->update([$field => $status, 'access_revision'=>$revision, 'updated_at' => $now])) {
                return $this->failServerError('Workspace status could not be changed.');
            }
            if ($suspending && !$db->query('UPDATE user_sessions s JOIN users u ON u.id=s.user_id
                SET s.revoked_at=? WHERE u.tenant_id=? AND s.revoked_at IS NULL', [$now, $id])) {
                return $this->failServerError('Workspace sessions could not be revoked.');
            }
            if (($suspending || $status === 'disabled') && !$db->table('agenda_subscriptions')->where('tenant_id', $id)->delete()) {
                return $this->failServerError('Workspace calendar links could not be revoked.');
            }
            if (!$db->table('audit_logs')->insert([
                'tenant_id' => $id, 'actor_user_id' => $identity['user_id'],
                'action' => ($calendar ? 'platform.calendar_' : 'platform.workspace_') . $status,
                'entity_type' => 'tenant', 'entity_id' => $id, 'metadata' => json_encode(['reason' => $data['reason'], 'previous_status'=>$workspace[$field], 'revision'=>$revision], JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ])) return $this->failServerError('The workspace change could not be audited.');
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond([$field => $status, 'access_revision'=>$revision]) : $this->failServerError('Workspace status could not be changed.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function history($id)
    {
        if (!$this->operator()) return $this->failForbidden();
        $db = db_connect();
        if (!$db->table('tenants')->where('id', $id)->countAllResults()) return $this->failNotFound('Workspace not found.');
        $page = filter_var($this->request->getGet('page') ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
        if ($page === false) return $this->failValidationErrors(['page'=>'Use a valid history page.']);
        $query = $db->table('audit_logs a')->select('a.action,a.metadata,a.created_at,u.display_name AS actor')
            ->join('users u', 'u.id=a.actor_user_id', 'left')->where('a.tenant_id', $id)
            ->whereIn('a.action', ['platform.workspace_active', 'platform.workspace_suspended', 'platform.calendar_enabled', 'platform.calendar_disabled']);
        $total = $query->countAllResults(false);
        $events = $query->orderBy('a.id', 'DESC')->get(25,($page-1)*25)->getResultArray();
        return $this->respond(['data' => array_map(static fn (array $event): array => [
            'status' => substr($event['action'], strrpos($event['action'], '_') + 1),
            'kind' => str_starts_with($event['action'],'platform.calendar_') ? 'calendar' : 'workspace',
            'reason' => json_decode($event['metadata'] ?? '{}', true)['reason'] ?? '',
            'actor' => $event['actor'], 'created_at' => $event['created_at'],
        ], $events), 'meta'=>['page'=>$page,'per_page'=>25,'total'=>$total]]);
    }

    private function operator(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        if (!$identity || !AuthService::isPlatformOperator($identity)) return null;
        return $identity;
    }
}
