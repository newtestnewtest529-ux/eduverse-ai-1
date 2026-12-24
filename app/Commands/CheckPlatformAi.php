<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};
use App\Services\AiControl;

final class CheckPlatformAi extends BaseCommand
{
 protected $group='AI';
 protected $name='ai:check-platform';
 protected $description='Verify the saved platform AI connection without exposing credentials or sending learner data.';
 public function run(array $params)
 {
  $db=db_connect();$where=['scope'=>'platform','scope_id'=>0];$r=$db->table('ai_provider_settings')->where($where)->get()->getRowArray();
  if(!$r||$r['mode']!=='managed'||($r['provider']!=='ollama'&&!$r['key_cipher'])){CLI::error('Save an active platform provider first.');return EXIT_ERROR;}
  if($r['last_checked_at']&&strtotime($r['last_checked_at'].' UTC')>time()-20){CLI::error('Wait 20 seconds before checking again.');return EXIT_ERROR;}
  $db->table('ai_provider_settings')->where($where)->where('revision',$r['revision'])->update(['last_checked_at'=>gmdate('Y-m-d H:i:s'),'verified_at'=>null,'last_check_error'=>null]);
  try{
   AiControl::check($r['key_cipher']?AiControl::decrypt($r['key_cipher']):'',$r['model'],$r['provider'],$r['fallback_cipher']);
   $db->transStart();$current=$db->query("SELECT revision,mode FROM ai_provider_settings WHERE scope='platform' AND scope_id=0 FOR UPDATE")->getRowArray();
   if(!$current||(int)$current['revision']!==(int)$r['revision']||$current['mode']!=='managed'){$db->transRollback();CLI::error('Provider changed while checking. Check the new configuration.');return EXIT_ERROR;}
   $db->table('ai_provider_settings')->where($where)->update(['verified_at'=>gmdate('Y-m-d H:i:s')]);$db->transComplete();if(!$db->transStatus())throw new \RuntimeException();
   CLI::write('Connection verified: '.$r['provider'].' / '.$r['model'].'. No learner content was sent.');return EXIT_SUCCESS;
  }catch(\DomainException $e){$db->table('ai_provider_settings')->where($where)->where('revision',$r['revision'])->update(['last_check_error'=>mb_substr($e->getMessage(),0,500)]);CLI::error($e->getMessage());return EXIT_ERROR;}catch(\Throwable){CLI::error('Connection could not be verified. No credentials were displayed.');return EXIT_ERROR;}
 }
}
