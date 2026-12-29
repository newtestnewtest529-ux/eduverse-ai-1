<?php
// Pure service checks (no database or external provider): php tests/ai-workforce.php
require __DIR__.'/../app/Services/AiWorkforce.php';
use App\Services\AiWorkforce as Workforce;
function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $run,int $code=400): void {
    try{$run();}catch(DomainException $e){check($e->getCode()===$code,'Incorrect rejection status');return;}
    throw new RuntimeException('Invalid input accepted');
}
$row=['enabled'=>1,'monthly_price_paise'=>499900,'revision'=>3];
check(Workforce::presentOffer(Workforce::COMPANION,$row)['status']==='available','Companion should remain available');
check(Workforce::presentOffer(Workforce::ADMISSIONS,null)['status']==='paused','Missing offer did not fail closed');
check(Workforce::presentOffer('finance_assistant',$row)['status']==='planned','Planned capability appeared available');
check(Workforce::normalizeOffer(Workforce::ADMISSIONS,['enabled'=>true,'monthly_price_paise'=>499900,'revision'=>3])['monthly_price_paise']===499900,'Price normalization failed');
foreach([-1,0.1,'49',100000001] as $price)rejects(fn()=>Workforce::normalizeOffer(Workforce::ADMISSIONS,['enabled'=>true,'monthly_price_paise'=>$price,'revision'=>3]));
rejects(fn()=>Workforce::normalizeOffer('marketing_assistant',['enabled'=>true,'monthly_price_paise'=>null,'revision'=>1]));
rejects(fn()=>Workforce::normalizeOffer('made_up',['enabled'=>false,'monthly_price_paise'=>null,'revision'=>0]),404);
$now='2026-12-29 12:00:00';$grant=['enabled'=>1,'expires_at'=>'2026-12-30 00:00:00','revision'=>3,'reason'=>'Pilot'];
check(!Workforce::presentGrant(null,true,true,$now)['allowed'],'Missing grant leaked access');
check(Workforce::presentGrant($grant,true,true,$now)['allowed'],'Valid active grant denied');
check(!Workforce::presentGrant($grant,false,true,$now)['allowed'],'Global pause bypassed');
check(!Workforce::presentGrant($grant,true,false,$now)['allowed'],'Module/workspace eligibility bypassed');
check(!Workforce::presentGrant($grant,true,true,'2026-12-30 00:00:00')['allowed'],'Expiry bypassed');
check(!Workforce::presentGrant(array_replace($grant,['enabled'=>0]),true,true,$now)['allowed'],'Revoked access granted');
rejects(fn()=>Workforce::normalizeGrant(['enabled'=>true,'expires_at'=>'2000-01-01T00:00:00Z','reason'=>'test','revision'=>1]));
rejects(fn()=>Workforce::normalizeGrant(['enabled'=>true,'reason'=>'','revision'=>1]));
check(Workforce::normalizeGrant(['enabled'=>false,'reason'=>'Revoke','revision'=>1])['expires_at']===null,'Revocation retained expiry');
echo "AI Workforce service checks passed.\n";
