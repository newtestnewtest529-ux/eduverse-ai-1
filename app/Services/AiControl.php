<?php
namespace App\Services;
use DomainException;
final class AiControl
{
    public static function storageReady(): bool { $key=base64_decode((string)LearningCompanion::setting('EDUVERSE_AI_CREDENTIAL_KEY',''),true);return is_string($key)&&strlen($key)===32; }
    private static function master(): string {if(!self::storageReady())throw new DomainException('Secure credential storage must be configured by the deployment administrator.',503);return base64_decode((string)LearningCompanion::setting('EDUVERSE_AI_CREDENTIAL_KEY'),true);}
    public static function encrypt(string $secret): string {$nonce=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',self::master(),OPENSSL_RAW_DATA,$nonce,$tag,'eduverse-ai-provider-v1');if($cipher===false)throw new DomainException('Credential encryption failed.',503);return base64_encode($nonce.$tag.$cipher);}
    public static function decrypt(string $value): string {$raw=base64_decode($value,true);if(!$raw||strlen($raw)<29)throw new DomainException('Stored provider credentials could not be opened. Replace the key.',503);$secret=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::master(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'eduverse-ai-provider-v1');if($secret===false)throw new DomainException('Stored provider credentials could not be opened. Contact the deployment administrator.',503);return $secret;}
    public static function grant(int $tenant,bool $lock=false): array {
        $r=db_connect()->query('SELECT * FROM ai_workspace_entitlements WHERE tenant_id=?'.($lock?' FOR UPDATE':''),[$tenant])->getRowArray();
        if(!$r){$slug=db_connect()->table('tenants')->select('slug')->where('id',$tenant)->get()->getRowArray()['slug']??'';$legacy=in_array($slug,array_filter(array_map('trim',explode(',',(string)LearningCompanion::setting('EDUVERSE_AI_ALLOWED_WORKSPACES','')))),true);$caps=LearningCompanion::limits();return ['tier'=>$legacy?'legacy':'disabled','effective_tier'=>$legacy?'legacy':'disabled','allowed'=>$legacy,'daily_limit'=>$legacy?$caps['workspace_daily']:0,'learner_limit'=>$legacy?$caps['learner_daily']:0,'allow_byok'=>false,'expires_at'=>null,'expired'=>false,'reason'=>'','revision'=>0];}
        $expired=$r['expires_at']!==null&&$r['expires_at']<=gmdate('Y-m-d H:i:s');$allowed=!$expired&&$r['tier']!=='disabled';return ['tier'=>$r['tier'],'effective_tier'=>$allowed?$r['tier']:'disabled','allowed'=>$allowed,'daily_limit'=>(int)$r['daily_limit'],'learner_limit'=>(int)$r['learner_limit'],'allow_byok'=>$allowed&&(bool)$r['allow_byok'],'expires_at'=>$r['expires_at'],'expired'=>$expired,'reason'=>$r['reason'],'revision'=>(int)$r['revision']];
    }
    public static function settings(string $scope,int $id): array {
        $r=db_connect()->table('ai_provider_settings')->where(['scope'=>$scope,'scope_id'=>$id])->get()->getRowArray();
        if(!$r){$env=$scope==='platform';$key=$env?(string)LearningCompanion::setting('EDUVERSE_AI_API_KEY',''):'';return ['scope'=>$scope,'provider'=>'openai','free_only'=>false,'fallback'=>null,'available_providers'=>self::available(),'mode'=>$env?'managed':'platform','model'=>$env?(string)LearningCompanion::setting('EDUVERSE_AI_MODEL',''):'','key_present'=>$key!=='','key_last4'=>$key!==''?substr($key,-4):null,'verified_at'=>null,'last_checked_at'=>null,'last_check_error'=>null,'updated_at'=>null,'revision'=>0,'storage_ready'=>self::storageReady(),'source'=>$env&&$key!==''?'server':'not_set'];}
        return ['scope'=>$scope,'provider'=>$r['provider'],'free_only'=>(bool)$r['free_only'],'fallback'=>self::fallbackPublic($r['fallback_cipher']),'available_providers'=>self::available(),'mode'=>$r['mode'],'model'=>$r['model'],'key_present'=>(bool)$r['key_cipher'],'key_last4'=>$r['key_last4'],'verified_at'=>$r['verified_at'],'last_checked_at'=>$r['last_checked_at'],'last_check_error'=>$r['last_check_error']??null,'updated_at'=>$r['updated_at'],'revision'=>(int)$r['revision'],'storage_ready'=>self::storageReady(),'source'=>'control_center'];
    }
    public static function resolve(int $tenant,bool $lock=false): array {
        $workspace=db_connect()->query("SELECT * FROM ai_provider_settings WHERE scope='workspace' AND scope_id=?".($lock?' FOR UPDATE':''),[$tenant])->getRowArray();$byok=$workspace&&$workspace['mode']==='byok';
        if($byok&&!self::grant($tenant)['allow_byok'])throw new DomainException('Your platform grant does not permit a workspace-owned AI key.',403);
        $scope=$byok?'workspace':'platform';$id=$byok?$tenant:0;$r=$byok?$workspace:db_connect()->query("SELECT * FROM ai_provider_settings WHERE scope='platform' AND scope_id=0".($lock?' FOR UPDATE':''))->getRowArray();
        if($r){if($r['mode']==='off'||($r['provider']!=='ollama'&&!$r['key_cipher'])||!$r['verified_at'])throw new DomainException('Save and check the selected provider connection before using AI.',503);$key=$r['key_cipher']?self::decrypt($r['key_cipher']):'';$model=$r['model'];$revision=(int)$r['revision'];}
        else{$key=(string)LearningCompanion::setting('EDUVERSE_AI_API_KEY','');$model=(string)LearningCompanion::setting('EDUVERSE_AI_MODEL','');$revision=0;}
        $name=$r['provider']??'openai';$free=(bool)($r['free_only']??false);$fallback=isset($r['fallback_cipher'])&&$r['fallback_cipher']?json_decode(self::decrypt($r['fallback_cipher']),true):null;
        if(($name!=='ollama'&&$key==='')||preg_match('/[\r\n]/',$key)||!AiProvider::model($model)||!AiProvider::allowed($name)||($free&&!AiProvider::free($name,$model)))throw new DomainException('The selected AI provider is not configured or permitted.',503);
        if($fallback&&(!AiProvider::allowed($fallback['provider'])||($free&&!AiProvider::free($fallback['provider'],$fallback['model']))))throw new DomainException('The fallback provider is no longer permitted.',503);
        return ['key'=>$key,'model'=>$model,'provider'=>$name,'free_only'=>$free,'fallback'=>$fallback,'billing_source'=>$byok?'workspace':'platform','version'=>hash('sha256',json_encode([$scope,$id,$revision,hash('sha256',$key),$model,$name,$free,$r['fallback_cipher']??null]))];
    }
    public static function save(array $identity,string $scope,int $id,array $d): array {
        $db=db_connect();$where=['scope'=>$scope,'scope_id'=>$id];$old=$db->table('ai_provider_settings')->where($where)->get()->getRowArray();$revision=$old?(int)$old['revision']:0;
        if(!is_int($d['revision']??null)||$d['revision']!==$revision)throw new DomainException('Provider settings changed. Refresh before saving.',409);
        $modes=$scope==='platform'?['managed','off']:['platform','byok'];if(!in_array($d['mode']??null,$modes,true)||!is_bool($d['clear_key']??null)||!is_string($d['model']??null)||($d['model']!==''&&!AiProvider::model($d['model'])))throw new DomainException('Choose a supported mode and a valid model ID.',400);
        if($scope==='workspace'&&$d['mode']==='byok'&&!self::grant($id)['allow_byok'])throw new DomainException('The platform owner must allow workspace-owned keys first.',403);
        $name=$d['provider']??($old['provider']??'openai');$free=$d['free_only']??(bool)($old['free_only']??false);
        if(!is_string($name)||!AiProvider::allowed($name)||!is_bool($free))throw new DomainException('Choose an enabled provider and a valid free-only setting.',400);
        if($free&&!AiProvider::free($name,$d['model']))throw new DomainException('Free-only mode permits local Ollama or explicit OpenRouter :free models only.',400);
        $key=$d['api_key']??'';if(!is_string($key)||strlen($key)>500||($key!==''&&(!preg_match('/\A[A-Za-z0-9_-]{16,500}\z/',$key))))throw new DomainException('Enter a valid provider key without spaces or line breaks.',400);
        if($key!==''&&$d['clear_key'])throw new DomainException('Replace or remove the key, not both.',400);
        if($scope==='workspace'&&$d['mode']==='platform'&&$key!=='')throw new DomainException('Select Your own key before entering a workspace key.',400);
        $cipher=($old&&$name===$old['provider'])?$old['key_cipher']:null;$last=$cipher?($old['key_last4']??null):null;if($name==='openai'&&!$old&&$scope==='platform'&&$d['mode']==='managed'&&$key===''&&!$d['clear_key']&&LearningCompanion::configured()){$existing=(string)LearningCompanion::setting('EDUVERSE_AI_API_KEY');$cipher=self::encrypt($existing);$last=substr($existing,-4);}if($key!==''){$cipher=self::encrypt($key);$last=substr($key,-4);}if($d['clear_key']){$cipher=null;$last=null;}if($name==='ollama'){$cipher=null;$last=null;}
        $usesKey=($scope==='platform'&&$d['mode']==='managed')||($scope==='workspace'&&$d['mode']==='byok');if($usesKey&&(($name!=='ollama'&&!$cipher)||$d['model']===''))throw new DomainException('Set a model and provider key for this mode.',400);
        $fallbackCipher=$old['fallback_cipher']??null;
        if(array_key_exists('fallback',$d)){
            $f=$d['fallback'];
            if($f===null)$fallbackCipher=null;
            else {
                if(!is_array($f)||array_diff(array_keys($f),['provider','model','api_key','data_sharing_approved'])||($f['data_sharing_approved']??false)!==true||!is_string($f['provider']??null)||!AiProvider::allowed($f['provider'])||!is_string($f['model']??null)||!AiProvider::model($f['model']))throw new DomainException('Choose a fallback model and explicitly approve its data sharing.',400);
                $prior=$fallbackCipher?json_decode(self::decrypt($fallbackCipher),true):null;$fk=$f['api_key']??'';
                if(!is_string($fk)||($fk!==''&&!preg_match('/\A[A-Za-z0-9_-]{16,500}\z/',$fk)))throw new DomainException('Enter a valid fallback key.',400);
                if($fk===''&&$prior&&$prior['provider']===$f['provider'])$fk=$prior['key'];
                if(($f['provider']!=='ollama'&&$fk==='')||($free&&!AiProvider::free($f['provider'],$f['model']))||($f['provider']===$name&&$f['model']===$d['model']))throw new DomainException('Fallback needs a different permitted model and its own key; free-only restrictions apply.',400);
                $fallbackCipher=self::encrypt(json_encode(['provider'=>$f['provider'],'model'=>$f['model'],'key'=>$fk],JSON_THROW_ON_ERROR));
            }
        }
        if($fallbackCipher&&$free){$f=json_decode(self::decrypt($fallbackCipher),true);if(!AiProvider::free($f['provider'],$f['model']))throw new DomainException('Remove the paid fallback before enabling free-only mode.',400);}
        $row=['last_check_error'=>null,'provider'=>$name,'free_only'=>$free?1:0,'fallback_cipher'=>$fallbackCipher,'mode'=>$d['mode'],'model'=>$d['model'],'key_cipher'=>$cipher,'key_last4'=>$last,'verified_at'=>null,'last_checked_at'=>$old['last_checked_at']??null,'revision'=>$revision+1,'updated_by'=>$identity['user_id'],'updated_at'=>gmdate('Y-m-d H:i:s')];
        if($old)$db->table('ai_provider_settings')->where($where)->update($row);else $db->table('ai_provider_settings')->insert($where+$row);LearningDelivery::audit($identity,$scope==='workspace'?$id:$identity['tenant_id'],'ai_provider_settings_changed');return self::settings($scope,$id);
    }
    public static function available(): array {return array_values(array_filter(AiProvider::NAMES,fn($n)=>AiProvider::allowed($n)));}
    private static function fallbackPublic(?string $cipher): ?array {if(!$cipher)return null;$f=json_decode(self::decrypt($cipher),true);return ['provider'=>$f['provider'],'model'=>$f['model'],'key_present'=>$f['key']!=='','key_last4'=>$f['key']!==''?substr($f['key'],-4):null,'data_sharing_approved'=>true];}
    public static function check(string $key,string $model,string $provider='openai',?string $fallbackCipher=null): void {
        try{AiProvider::check(['key'=>$key,'model'=>$model,'provider'=>$provider]);if($fallbackCipher)AiProvider::check(json_decode(self::decrypt($fallbackCipher),true));}catch(DomainException $e){throw new DomainException($e->getMessage(),503);}
    }
    public static function catalogue(): array {return [
        ['key'=>'ai_companion','title'=>'Learning companion','description'=>'Lesson explanations, practice and teacher escalation.','status'=>'available'],
        ['key'=>'study_planner','title'=>'Adaptive study planner','description'=>'Personal revision plans based on demonstrated learning gaps.','status'=>'planned'],
        ['key'=>'teacher_brief','title'=>'Teacher insight brief','description'=>'A reviewed summary of concepts learners need help with.','status'=>'planned'],
        ['key'=>'parent_digest','title'=>'Parent progress digest','description'=>'Authorized progress summaries in a parent’s preferred language.','status'=>'planned'],
        ['key'=>'voice_tutor','title'=>'Voice and photo help','description'=>'Spoken questions and image-based learning assistance.','status'=>'planned']];}
}
