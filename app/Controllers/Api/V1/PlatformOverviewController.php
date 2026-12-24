<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\InstitutionProfile;
use App\Services\ModuleAccess;
use CodeIgniter\RESTful\ResourceController;

final class PlatformOverviewController extends ResourceController
{
    protected $format = 'json';

    private function operator(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return $identity && AuthService::isPlatformOperator($identity) ? $identity : null;
    }

    private function counts(?int $tenant = null, string $usage = 'all'): array
    {
        $result = [];
        foreach (['workspaces' => 'tenants', 'users' => 'users', 'learners' => 'student_profiles', 'staff' => 'staff_profiles', 'groups' => 'sections', 'courses' => 'courses', 'applications' => 'admission_applications', 'invoices' => 'fee_invoices'] as $label => $table) {
            $query = db_connect()->table($table);
            if ($tenant !== null) $query->where($table === 'tenants' ? 'id' : 'tenant_id', $tenant);
            if($tenant===null&&$usage!=='all'){if($table==='tenants')$query->where('usage_classification',$usage);else $query->join('tenants classification','classification.id='.$table.'.tenant_id')->where('classification.usage_classification',$usage);}
            $result[$label] = $query->countAllResults();
        }
        return $result;
    }

    private function balances(?int $tenant = null, string $usage = 'all'): array
    {
        return db_connect()->query("SELECT i.currency,COUNT(*) AS invoices,CAST(SUM(GREATEST(t.total-COALESCE(p.paid,0),0)) AS CHAR) AS balance
            FROM fee_invoices i JOIN (SELECT tenant_id,invoice_id,SUM(amount) AS total FROM fee_invoice_items GROUP BY tenant_id,invoice_id) t ON t.invoice_id=i.id AND t.tenant_id=i.tenant_id
            LEFT JOIN (SELECT tenant_id,invoice_id,currency,SUM(amount) AS paid FROM fee_payments WHERE status='paid' GROUP BY tenant_id,invoice_id,currency) p ON p.invoice_id=i.id AND p.tenant_id=i.tenant_id AND p.currency=i.currency
            WHERE i.status<>'void' AND t.total>COALESCE(p.paid,0)" . ($tenant === null ? ($usage==='all'?'':' AND i.tenant_id IN (SELECT id FROM tenants WHERE usage_classification=?)') : ' AND i.tenant_id=?') . ' GROUP BY i.currency ORDER BY i.currency', $tenant === null ? ($usage==='all'?[]:[$usage]) : [$tenant])->getResultArray();
    }

    private function audit(array $identity, int $tenant, string $action): bool
    {
        return (bool) db_connect()->table('audit_logs')->insert(['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'action' => $action, 'entity_type' => 'tenant', 'entity_id' => $tenant, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    public function index()
    {
        $identity = $this->operator();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $usage=$this->request->getGet('usage')??'all';if(!in_array($usage,['all','production','test','demo','unclassified'],true))return $this->fail('Choose a valid classification.',400);
        $done=false;$db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');if(!$db->transBegin())return $this->failServerError('Platform snapshot unavailable.');
        try{
            $types=$db->table('tenants')->select('tenant_type')->selectCount('id','total');$statuses=$db->table('tenants')->select('access_status')->selectCount('id','total');
            if($usage!=='all'){$types->where('usage_classification',$usage);$statuses->where('usage_classification',$usage);}
            $result=['counts'=>$this->counts(null,$usage),'by_type'=>$types->groupBy('tenant_type')->get()->getResultArray(),'by_status'=>$statuses->groupBy('access_status')->get()->getResultArray(),'balances'=>$this->balances(null,$usage),'generated_at'=>gmdate(DATE_RFC3339),'scope'=>['usage'=>$usage,'search_affects_totals'=>false]];
            $where=$usage==='all'?'':' WHERE t.usage_classification=?';$params=$usage==='all'?[]:[$usage];
            $totals=$db->query("SELECT COUNT(*) AS total,SUM(t.access_status='active') AS active,SUM(t.access_status='suspended') AS suspended,SUM(t.usage_classification IN ('test','demo')) AS test_demo,SUM(t.usage_classification='unclassified') AS unclassified,SUM(s.plan IN ('growth','enterprise') AND (s.expires_at IS NULL OR s.expires_at>UTC_TIMESTAMP())) AS paid_plan FROM tenants t LEFT JOIN tenant_module_access s ON s.tenant_id=t.id".$where,$params)->getRowArray();
            foreach($totals as &$value)$value=(int)$value;unset($value);
            $activity=$db->query("SELECT COUNT(DISTINCT u.id) AS users_30d,COUNT(DISTINCT u.tenant_id) AS workspaces_30d FROM user_sessions s JOIN users u ON u.id=s.user_id JOIN tenants t ON t.id=u.tenant_id WHERE s.last_seen_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 30 DAY)".($usage==='all'?'':' AND t.usage_classification=?'),$params)->getRowArray();
            $result['workspace_metrics']=$totals+['users_30d'=>(int)$activity['users_30d'],'workspaces_30d'=>(int)$activity['workspaces_30d'],'payment_verified_institutions'=>null];
            if(!$this->audit($identity,$identity['tenant_id'],'platform.overview_read'))return $this->failServerError('The platform view could not be audited.');$done=$db->transStatus()&&$db->transCommit();if(!$done)return $this->failServerError('Platform snapshot failed.');return $this->respond($result);
        }finally{if(!$done)$db->transRollback();}

    }

    public function workspace($id)
    {
        $identity = $this->operator();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $section = $this->request->getGet('section') ?? 'all';
        if (!in_array($section, ['all', 'summary', 'members', 'learning'], true)) return $this->fail('Choose a valid workspace overview section.', 400);
        $tenant = $db->table('tenants')->select('id,name,slug,tenant_type,access_status,calendar_access,created_at,usage_classification,classification_revision')->where('id', $id)->get()->getRowArray();
        if (!$tenant) return $this->failNotFound('Workspace not found.');
        $id = (int) $tenant['id'];
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $result = ['workspace' => $tenant, 'generated_at' => gmdate(DATE_RFC3339)];
        if (in_array($section, ['all', 'summary'], true)) {
            $result += ['profile' => InstitutionProfile::read($db, $id), 'counts' => $this->counts($id), 'subscription' => ModuleAccess::describe($id), 'balances' => $this->balances($id)];
        }
        if (in_array($section, ['all', 'members'], true)) {
            $members = $db->table('users u')->select('u.id,u.display_name,u.email,u.status,m.role')->join('tenant_memberships m', 'm.user_id=u.id AND m.tenant_id=u.tenant_id')->where('u.tenant_id', $id);
            $total = (clone $members)->countAllResults();
            $result += ['members' => $members->orderBy('u.id')->limit(25, ($page - 1) * 25)->get()->getResultArray(), 'member_pagination' => ['page' => $page, 'per_page' => 25, 'total' => $total]];
        }
        if (in_array($section, ['all', 'learning'], true)) {
            $result += ['groups' => $db->table('sections s')->select('s.id,s.name,s.capacity,c.name AS program')->join('classes c', 'c.id=s.class_id AND c.tenant_id=s.tenant_id')->where('s.tenant_id', $id)->orderBy('s.id', 'DESC')->get(10)->getResultArray(),
                'courses' => $db->table('courses')->select('id,title,status')->where('tenant_id', $id)->orderBy('id', 'DESC')->get(10)->getResultArray()];
        }
        if (!$this->audit($identity, $id, 'platform.workspace_overview_read')) return $this->failServerError('The workspace view could not be audited.');
        return $this->respond($result);
    }
}
