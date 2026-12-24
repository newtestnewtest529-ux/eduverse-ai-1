<?php
namespace App\Controllers\Api\V1;
use App\Services\{AuthService,DailyStudyPlan,InstitutionProfile,LearningDelivery};
use CodeIgniter\RESTful\ResourceController;
use DomainException;
final class DailyStudyPlanController extends ResourceController
{
    protected $format='json';
    public function index() { return $this->run(false); }
    public function save() { return $this->run(true); }
    private function run(bool $write)
    {
        $db=db_connect(); $started=false; $committed=false;
        $this->response->setHeader('Cache-Control','no-store');
        try {
            $identity=(new AuthService())->authenticate($this->request);
            if (!$identity) throw new DomainException('Sign in to continue.',401);
            if ($identity['role']!=='student') throw new DomainException('Daily plans are private to the learner account.',403);
            if ($write) {
                if (strlen($this->request->getBody())>120000) throw new DomainException('Plan is too large.',413);
                try { $body=json_decode($this->request->getBody(),true,16,JSON_THROW_ON_ERROR); }
                catch (\JsonException) { throw new DomainException('Use valid JSON.',400); }
                if (!is_array($body) || count($body)!==2 || !array_key_exists('plan',$body) || !is_int($body['revision'] ?? null) || $body['revision']<0 || $body['revision']>=4294967295) throw new DomainException('Supply the current revision and plan.',400);
                $input=$body['plan'];
                if (is_array($input) && count($input)===3 && isset($input['daily_minutes'],$input['focus'],$input['tasks'])) $input=['daily_minutes'=>$input['daily_minutes'],'focus'=>$input['focus'],'tasks'=>$input['tasks']];
                $plan=DailyStudyPlan::validate($input);
                $started=$db->transBegin();
                if (!$started) throw new DomainException('Plan storage is unavailable.',503);
                LearningDelivery::lock($identity['tenant_id']);
            }
            $where=['tenant_id'=>$identity['tenant_id'],'user_id'=>$identity['user_id']];
            $row=$db->table('learner_study_plans')->where($where)->get()->getRowArray();
            $revision=$row ? (int)$row['revision'] : 0;
            $current=$row ? json_decode($row['document_json'],true,16,JSON_THROW_ON_ERROR) : ['daily_minutes'=>60,'focus'=>3,'tasks'=>[]];
            if ($write) {
                if ($body['revision']!==$revision && !($revision===$body['revision']+1 && $current===$plan)) throw new DomainException('Your plan changed on another device. Reload before making changes.',409);
                if ($body['revision']===$revision) {
                    $revision++;
                    if (!$db->table('learner_study_plans')->upsert($where+['document_json'=>json_encode($plan,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'revision'=>$revision,'updated_at'=>gmdate('Y-m-d H:i:s')])) throw new DomainException('Plan could not be saved.',503);
                    $current=$plan;
                }
                $committed=$db->transStatus() && $db->transCommit();
                if (!$committed) throw new DomainException('Plan could not be saved.',503);
            }
            $zone=InstitutionProfile::scheduleTimezone($db,$identity['tenant_id']);
            $today=(new \DateTimeImmutable('now',new \DateTimeZone($zone)))->format('Y-m-d');
            return $this->respond(['revision'=>$revision,'plan'=>$current,'meta'=>['today'=>$today,'timezone'=>$zone],'catch_up'=>DailyStudyPlan::catchUp($current,$today)]);
        } catch (DomainException $error) { return $this->fail($error->getMessage(),$error->getCode() ?: 400); }
        finally { if ($started && !$committed) $db->transRollback(); }
    }
}
