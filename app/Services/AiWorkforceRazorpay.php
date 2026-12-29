<?php
namespace App\Services;

use DomainException;

/** Test-mode only. No live credentials, browser callbacks, captures, or subscriptions. */
final class AiWorkforceRazorpay
{
    private static function setting(string $key): string
    {
        return trim((string)LearningCompanion::setting('EDUVERSE_WORKFORCE_RAZORPAY_'.$key,''));
    }

    public static function ready(): bool
    {
        return in_array(self::setting('TEST_ENABLED'),['1','true'],true)
            && preg_match('/\Arzp_test_[A-Za-z0-9]+\z/',self::setting('TEST_KEY_ID'))===1
            && self::setting('TEST_KEY_SECRET')!==''
            && self::setting('TEST_WEBHOOK_SECRET')!==''
            && self::setting('TEST_KEY_SECRET')!==self::setting('TEST_WEBHOOK_SECRET')
            && preg_match('/\Aacc_[A-Za-z0-9]+\z/',self::setting('TEST_ACCOUNT_ID'))===1;
    }

    public static function requireReady(): void
    {
        if(!self::ready())throw new DomainException('Razorpay test checkout is not configured.',503);
    }

    public static function signatureValid(string $raw,string $signature,string $secret): bool
    {
        return $secret!=='' && preg_match('/\A[a-f0-9]{64}\z/',$signature)===1
            && hash_equals(hash_hmac('sha256',$raw,$secret),$signature);
    }

    public static function authenticateEvent(string $raw,string $signature,string $eventId): array
    {
        self::requireReady();
        if(strlen($raw)>262144)throw new DomainException('Webhook is too large.',413);
        if(!self::signatureValid($raw,$signature,self::setting('TEST_WEBHOOK_SECRET')))
            throw new DomainException('Invalid webhook signature.',401);
        if(!preg_match('/\A[A-Za-z0-9_-]{1,100}\z/',$eventId))
            throw new DomainException('Missing or invalid event ID.',400);
        try{$event=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Invalid webhook JSON.',400);}
        if(!is_array($event)||($event['account_id']??null)!==self::setting('TEST_ACCOUNT_ID'))
            throw new DomainException('Unexpected webhook account.',403);
        return $event;
    }

    public static function providerId(mixed $id,string $prefix): string
    {
        if(!is_string($id)||!preg_match('/\A'.preg_quote($prefix,'/').'_[A-Za-z0-9]{1,55}\z/',$id))
            throw new DomainException('Invalid provider reference.',400);
        return $id;
    }

    public static function checkoutUrl(mixed $url): string
    {
        if(!is_string($url)||strlen($url)>255||!preg_match('~\Ahttps://rzp\.io/[A-Za-z0-9/_-]+\z~',$url))
            throw new DomainException('Unexpected Razorpay checkout URL.',409);
        return $url;
    }

    /** Check immutable quote fields on provider responses as well as signed events. */
    public static function matchesLink(array $order,array $link): string
    {
        $id=self::providerId($link['id']??null,'plink');
        if((!empty($order['link_id'])&&$id!==$order['link_id'])
            || ($link['reference_id']??null)!==$order['reference_id']
            || ($link['amount']??null)!==(int)$order['amount_paise']
            || ($link['currency']??null)!=='INR'
            || ($link['accept_partial']??null)!==false)
            throw new DomainException('Provider link does not match the saved test quote.',409);
        return $id;
    }

    public static function matchesPaid(array $order,array $link,array $payment): string
    {
        self::matchesLink($order,$link);
        $id=self::providerId($payment['id']??null,'pay');
        if(($link['status']??null)!=='paid'||($link['amount_paid']??null)!==(int)$order['amount_paise']
            ||($payment['status']??null)!=='captured'||($payment['captured']??null)!==true
            ||($payment['amount']??null)!==(int)$order['amount_paise']||($payment['currency']??null)!=='INR'
            ||(!empty($order['payment_id'])&&$order['payment_id']!==$id))
            throw new DomainException('Payment is not a matching captured test payment.',409);
        return $id;
    }

    private static function request(string $method,string $path,?array $body=null): array
    {
        self::requireReady();
        // Fixed TLS destination; credentials are never returned, logged, or passed to the browser.
        try{
            $credentials=base64_encode(self::setting('TEST_KEY_ID').':'.self::setting('TEST_KEY_SECRET'));
            $headers="Accept: application/json\r\nAuthorization: Basic ".$credentials."\r\nContent-Type: application/json\r\n";
            $context=stream_context_create(['http'=>['method'=>$method,'header'=>$headers,
                'content'=>$body===null?'':json_encode($body,JSON_THROW_ON_ERROR),'timeout'=>15,
                'ignore_errors'=>true,'follow_location'=>0,'max_redirects'=>0],
                'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
            $raw=@file_get_contents('https://api.razorpay.com/v1/'.$path,false,$context,0,1048577);
            if($raw===false||strlen($raw)>1048576||!preg_match('/\AHTTP\/\S+ 2[0-9]{2}(?: |$)/',$http_response_header[0]??''))
                throw new \RuntimeException('Provider rejected request');
            $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new \RuntimeException('Unexpected response');
            return $data;
        }catch(\Throwable $e){
            throw new DomainException('Razorpay test API could not be verified. Do not retry by creating another link.',503);
        }
    }

    public static function create(array $order): array
    {
        return self::request('POST','payment_links',[
            'amount'=>(int)$order['amount_paise'],'currency'=>'INR','accept_partial'=>false,
            'reference_id'=>$order['reference_id'],'description'=>'eduVerse AI Workforce - TEST ONLY',
            'expire_by'=>time()+86400,'notify'=>['sms'=>false,'email'=>false],'reminder_enable'=>false,
        ]);
    }

    public static function link(string $id): array
    {
        return self::request('GET','payment_links/'.self::providerId($id,'plink'));
    }

    /** Fetch by reference after an ambiguous create; never issue a second POST. */
    public static function findLink(string $reference): ?array
    {
        $result=self::request('GET','payment_links?reference_id='.rawurlencode($reference));
        $links=$result['payment_links']??null;
        if(!is_array($links)||count($links)>1)throw new DomainException('Unexpected reference lookup result.',409);
        if(!$links)return null;
        return self::link(self::providerId($links[0]['id']??null,'plink'));
    }

    /** A readback must show this captured payment on this exact link. */
    public static function capturedPaymentId(array $order,array $link): string
    {
        self::matchesLink($order,$link);
        if(($link['status']??null)!=='paid'||($link['amount_paid']??null)!==(int)$order['amount_paise'])
            throw new DomainException('Test link is not fully paid.',409);
        $matches=[];
        foreach(($link['payments']??[]) as $payment){
            if(is_array($payment)&&($payment['status']??null)==='captured'&&($payment['amount']??null)===(int)$order['amount_paise'])
                $matches[]=self::providerId($payment['payment_id']??null,'pay');
        }
        if(count($matches)!==1)throw new DomainException('The captured payment could not be uniquely matched to the link.',409);
        return $matches[0];
    }

    public static function payment(string $id): array
    {
        return self::request('GET','payments/'.self::providerId($id,'pay'));
    }
}
