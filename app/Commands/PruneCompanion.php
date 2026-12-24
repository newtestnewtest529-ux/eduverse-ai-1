<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};
final class PruneCompanion extends BaseCommand
{
    protected $group='Learning';
    protected $name='ai:prune';
    protected $description='Erase expired AI study content for one explicitly selected workspace, retaining usage receipts.';
    protected $usage='ai:prune <workspace-slug>';
    public function run(array $params) {
        if(count($params)!==1||!preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/',$params[0])){CLI::error($this->usage);return EXIT_ERROR;}
        $days=filter_var(env('EDUVERSE_AI_RETENTION_DAYS',30),FILTER_VALIDATE_INT,['options'=>['min_range'=>7,'max_range'=>365]]);
        if($days===false){CLI::error('AI retention must be 7–365 days. No content was erased.');return EXIT_ERROR;}
        $db=db_connect();$tenant=$db->table('tenants')->select('id')->where('slug',$params[0])->get()->getRowArray();if(!$tenant){CLI::error('Workspace not found.');return EXIT_ERROR;}
        $db->table('companion_turns')->where('tenant_id',$tenant['id'])->where('status !=','deleted')->where('created_at <',gmdate('Y-m-d H:i:s',time()-$days*86400))->limit(1000)->update(['question'=>'','attempt'=>'','answer_json'=>null,'selected_choice'=>null,'practice_key'=>null,'status'=>'deleted','updated_at'=>gmdate('Y-m-d H:i:s')]);
        CLI::write($db->affectedRows().' expired study records cleared. Run again if 1000 were cleared. Shared teacher conversations are unchanged.','green');return EXIT_SUCCESS;
    }
}
