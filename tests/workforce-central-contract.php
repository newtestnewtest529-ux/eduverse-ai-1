<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/CentralWorkforce.php';
use App\Services\CentralWorkforce as W;
function check(bool $ok): void {if(!$ok)throw new RuntimeException('Assertion failed');}
function denies(callable $f,int $code): void {
    try{$f();}catch(DomainException $e){check($e->getCode()===$code);return;}
    throw new RuntimeException('Unexpected authorization');
}
$id=str_repeat('a',32);$other=str_repeat('b',32);
$policy=['business_id'=>$id,'status'=>'active','offers'=>[['offer_key'=>'learning_companion','kind'=>'external','policy'=>['allowed'=>true,'remaining_today'=>10]]]];
check(W::verifyPolicy($policy,$id)['remaining_today']===10);
denies(fn()=>W::verifyPolicy($policy,$other),503);
$paused=$policy;$paused['status']='paused';denies(fn()=>W::verifyPolicy($paused,$id),403);
$exhausted=$policy;$exhausted['offers'][0]['policy']['remaining_today']=0;denies(fn()=>W::verifyPolicy($exhausted,$id),429);
$disabled=$policy;$disabled['offers'][0]['policy']['allowed']=false;denies(fn()=>W::verifyPolicy($disabled,$id),403);
check(W::verifyReservation(['allowed'=>true,'duplicate'=>false,'receipt_id'=>$other])===$other);
denies(fn()=>W::verifyReservation(['allowed'=>false,'duplicate'=>true,'receipt_id'=>$other]),409);
denies(fn()=>W::verifyReservation(['allowed'=>false,'duplicate'=>false]),429);
denies(fn()=>W::verifyReservation(['allowed'=>true,'duplicate'=>false,'receipt_id'=>'wrong']),503);
denies(fn()=>W::verifyReservation(['allowed'=>'true','duplicate'=>false,'receipt_id'=>$other]),503);
denies(fn()=>W::verifyReservation([]),503);
check(W::tokenVariable(123)==='EDUVERSE_WORKFORCE_TOKEN_123');
echo "Central Workforce response contract passed.\n";
