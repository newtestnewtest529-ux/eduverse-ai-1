<?php
namespace App\Services;
use DomainException;
final class MobileDesign {
 public const DESIGN = ['palette'=>'violet','density'=>'comfortable','text_size'=>'standard','layout'=>'focus'];
 public const POLICY = ['allow_customization'=>true,'palettes'=>['violet','ocean','forest','slate'],'layouts'=>['focus','overview'],'default_palette'=>'violet','default_layout'=>'focus'];
 public static function row(string $key): array {
  $row=db_connect()->table('mobile_design_settings')->where('scope_key',$key)->get()->getRowArray();
  $defaults=self::DESIGN;
  if(str_starts_with($key,'workspace:')){$p=self::row('platform')['settings'];$defaults['palette']=$p['default_palette'];$defaults['layout']=$p['default_layout'];$legacy=db_connect()->table('tenant_settings')->where(['tenant_id'=>(int)substr($key,10),'setting_key'=>'admin_theme'])->get()->getRowArray();if($legacy){$saved=json_decode($legacy['setting_value'],true);foreach(['palette','density','text_size'] as $field)if(isset($saved[$field]))$defaults[$field]=$saved[$field];}}
  return $row ? ['settings'=>json_decode($row['settings_json'],true,512,JSON_THROW_ON_ERROR),'previous'=>$row['previous_json']?json_decode($row['previous_json'],true,512,JSON_THROW_ON_ERROR):null,'revision'=>(int)$row['revision']] : ['settings'=>$key==='platform'?self::POLICY:$defaults,'previous'=>null,'revision'=>0];
 }
 public static function view(int $tenant): array {
  $policy=self::row('platform');$workspace=self::row('workspace:'.$tenant);$d=$workspace['settings'];$p=$policy['settings'];
  $paid=in_array(ModuleAccess::describe($tenant)['effective_plan'],['growth','enterprise','trial','legacy_all'],true);
  $effective=$d;
  if(!$p['allow_customization']||!in_array($d['palette'],$p['palettes'],true))$effective['palette']=$p['default_palette'];
  if(!$paid)$effective['palette']='violet';
  if(!$p['allow_customization']||!in_array($d['layout'],$p['layouts'],true))$effective['layout']=$p['default_layout'];
  return $workspace+['effective'=>$effective,'policy'=>$p,'policy_revision'=>$policy['revision'],'can_brand'=>$paid];
 }
 public static function validate(array $d,bool $platform): array {
  $defaults=$platform?self::POLICY:self::DESIGN;
  if(array_diff_key($d,$defaults)||array_diff_key($defaults,$d))throw new DomainException('Use the supported design fields.',400);
  if($platform){
   if(!is_bool($d['allow_customization']))throw new DomainException('Choose whether workspace customization is allowed.',400);
   foreach(['palettes'=>['violet','ocean','forest','slate'],'layouts'=>['focus','overview']] as $key=>$allowed){if(!is_array($d[$key])||count(array_filter($d[$key],'is_string'))!==count($d[$key])||!array_is_list($d[$key])||!count($d[$key])||count($d[$key])!==count(array_unique($d[$key],SORT_REGULAR))||array_diff($d[$key],$allowed))throw new DomainException('Choose at least one approved option for each group.',400);}
   if(!in_array($d['default_palette'],$d['palettes'],true)||!in_array($d['default_layout'],$d['layouts'],true))throw new DomainException('Defaults must be approved options.',400);
  }else{
   foreach(['palette'=>['violet','ocean','forest','slate'],'density'=>['comfortable','compact'],'text_size'=>['standard','large'],'layout'=>['focus','overview']] as $k=>$allowed)if(!in_array($d[$k],$allowed,true))throw new DomainException('Choose a supported design option.',400);
  }
  return $d;
 }
}
