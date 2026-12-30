<?php
declare(strict_types=1);
namespace App\Commands;

use App\Services\CentralWorkforce;
use CodeIgniter\CLI\{BaseCommand,CLI};

final class LinkCentralWorkforce extends BaseCommand
{
    protected $group = 'AI';
    protected $name = 'workforce:central';
    protected $description = 'Link, inspect or pause an institution in the independent AI Workforce control plane.';
    protected $usage = 'workforce:central <status|link|pause> <tenant-slug> [central-workspace-id]';

    public function run(array $params)
    {
        [$action,$slug,$workspace] = array_pad($params,3,null);
        if (!in_array($action,['link','status','pause'],true) || !is_string($slug) ||
            count($params) !== ($action==='link'?3:2) ||
            ($action==='link' && (!is_string($workspace) || !CentralWorkforce::workspaceId($workspace)))) {
            CLI::error($this->usage);
            return EXIT_ERROR;
        }
        try {
            $db = db_connect();
            $tenant = $db->table('tenants')->select('id')->where('slug',strtolower($slug))->get()->getRowArray();
            if (!$tenant) { CLI::error('Institution not found.'); return EXIT_ERROR; }
            $id = (int)$tenant['id'];
            $existing = CentralWorkforce::linkRow($id);
            CLI::write('Institution ID: '.$id.'; server secret variable: '.CentralWorkforce::tokenVariable($id));
            if ($action === 'status') {
                CLI::write('Enforcement: '.(CentralWorkforce::enabled()?'enabled':'off'));
                CLI::write($existing?'Workspace: '.$existing['workspace_id'].'; '.$existing['status']:'Not linked.');
                if ($existing && $existing['status']==='active') {
                    $policy=CentralWorkforce::inspect($id,$existing['workspace_id']);
                    CLI::write('Central access verified; remaining today: '.$policy['remaining_today']);
                }
                return EXIT_SUCCESS;
            }
            if ($action === 'pause') {
                if (!$existing) { CLI::error('Institution is not linked.'); return EXIT_ERROR; }
                if (!$db->table('ai_workforce_central_links')->where('tenant_id',$id)
                    ->update(['status'=>'paused','updated_at'=>gmdate('Y-m-d H:i:s')])) return EXIT_ERROR;
                CLI::write('Central link paused. When enforcement is enabled, new AI requests are denied.');
                return EXIT_SUCCESS;
            }
            CentralWorkforce::inspect($id,$workspace);
            if ($existing && $existing['workspace_id'] !== $workspace) {
                CLI::error('Existing workspace differs. Do not replace its identity without a migration review.');
                return EXIT_ERROR;
            }
            $row=['status'=>'active','updated_at'=>gmdate('Y-m-d H:i:s')];
            $saved=$existing?$db->table('ai_workforce_central_links')->where('tenant_id',$id)->update($row)
                :$db->table('ai_workforce_central_links')->insert(['tenant_id'=>$id,'workspace_id'=>$workspace]+$row);
            if (!$saved) return EXIT_ERROR;
            CLI::write('Workspace linked and policy verified. Global enforcement remains '.(CentralWorkforce::enabled()?'enabled':'off').'.');
            return EXIT_SUCCESS;
        } catch (\Throwable) {
            CLI::error('Central link operation failed. Check the tenant, migration, scoped token, HTTPS origin and central grant. No secrets were displayed.');
            return EXIT_ERROR;
        }
    }
}
