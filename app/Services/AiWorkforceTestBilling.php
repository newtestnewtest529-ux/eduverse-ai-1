<?php
namespace App\Services;

use DomainException;

/** Isolated test ledger. No code path writes access grants or production financial records. */
final class AiWorkforceTestBilling
{
    private const ORDERS='ai_workforce_test_orders';
    private const EVENTS='ai_workforce_test_events';

    private static function now(): string {return gmdate('Y-m-d H:i:s');}

    private static function atomic(callable $work): mixed
    {
        $db=db_connect();$done=false;
        if(!$db->transBegin())throw new DomainException('Test billing storage is unavailable.',503);
        try{
            $result=$work($db);
            $done=$db->transStatus()&&$db->transCommit();
            if(!$done)throw new DomainException('Test billing could not be saved.',503);
            return $result;
        }finally{if(!$done)$db->transRollback();}
    }

    private static function order(int $id,bool $lock=false): array
    {
        $row=db_connect()->query('SELECT * FROM '.self::ORDERS.' WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->getRowArray();
        if(!$row)throw new DomainException('Test order not found.',404);
        return $row;
    }

    private static function present(array $row): array
    {
        return ['id'=>(int)$row['id'],'tenant_id'=>(int)$row['tenant_id'],
            'workspace'=>$row['workspace']??null,'offer_key'=>$row['offer_key'],'offer_revision'=>(int)$row['offer_revision'],
            'amount_paise'=>(int)$row['amount_paise'],'currency'=>'INR','reference_id'=>$row['reference_id'],
            'link_id'=>$row['link_id'],'payment_id'=>$row['payment_id'],'status'=>$row['status'],
            'checkout_url'=>$row['status']==='pending'&&AiWorkforceRazorpay::ready()?$row['checkout_url']:null,
            'created_at'=>$row['created_at'],'updated_at'=>$row['updated_at'],'paid_at'=>$row['paid_at'],'mode'=>'test'];
    }

    public static function normalizeCheckout(array $data): array
    {
        if(array_diff(array_keys($data),['offer_key','offer_revision','request_key'])
            ||!is_string($data['offer_key']??null)||!is_int($data['offer_revision']??null)||$data['offer_revision']<1
            ||!is_string($data['request_key']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,64}\z/',$data['request_key']))
            throw new DomainException('Select an available offer and a valid request key.',400);
        return $data;
    }

    private static function eligible(int $tenant,array $offer): bool
    {
        return $offer['enabled']&&$offer['implemented']&&$offer['monthly_price_paise']!==null
            &&$offer['monthly_price_paise']>=100
            &&($offer['key']!==AiWorkforce::ADMISSIONS||ModuleAccess::enabled($tenant,'admissions'));
    }

    public static function listing(?int $tenant,int $page,?int $filter=null): array
    {
        $db=db_connect();$scope=$tenant??$filter;$where=$scope===null?'':' WHERE o.tenant_id=?';$args=$scope===null?[]:[$scope];
        $rows=$db->query('SELECT o.*,t.name AS workspace FROM '.self::ORDERS.' o JOIN tenants t ON t.id=o.tenant_id'.$where.
            ' ORDER BY o.id DESC LIMIT 21 OFFSET '.(($page-1)*20),$args)->getResultArray();
        $totals=$db->query("SELECT COUNT(*) AS orders,COALESCE(SUM(CASE WHEN o.status='paid' THEN 1 ELSE 0 END),0) AS paid,
            COALESCE(SUM(CASE WHEN o.status='paid' THEN o.amount_paise ELSE 0 END),0) AS captured_paise FROM ".self::ORDERS.' o'.$where,$args)->getRowArray();
        $offers=[];
        if($tenant!==null&&$db->table('tenants')->where(['id'=>$tenant,'access_status'=>'active'])->countAllResults()===1){
            foreach(AiWorkforce::catalogue() as $offer)if(self::eligible($tenant,$offer))
                $offers[]=['key'=>$offer['key'],'title'=>$offer['title'],'revision'=>$offer['revision'],'amount_paise'=>$offer['monthly_price_paise']];
        }
        return ['mode'=>'test','checkout_ready'=>AiWorkforceRazorpay::ready(),'offers'=>$offers,'data'=>array_map([self::class,'present'],array_slice($rows,0,20)),
            'page'=>$page,'has_more'=>count($rows)>20,'totals'=>array_map('intval',$totals)];
    }

    public static function checkout(array $identity,array $data): array
    {
        AiWorkforceRazorpay::requireReady();
        $data=self::normalizeCheckout($data);$tenant=(int)$identity['tenant_id'];
        // The workspace lock serializes different request keys as well as retries.
        [$order,$created]=self::atomic(function($db)use($identity,$data,$tenant){
            $workspace=$db->query('SELECT access_status FROM tenants WHERE id=? FOR UPDATE',[$tenant])->getRowArray();
            if(!$workspace||$workspace['access_status']!=='active')throw new DomainException('Workspace is not active.',403);
            $old=$db->table(self::ORDERS)->where(['tenant_id'=>$tenant,'request_key'=>$data['request_key']])->get()->getRowArray();
            if($old){
                if($old['offer_key']!==$data['offer_key']||(int)$old['offer_revision']!==$data['offer_revision'])
                    throw new DomainException('This request key belongs to a different quote.',409);
                return [$old,false];
            }
            $offer=AiWorkforce::offer($data['offer_key'],true);
            if($offer['revision']!==$data['offer_revision']||!self::eligible($tenant,$offer))
                throw new DomainException('Offer or price changed, or the offer is not eligible. Refresh.',409);
            if($db->table(self::ORDERS)->where(['tenant_id'=>$tenant,'offer_key'=>$offer['key']])
                ->whereIn('status',['creating','uncertain','pending'])->countAllResults())
                throw new DomainException('An open test order already exists for this offer. Refresh or ask the platform operator to reconcile it.',409);
            $now=self::now();
            $db->table(self::ORDERS)->insert(['tenant_id'=>$tenant,'created_by'=>$identity['user_id'],
                'offer_key'=>$offer['key'],'offer_revision'=>$offer['revision'],'amount_paise'=>$offer['monthly_price_paise'],
                'currency'=>'INR','request_key'=>$data['request_key'],'reference_id'=>'evw_'.bin2hex(random_bytes(16)),
                'status'=>'creating','created_at'=>$now,'updated_at'=>$now]);
            return [self::order((int)$db->insertID()),true];
        });
        if(!$created)return self::present($order);
        // External I/O happens after the durable quote commits. Never repeat POST on an uncertain result.
        try{
            $link=AiWorkforceRazorpay::create($order);
            self::applyProvider($order,$link,null);
        }catch(\Throwable $e){
            db_connect()->table(self::ORDERS)->where(['id'=>$order['id'],'status'=>'creating'])->update(['status'=>'uncertain','updated_at'=>self::now()]);
            log_message('warning','AI Workforce test link creation requires reconciliation.');
        }
        return self::present(self::order((int)$order['id']));
    }

    /** Provider verification is performed before any ledger update. Paid never regresses. */
    private static function applyProvider(array $order,array $link,?array $payment,?array $event=null): array
    {
        $linkId=AiWorkforceRazorpay::matchesLink($order,$link);
        $status=match($link['status']??null){
            'created'=>'pending','cancelled'=>'cancelled','expired'=>'expired','paid'=>'paid',
            default=>throw new DomainException('Unexpected test payment-link state.',409)
        };
        $paymentId=null;
        if($status==='paid'){
            if(!$payment)throw new DomainException('Payment readback required.',409);
            $paymentId=AiWorkforceRazorpay::matchesPaid($order,$link,$payment);
            if($paymentId!==AiWorkforceRazorpay::capturedPaymentId($order,$link))
                throw new DomainException('Payment is not associated with this test link.',409);
        }
        $url=$status==='pending'?AiWorkforceRazorpay::checkoutUrl($link['short_url']??null):null;
        return self::atomic(function($db)use($order,$link,$linkId,$status,$paymentId,$event,$url){
            $current=self::order((int)$order['id'],true);AiWorkforceRazorpay::matchesLink($current,$link);
            if($event){
                $db->query('INSERT INTO '.self::EVENTS.' (event_id,body_hash,order_id,received_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE event_id=event_id',
                    [$event['id'],$event['hash'],$current['id'],self::now()]);
                $stored=$db->query('SELECT body_hash,order_id FROM '.self::EVENTS.' WHERE event_id=? FOR UPDATE',[$event['id']])->getRowArray();
                if(!$stored||!hash_equals($stored['body_hash'],$event['hash'])||(int)$stored['order_id']!==(int)$current['id'])
                    throw new DomainException('Conflicting webhook event ID.',409);
            }
            if($current['status']==='paid'){
                if($paymentId!==null&&$current['payment_id']!==$paymentId)throw new DomainException('Conflicting payment reference.',409);
                return self::present($current);
            }
            // A stale provider readback cannot reopen a terminal order.
            if(in_array($current['status'],['cancelled','expired'],true)&&$status!=='paid')return self::present($current);
            $db->table(self::ORDERS)->where('id',$current['id'])->update([
                'link_id'=>$linkId,'checkout_url'=>$url,'status'=>$status,'payment_id'=>$paymentId,
                'paid_at'=>$status==='paid'?self::now():null,'updated_at'=>self::now()]);
            return self::present(self::order((int)$current['id']));
        });
    }

    private static function readback(array $order,array $link,?string $expectedPayment=null,?array $event=null): array
    {
        AiWorkforceRazorpay::matchesLink($order,$link);$payment=null;
        if(($link['status']??null)==='paid'){
            $id=AiWorkforceRazorpay::capturedPaymentId($order,$link);
            if($expectedPayment!==null&&$id!==$expectedPayment)throw new DomainException('Conflicting payment reference.',409);
            $payment=AiWorkforceRazorpay::payment($id);
            if(($payment['id']??null)!==$id)throw new DomainException('Unexpected payment readback.',409);
        }elseif($expectedPayment!==null)throw new DomainException('Test payment is not yet confirmed. Retry webhook.',503);
        return self::applyProvider($order,$link,$payment,$event);
    }

    public static function reconcile(int $id): array
    {
        AiWorkforceRazorpay::requireReady();$order=self::order($id);
        if($order['status']==='paid')return self::present($order);
        // Allow the original provider request to finish; no automatic second create.
        if($order['status']==='creating'&&strtotime($order['created_at'].' UTC')>time()-60)
            throw new DomainException('Link creation is in progress. Wait a minute and refresh.',409);
        $link=$order['link_id']?AiWorkforceRazorpay::link($order['link_id']):AiWorkforceRazorpay::findLink($order['reference_id']);
        if(!$link){
            // Creation specified a 24-hour link lifetime. Wait an extra hour before archiving a verified missing link.
            if(strtotime($order['created_at'].' UTC')>time()-90000)
                throw new DomainException('No matching test link found yet. Recheck later; do not create a replacement.',409);
            return self::atomic(function($db)use($id){
                $current=self::order($id,true);
                if(!$current['link_id']&&in_array($current['status'],['creating','uncertain'],true))
                    $db->table(self::ORDERS)->where('id',$id)->update(['status'=>'expired','updated_at'=>self::now()]);
                return self::present(self::order($id));
            });
        }
        return self::readback($order,$link);
    }

    public static function webhook(string $raw,string $signature,string $eventId): array
    {
        $event=AiWorkforceRazorpay::authenticateEvent($raw,$signature,$eventId);
        $type=$event['event']??null;
        if(!in_array($type,['payment_link.paid','payment_link.expired','payment_link.cancelled'],true))return ['received'=>true];
        $link=$event['payload']['payment_link']['entity']??null;
        if(!is_array($link))throw new DomainException('Missing payment link entity.',400);
        $reference=$link['reference_id']??null;
        if(!is_string($reference)||!preg_match('/\Aevw_[a-f0-9]{32}\z/',$reference))return ['received'=>true];
        $db=db_connect();$order=$db->table(self::ORDERS)->where('reference_id',$reference)->get()->getRowArray();
        if(!$order)throw new DomainException('Unknown test quote.',404);
        $linkId=AiWorkforceRazorpay::matchesLink($order,$link);
        $hash=hash('sha256',$raw);$old=$db->table(self::EVENTS)->where('event_id',$eventId)->get()->getRowArray();
        if($old){
            if(!hash_equals($old['body_hash'],$hash)||(int)$old['order_id']!==(int)$order['id'])
                throw new DomainException('Conflicting webhook event ID.',409);
            return ['received'=>true];
        }
        $paidId=null;
        if($type==='payment_link.paid'){
            $payment=$event['payload']['payment']['entity']??null;
            if(!is_array($payment))throw new DomainException('Missing payment entity.',400);
            $paidId=AiWorkforceRazorpay::matchesPaid($order,$link,$payment);
        }
        // Even a correctly signed event requires test-key API readback; a live link cannot activate this ledger.
        $readback=AiWorkforceRazorpay::link($linkId);
        if(($readback['id']??null)!==$linkId)throw new DomainException('Unexpected link readback.',409);
        self::readback($order,$readback,$paidId,['id'=>$eventId,'hash'=>$hash]);
        return ['received'=>true];
    }
}
