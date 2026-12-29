<?php
namespace App\Services;

use DomainException;

/** Central offer catalogue. Only implemented capabilities may ever be enabled. */
final class AiWorkforce
{
    public const ADMISSIONS = 'admissions_assistant';
    public const COMPANION = 'ai_companion';
    public const MAX_PRICE_PAISE = 100000000;

    public static function definitions(): array
    {
        return [
            self::COMPANION=>['Learning companion','Lesson explanations, practice and teacher escalation.',true],
            self::ADMISSIONS=>['Admissions assistant','Institution-approved public FAQs and counsellor handoff; no model calls.',true],
            'study_planner'=>['Adaptive study planner','Personal revision plans based on demonstrated learning gaps.',false],
            'teacher_brief'=>['Teacher insight brief','A reviewed summary of concepts learners need help with.',false],
            'parent_digest'=>['Parent progress digest','Authorized progress summaries in a parent’s preferred language.',false],
            'voice_tutor'=>['Voice and photo help','Spoken questions and image-based learning assistance.',false],
            'support_assistant'=>['Customer support assistant','Approved support answers and human escalation.',false],
            'marketing_assistant'=>['Marketing assistant','Staff-approved content and campaigns.',false],
            'finance_assistant'=>['Finance assistant','Permissioned billing and receipt support.',false],
            'administration_assistant'=>['Administration assistant','Reviewed administrative workflows.',false],
        ];
    }

    public static function presentOffer(string $key, ?array $row): array
    {
        $definition=self::definitions()[$key]??null;
        if(!$definition)throw new DomainException('AI offer not found.',404);
        [$title,$description,$implemented]=$definition;
        // Missing database settings never activate an offer.
        $enabled=$implemented && (bool)($row['enabled']??false);
        return ['key'=>$key,'title'=>$title,'description'=>$description,
            'status'=>!$implemented?'planned':($enabled?'available':'paused'),
            'enabled'=>$enabled,'implemented'=>$implemented,
            'monthly_price_paise'=>isset($row['monthly_price_paise'])?(int)$row['monthly_price_paise']:null,
            'revision'=>(int)($row['revision']??0)];
    }

    public static function offer(string $key, bool $lock=false): array
    {
        if(!isset(self::definitions()[$key]))throw new DomainException('AI offer not found.',404);
        $row=db_connect()->query('SELECT * FROM ai_workforce_offers WHERE offer_key=?'.($lock?' FOR UPDATE':''),[$key])->getRowArray();
        return self::presentOffer($key,$row);
    }

    public static function catalogue(): array
    {
        $rows=array_column(db_connect()->table('ai_workforce_offers')->get()->getResultArray(),null,'offer_key');
        return array_map(fn($key)=>self::presentOffer($key,$rows[$key]??null),array_keys(self::definitions()));
    }

    public static function normalizeOffer(string $key, array $data): array
    {
        $definition=self::definitions()[$key]??null;
        if(!$definition)throw new DomainException('AI offer not found.',404);
        $price=$data['monthly_price_paise']??null;
        if(array_diff(array_keys($data),['enabled','monthly_price_paise','revision']) ||
            !array_key_exists('monthly_price_paise',$data) || !is_bool($data['enabled']??null) ||
            !is_int($data['revision']??null) || $data['revision']<0 ||
            ($price!==null&&(!is_int($price)||$price<0||$price>self::MAX_PRICE_PAISE)) ||
            ($data['enabled']&&!$definition[2]))throw new DomainException('Choose a valid offer status and monthly INR price. Planned offers cannot be activated.',400);
        return ['enabled'=>$data['enabled'],'monthly_price_paise'=>$price,'revision'=>$data['revision']];
    }

    public static function presentGrant(?array $row, bool $offerEnabled, bool $eligible, string $now): array
    {
        $expires=$row['expires_at']??null;
        $expired=$expires!==null&&$expires<=$now;
        $enabled=(bool)($row['enabled']??false);
        return ['enabled'=>$enabled,'allowed'=>$enabled&&!$expired&&$offerEnabled&&$eligible,
            'offer_enabled'=>$offerEnabled,'eligible'=>$eligible,'expired'=>$expired,'expires_at'=>$expires,
            'reason'=>$row['reason']??'','revision'=>(int)($row['revision']??0)];
    }

    public static function admissionGrant(int $tenant): array
    {
        $db=db_connect();
        $row=$db->table('ai_workforce_workspace_offers')->where(['tenant_id'=>$tenant,'offer_key'=>self::ADMISSIONS])->get()->getRowArray();
        $active=$db->table('tenants')->where(['id'=>$tenant,'access_status'=>'active'])->countAllResults()===1;
        return self::presentGrant($row,self::offer(self::ADMISSIONS)['enabled'],
            $active&&ModuleAccess::enabled($tenant,'admissions'),gmdate('Y-m-d H:i:s'));
    }

    public static function normalizeGrant(array $data): array
    {
        $reason=$data['reason']??null;$expires=$data['expires_at']??null;
        if(array_diff(array_keys($data),['enabled','expires_at','reason','revision']) ||
            !is_bool($data['enabled']??null)||!is_int($data['revision']??null)||$data['revision']<0||
            !is_string($reason)||trim($reason)===''||mb_strlen($reason)>500)
            throw new DomainException('Set an access decision and a reason of up to 500 characters.',400);
        if($expires!==null){
            $date=is_string($expires)?\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$expires,new \DateTimeZone('UTC')):false;
            if(!$date||$date->format('Y-m-d\TH:i:s\Z')!==$expires||$date->getTimestamp()<=time()||$date->format('Y')>'2100')
                throw new DomainException('Choose a future UTC expiry or no expiry.',400);
            $expires=$date->format('Y-m-d H:i:s');
        }
        return ['enabled'=>$data['enabled'],'expires_at'=>$data['enabled']?$expires:null,'reason'=>trim($reason),'revision'=>$data['revision']];
    }

    /** Call within the platform operator's transaction. Seeded row is locked before revision check. */
    public static function saveOffer(array $identity,string $key,array $data): array
    {
        $next=self::normalizeOffer($key,$data);$old=self::offer($key,true);
        if(!$old['revision'])throw new DomainException('Offer catalogue must be initialized by a database migration.',503);
        if($next['revision']!==$old['revision'])throw new DomainException('Offer changed. Refresh before saving.',409);
        $db=db_connect();$db->table('ai_workforce_offers')->where('offer_key',$key)->update([
            'enabled'=>(int)$next['enabled'],'monthly_price_paise'=>$next['monthly_price_paise'],
            'revision'=>$old['revision']+1,'updated_by'=>$identity['user_id'],'updated_at'=>gmdate('Y-m-d H:i:s')]);
        self::audit($identity,$identity['tenant_id'],'ai_workforce_offer_changed',['offer'=>$key,'enabled'=>$next['enabled'],'monthly_price_paise'=>$next['monthly_price_paise'],'revision'=>$old['revision']+1]);
        return self::offer($key);
    }

    /** Target tenant lock serializes first grants, and revisions prevent lost updates. */
    public static function saveAdmissionGrant(array $identity,int $tenant,array $data): array
    {
        $next=self::normalizeGrant($data);$db=db_connect();
        $workspace=$db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant])->getRowArray();
        if(!$workspace)throw new DomainException('Workspace not found.',404);
        $where=['tenant_id'=>$tenant,'offer_key'=>self::ADMISSIONS];
        $old=$db->table('ai_workforce_workspace_offers')->where($where)->get()->getRowArray();
        $revision=(int)($old['revision']??0);
        if($next['revision']!==$revision)throw new DomainException('Workspace offer changed. Refresh before saving.',409);
        $row=['enabled'=>(int)$next['enabled'],'expires_at'=>$next['expires_at'],'reason'=>$next['reason'],
            'revision'=>$revision+1,'updated_by'=>$identity['user_id'],'updated_at'=>gmdate('Y-m-d H:i:s')];
        if($old)$db->table('ai_workforce_workspace_offers')->where($where)->update($row);
        else $db->table('ai_workforce_workspace_offers')->insert($where+$row);
        self::audit($identity,$tenant,'ai_workforce_workspace_offer_changed',['offer'=>self::ADMISSIONS,'enabled'=>$next['enabled'],'expires_at'=>$next['expires_at'],'revision'=>$revision+1]);
        return self::admissionGrant($tenant);
    }

    private static function audit(array $identity,int $tenant,string $action,array $metadata): void
    {
        db_connect()->table('audit_logs')->insert(['tenant_id'=>$tenant,'actor_user_id'=>$identity['user_id'],
            'entity_type'=>'ai_workforce','entity_id'=>$tenant,'action'=>$action,
            'metadata'=>json_encode($metadata,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]);
    }
}
