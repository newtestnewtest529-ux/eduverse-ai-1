<?php
// Pure validation tests. No HTTP, database, or real provider keys.
require __DIR__.'/../app/Services/LearningCompanion.php';
require __DIR__.'/../app/Services/AiWorkforceRazorpay.php';
require __DIR__.'/../app/Services/AiWorkforceTestBilling.php';
use App\Services\AiWorkforceRazorpay as Gateway;
use App\Services\AiWorkforceTestBilling as Billing;
function check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function rejects(callable $run,int $code): void {
    try{$run();}catch(DomainException $e){check($e->getCode()===$code,'Incorrect rejection status');return;}
    throw new RuntimeException('Invalid input accepted.');
}
// Isolated environment fixture; never read real keys or make provider requests.
function env(string $key,mixed $default=null): mixed {return $default;}
foreach(['TEST_ENABLED'=>'1','TEST_KEY_ID'=>'rzp_live_DISABLED','TEST_KEY_SECRET'=>'fixture-api-secret',
    'TEST_WEBHOOK_SECRET'=>'distinct-test-secret','TEST_ACCOUNT_ID'=>'acc_TEST'] as $name=>$value)
    putenv('EDUVERSE_WORKFORCE_RAZORPAY_'.$name.'='.$value);
check(!Gateway::ready(),'Live key accepted');
putenv('EDUVERSE_WORKFORCE_RAZORPAY_TEST_KEY_ID=rzp_test_FIXTURE');
check(Gateway::ready(),'Valid sandbox configuration rejected');
putenv('EDUVERSE_WORKFORCE_RAZORPAY_TEST_ENABLED=0');
check(!Gateway::ready(),'Disabled test mode accepted');
putenv('EDUVERSE_WORKFORCE_RAZORPAY_TEST_ENABLED=1');
$raw='{"event":"payment_link.paid","account_id":"acc_TEST"}';
$secret='distinct-test-secret';$signature=hash_hmac('sha256',$raw,$secret);
check(Gateway::signatureValid($raw,$signature,$secret),'Valid signature rejected');
check(!Gateway::signatureValid($raw.' ',$signature,$secret),'Modified raw body accepted');
check(!Gateway::signatureValid($raw,$signature,'wrong-secret'),'Wrong secret accepted');
check(!Gateway::signatureValid($raw,str_repeat('x',64),$secret),'Invalid signature accepted');
check(Gateway::authenticateEvent($raw,$signature,'evt_fixture')['account_id']==='acc_TEST','Valid signed event rejected');
rejects(fn()=>Gateway::authenticateEvent($raw,'bad','evt_fixture'),401);
$wrongAccount=str_replace('acc_TEST','acc_OTHER',$raw);
rejects(fn()=>Gateway::authenticateEvent($wrongAccount,hash_hmac('sha256',$wrongAccount,$secret),'evt_fixture'),403);
rejects(fn()=>Gateway::authenticateEvent($raw,$signature,''),400);
check(!Gateway::signatureValid($raw,hash_hmac('sha256',$raw,''),''),'Empty secret accepted');
$order=['id'=>1,'reference_id'=>'evw_'.str_repeat('a',32),'link_id'=>'plink_TEST123','amount_paise'=>49900,'payment_id'=>null];
$link=['id'=>'plink_TEST123','reference_id'=>$order['reference_id'],'amount'=>49900,'currency'=>'INR','accept_partial'=>false,
    'status'=>'paid','amount_paid'=>49900,'payments'=>[['payment_id'=>'pay_TEST123','amount'=>49900,'status'=>'captured']]];
$payment=['id'=>'pay_TEST123','status'=>'captured','captured'=>true,'amount'=>49900,'currency'=>'INR'];
check(Gateway::matchesPaid($order,$link,$payment)==='pay_TEST123','Valid payment rejected');
check(Gateway::capturedPaymentId($order,$link)==='pay_TEST123','Association rejected');
foreach(['id'=>'plink_OTHER','reference_id'=>'other','amount'=>1,'currency'=>'USD','accept_partial'=>true,'status'=>'created','amount_paid'=>100] as $key=>$value)
    rejects(fn()=>Gateway::matchesPaid($order,array_replace($link,[$key=>$value]),$payment),409);
foreach(['amount'=>1,'currency'=>'USD','status'=>'authorized','captured'=>false] as $key=>$value)
    rejects(fn()=>Gateway::matchesPaid($order,$link,array_replace($payment,[$key=>$value])),409);
rejects(fn()=>Gateway::matchesPaid(array_replace($order,['payment_id'=>'pay_OTHER']),$link,$payment),409);
rejects(fn()=>Gateway::capturedPaymentId($order,array_replace($link,['payments'=>[]])),409);
rejects(fn()=>Gateway::capturedPaymentId($order,array_replace($link,['payments'=>array_merge($link['payments'],$link['payments'])])),409);
check(Gateway::checkoutUrl('https://rzp.io/rzp/abc123')==='https://rzp.io/rzp/abc123','Valid URL rejected');
foreach(['http://rzp.io/i/abc','https://rzp.io.evil.test/a','https://rzp.io@evil.test/a','https://evil.test/rzp.io','javascript:alert(1)','https://rzp.io/../../evil'] as $bad)
    rejects(fn()=>Gateway::checkoutUrl($bad),409);
rejects(fn()=>Gateway::providerId('plink_../../secret','plink'),400);
$quote=['offer_key'=>'ai_companion','offer_revision'=>1,'request_key'=>'test-checkout-1'];
check(Billing::normalizeCheckout($quote)===$quote,'Valid quote rejected');
foreach(['amount_paise'=>1,'tenant_id'=>2,'currency'=>'USD','mode'=>'live'] as $key=>$value)
    rejects(fn()=>Billing::normalizeCheckout($quote+[$key=>$value]),400);
rejects(fn()=>Billing::normalizeCheckout(array_replace($quote,['offer_revision'=>'1'])),400);
rejects(fn()=>Billing::normalizeCheckout(array_replace($quote,['request_key'=>'bad!'])),400);
echo "AI Workforce test billing validation checks passed.\n";
