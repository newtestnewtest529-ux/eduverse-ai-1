<?php
namespace App\Services;
use DomainException;
final class LearnerCreation {
 public static function calendar(array $i):array{$zone=new \DateTimeZone(InstitutionProfile::scheduleTimezone(db_connect(),$i['tenant_id']));return ['today'=>(new \DateTimeImmutable('now',$zone))->format('Y-m-d'),'timezone'=>$zone->getName()];}
 public static function create(array $i,array $data):array {
  $keys=['request_key','display_name','email','student_number','password','date_of_birth','custom_forms'];if(array_diff(array_keys($data),$keys)||array_diff($keys,array_keys($data)))throw new DomainException('Use the required learner creation fields only.',400);
  $key=LearningDelivery::key($data['request_key']);
  foreach(['display_name'=>180,'email'=>254,'student_number'=>60] as $field=>$max){if(!is_string($data[$field])||trim($data[$field])===''||mb_strlen(trim($data[$field]))>$max||preg_match('/[\x00-\x1F\x7F]/u',$data[$field]))throw new DomainException('Enter a valid learner name, email and learner number.',400);$data[$field]=trim($data[$field]);}
  $data['email']=strtolower($data['email']);if(mb_strlen($data['display_name'])<2||!filter_var($data['email'],FILTER_VALIDATE_EMAIL))throw new DomainException('Use a valid email and a name of at least two characters.',400);
  if(!is_string($data['password'])||mb_strlen($data['password'])<12||strlen($data['password'])>72||str_contains($data['password'],"\0"))throw new DomainException('Use a password of at least 12 characters and no more than 72 UTF-8 bytes.',400);
  $dob=$data['date_of_birth'];if($dob!==null){if(!is_string($dob)||!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D',$dob))throw new DomainException('Use a real birth date or leave it blank.',400);$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$dob);if(!$date||$date->format('Y-m-d')!==$dob||$dob>self::calendar($i)['today'])throw new DomainException('Birth date must be on or before the institution date.',400);}
  if(!is_array($data['custom_forms']))throw new DomainException('Use the current learner supplemental forms.',400);
  $db=db_connect();if(!$db->transBegin())throw new DomainException('Learner creation is unavailable.',503);$done=false;
  try{
   $db->query('INSERT INTO learner_creation_locks(tenant_id) VALUES(?) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)',[$i['tenant_id']]);
   $where=['tenant_id'=>$i['tenant_id'],'actor_user_id'=>$i['user_id'],'request_key'=>$key];$receipt=$db->table('learner_creation_receipts')->where($where)->get()->getRowArray();
   $canonical=function($value)use(&$canonical){if(!is_array($value))return $value;if(!array_is_list($value))ksort($value);return array_map($canonical,$value);};
   // Match the existing admission workflow: slow salted verifier, never a reusable password/request digest.
   $fingerprint=hash('sha256',json_encode($canonical($data),JSON_THROW_ON_ERROR));
   if($receipt){if(!password_verify($fingerprint,$receipt['request_verifier']))throw new DomainException('This request key was already used with different learner details.',409);if(!$receipt['student_id']||!$receipt['created_user_id'])throw new DomainException('This creation was removed. It cannot be recreated by retrying.',410);$result=['id'=>(int)$receipt['student_id'],'user_id'=>(int)$receipt['created_user_id']];}
   else{
    $result=(new StudentProvisioner($db))->create($i['tenant_id'],$data);DynamicForms::capture($i,'learner',$result['id'],$data['custom_forms']);
    $db->table('learner_creation_receipts')->insert($where+['student_id'=>$result['id'],'created_user_id'=>$result['user_id'],'request_verifier'=>password_hash($fingerprint,PASSWORD_DEFAULT),'created_at'=>gmdate('Y-m-d H:i:s')]);
    $db->table('audit_logs')->insert(['tenant_id'=>$i['tenant_id'],'actor_user_id'=>$i['user_id'],'action'=>'people.learner_created','entity_type'=>'student_profile','entity_id'=>$result['id'],'created_at'=>gmdate('Y-m-d H:i:s')]);
   }
   $done=$db->transStatus()&&$db->transCommit();if(!$done)throw new DomainException('Learner creation could not be completed.',503);return $result;
  }catch(\RuntimeException $e){if((int)$e->getCode()===1062)throw new DomainException('Learner email or number already exists. Check the directory before creating another account.',409);throw $e;}
  finally{if(!$done)$db->transRollback();}
 }
}
