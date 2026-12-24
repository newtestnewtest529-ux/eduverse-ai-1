<?php
namespace App\Services;
use DomainException;

/** Provider-specific transport only; lesson validation and access stay centralized. */
final class AiProvider
{
    public const NAMES=['openai','groq','openrouter','ollama'];
    public static function model(string $model): bool {return (bool)preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,99}\z/',$model);}
    public static function allowed(string $name): bool {return in_array($name,self::NAMES,true)&&in_array($name,explode(',',(string)LearningCompanion::setting('EDUVERSE_AI_PROVIDERS','openai,groq,openrouter,ollama')),true);}
    public static function free(string $name,string $model): bool {return ($name==='ollama'&&!preg_match('/(?:[:\/-]cloud)(?:$|[:\/-])/i',$model))||($name==='openrouter'&&str_ends_with($model,':free'));}
    public static function base(string $name): string {
        if(!self::allowed($name))throw new DomainException('This AI provider is not enabled by the deployment administrator.',403);
        if(ENVIRONMENT==='testing'&&LearningCompanion::setting('EDUVERSE_AI_TEST_ENDPOINT'))return preg_replace('#/responses$#','',(string)LearningCompanion::setting('EDUVERSE_AI_TEST_ENDPOINT'));
        if($name==='ollama'&&SharedHosting::limited())throw new DomainException('Local Ollama is unavailable on this shared-hosting test. Choose a hosted provider.',503);
        if($name==='ollama'){
            // Only deployment configuration can choose a private endpoint, never API callers.
            $url=rtrim((string)LearningCompanion::setting('EDUVERSE_AI_OLLAMA_URL',''),' /');
            if(!preg_match('#\Ahttps?://[a-zA-Z0-9.\[\]:-]+(?::[0-9]+)?\z#',$url))throw new DomainException('The deployment administrator must configure a trusted local Ollama URL.',503);
            return $url;
        }
        return ['openai'=>'https://api.openai.com/v1','groq'=>'https://api.groq.com/openai/v1','openrouter'=>'https://openrouter.ai/api/v1'][$name];
    }
    public static function http(string $url,string $key,?array $body=null,int $timeout=10): array {
        $headers="Content-Type: application/json\r\nAccept: application/json\r\nUser-Agent: EduVerse-AI/1.0\r\n";if($key!=='')$headers.="Authorization: Bearer ".$key."\r\n";
        $ctx=stream_context_create(['http'=>['method'=>$body===null?'GET':'POST','header'=>$headers,'content'=>$body===null?'':json_encode($body,JSON_THROW_ON_ERROR),'timeout'=>$timeout,'ignore_errors'=>true,'follow_location'=>0],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $deadline=microtime(true)+$timeout;
        $stream=@fopen($url,'rb',false,$ctx);if(!$stream)throw new DomainException('AI connection failed. Your teacher and lesson material are still available.',503);
        $raw='';$expired=false;
        while(!feof($stream)&&strlen($raw)<=150000){$remaining=$deadline-microtime(true);if($remaining<=0){$expired=true;break;}stream_set_timeout($stream,(int)$remaining,(int)(($remaining-(int)$remaining)*1000000));$chunk=fread($stream,min(8192,150001-strlen($raw)));if($chunk===false){$expired=true;break;}$raw.=$chunk;$readMeta=stream_get_meta_data($stream);if($readMeta['timed_out']??false){$expired=true;break;}}
        $meta=stream_get_meta_data($stream);fclose($stream);$status=0;
        foreach($meta['wrapper_data']??[] as $h)if(preg_match('#^HTTP/\S+ (\d+)#',$h,$m))$status=(int)$m[1];
        if($status===429||$status>=500||$status===408||$expired||($meta['timed_out']??false))throw new DomainException('AI provider is temporarily unavailable. Please try again later.',503);
        if($status===401)throw new DomainException('AI provider rejected the API key (HTTP 401). Replace the saved key and check the connection again.',502);
        if($status===403)throw new DomainException('AI provider denied access (HTTP 403). Check account permissions, regional availability and server network access.',502);
        if($status===404)throw new DomainException('AI provider could not find the selected model or endpoint (HTTP 404). Check the model ID.',502);
        if($status===402)throw new DomainException('AI provider requires account credits or billing access (HTTP 402). No other account was charged.',502);
        if($status!==200)throw new DomainException('AI provider rejected the request. An administrator should check the key, model and account.',502);
        $json=json_decode($raw,true);if(strlen($raw)>150000||!is_array($json))throw new DomainException('AI returned an invalid response.',503);return $json;
    }
    public static function check(array $p): void {
        $name=$p['provider']??'openai';$base=self::base($name);
        if($name==='ollama'){$r=self::http($base.'/api/show','',['model'=>$p['model']]);if(isset($r['remote_model'])||isset($r['remote_host']))throw new DomainException('Only locally installed Ollama models are supported. Disable cloud features on the Ollama server.',503);if(!isset($r['details']))throw new DomainException('Ollama did not confirm this installed model.',503);return;}
        $r=self::http($base.'/models'.($name==='openai'?'/'.rawurlencode($p['model']):''),$p['key']);
        $ids=$name==='openai'?[$r['id']??null]:array_column($r['data']??[],'id');if(!in_array($p['model'],$ids,true))throw new DomainException('This key cannot access the selected model.',503);
    }
    public static function response(array $p,array $payload): array {
        $name=$p['provider']??'openai';$base=self::base($name);
        if($name==='openai'){$r=self::http($base.'/responses',$p['key'],$payload,12);if(($r['incomplete_details']['reason']??'')==='content_filter')throw new DomainException('The AI provider declined this request. Ask your teacher for help.',422);return $r;}
        $messages=[['role'=>'system','content'=>$payload['instructions'].' Return only a JSON object matching this schema: '.json_encode($payload['text']['format']['schema'])],['role'=>'user','content'=>$payload['input']]];
        if($name==='ollama'){
            $r=self::http($base.'/api/chat','',['model'=>$p['model'],'messages'=>$messages,'stream'=>false,'format'=>$payload['text']['format']['schema'],'options'=>['num_predict'=>1800]],12);
            if(($r['done']??false)!==true||($r['done_reason']??'stop')!=='stop')throw new DomainException('AI did not finish the answer.',503);
            $text=$r['message']['content']??'';$usage=['input_tokens'=>$r['prompt_eval_count']??0,'output_tokens'=>$r['eval_count']??0];
        }else{
            $body=['model'=>$p['model'],'messages'=>$messages,'max_tokens'=>1800,'stream'=>false,'response_format'=>['type'=>'json_object']];
            if($name==='openrouter')$body['provider']=['allow_fallbacks'=>false,'data_collection'=>'deny'];
            $r=self::http($base.'/chat/completions',$p['key'],$body,12);$choice=$r['choices'][0]??[];
            if(!empty($choice['message']['refusal'])||($choice['finish_reason']??'')==='content_filter')throw new DomainException('The AI provider declined this request. Ask your teacher for help.',422);
            if(($choice['finish_reason']??'')!=='stop')throw new DomainException('AI did not finish the answer.',503);
            $text=$choice['message']['content']??'';$usage=['input_tokens'=>$r['usage']['prompt_tokens']??0,'output_tokens'=>$r['usage']['completion_tokens']??0];
        }
        return ['status'=>'completed','model'=>$p['model'],'usage'=>$usage,'output'=>[['content'=>[['type'=>'output_text','text'=>$text]]]]];
    }
}

