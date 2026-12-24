<?php
namespace App\Services;
use DomainException;
final class FeePlans
{
    public static function terms(array $data): array
    {
        $name=$data['name']??null;$currency=$data['currency']??null;$rows=$data['installments']??null;
        if(!is_string($name)||trim($name)===''||mb_strlen($name)>140||!in_array($currency,Money::CURRENCIES,true))throw new DomainException('Enter a plan name and supported currency.',400);
        if(!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>24)throw new DomainException('Use one to 24 installments.',400);
        $total=0;$previous=-1;$clean=[];
        foreach($rows as $row){
            if(!is_array($row)||array_diff(array_keys($row),['label','amount','due_after_days'])||!is_string($row['label']??null)||trim($row['label'])===''||mb_strlen($row['label'])>180||!is_int($row['due_after_days']??null)||$row['due_after_days']<0||$row['due_after_days']>1095||$row['due_after_days']<$previous||!($minor=Money::minor($row['amount']??null)))throw new DomainException('Each installment needs a label, a positive decimal amount and a nondecreasing due-day offset from 0 to 1095.',400);
            $total+=$minor;if($total>Money::MAX_MINOR)throw new DomainException('Plan total exceeds the supported limit.',400);
            $clean[]=['label'=>trim($row['label']),'amount'=>Money::decimal($minor),'due_after_days'=>$row['due_after_days']];$previous=$row['due_after_days'];
        }
        return ['name'=>trim($name),'currency'=>$currency,'installments'=>$clean,'total'=>Money::decimal($total)];
    }
    public static function plan(array $identity,int $id,bool $locked=false): array
    {
        $result=$locked?db_connect()->query('SELECT * FROM fee_plans WHERE id=? AND tenant_id=? FOR UPDATE',[$id,$identity['tenant_id']]):db_connect()->table('fee_plans')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get();
        if(!$result)throw new DomainException('Fee plan is busy. Refresh and retry.',409);
        $row=$result->getRowArray();
        if(!$row)throw new DomainException('Fee plan not found.',404);
        $row['installments']=json_decode($row['installments'],true);return $row;
    }
    public static function quote(array $identity,array $plan,array $data): array
    {
        if($plan['archived'])throw new DomainException('Archived plans cannot create new installments.',409);
        if(($data['revision']??null)!==(int)$plan['revision'])throw new DomainException('The plan changed. Reload and review its schedule.',409);
        $student=$data['student_id']??null;
        if(!is_int($student)||!($person=db_connect()->table('student_profiles p')->select('p.id,p.student_number,u.display_name')->join('users u','u.id=p.user_id AND u.tenant_id=p.tenant_id')->where(['p.id'=>$student,'p.tenant_id'=>$identity['tenant_id'],'u.status'=>'active'])->get()->getRowArray()))throw new DomainException('Choose an active learner in this workspace.',404);
        return self::schedule($plan,$data)+['student'=>$person];
    }
    public static function schedule(array $plan,array $data): array
    {
        if($plan['archived'])throw new DomainException('Archived plans cannot create new installments.',409);
        if(($data['revision']??null)!==(int)$plan['revision'])throw new DomainException('The plan changed. Reload and review its schedule.',409);
        foreach(['start_on','issued_on'] as $key){$value=$data[$key]??null;$date=is_string($value)?\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC')):false;if(!$date||$date->format('Y-m-d')!==$value||$value<'2000-01-01'||$value>'2100-12-31')throw new DomainException('Choose valid plan/issue dates between 2000 and 2100.',400);}
        $terms=self::terms($plan);$schedule=[];$start=new \DateTimeImmutable($data['start_on'],new \DateTimeZone('UTC'));
        foreach($terms['installments'] as $index=>$row){$due=$start->add(new \DateInterval('P'.$row['due_after_days'].'D'))->format('Y-m-d');if($due<$data['issued_on'])throw new DomainException('Issue date must not follow any installment due date.',400);$schedule[]=['position'=>$index+1,'label'=>$row['label'],'amount'=>$row['amount'],'due_on'=>$due];}
        return ['plan_id'=>(int)$plan['id'],'plan_revision'=>(int)$plan['revision'],'name'=>$plan['name'],'currency'=>$plan['currency'],'start_on'=>$data['start_on'],'issued_on'=>$data['issued_on'],'total'=>$terms['total'],'schedule'=>$schedule];
    }
    public static function assignment(array $identity,int $id): array
    {
        $db=db_connect();$row=$db->table('fee_plan_assignments')->select('id,plan_id,student_id,plan_revision,start_on,issued_on,snapshot,created_at')->where(['id'=>$id,'tenant_id'=>$identity['tenant_id']])->get()->getRowArray();
        if(!$row)throw new DomainException('Fee plan assignment not found.',404);
        $row['snapshot']=json_decode($row['snapshot'],true);
        $invoices=$db->table('fee_plan_installments l')->select('i.id,i.invoice_number,i.student_id,i.currency,i.status,i.issued_on,i.due_on,l.position')->join('fee_invoices i','i.id=l.invoice_id AND i.tenant_id=l.tenant_id')->where(['l.assignment_id'=>$id,'l.tenant_id'=>$identity['tenant_id']])->orderBy('l.position')->get()->getResultArray();
        $row['invoices']=(new FeeBalances())->apply($identity['tenant_id'],$invoices);return $row;
    }
    /** Caller must begin a transaction and acquire lock() before other write locks. */
    public static function assign(array $identity,int $planId,array $data): array
    {
        $db=db_connect();
            if(($data['confirmed']??null)!==true||!is_string($data['request_key']??null)||!preg_match('/\A[a-zA-Z0-9_-]{8,64}\z/',$data['request_key']))throw new DomainException('Confirm the reviewed schedule and supply a stable request key.',400);
            $plan=self::plan($identity,(int)$planId,true);
            // Serialize assignments for one learner, including requests for different plans.
            if(!is_int($data['student_id']??null))throw new DomainException('Choose a learner.',400);
            $db->query('SELECT id FROM student_profiles WHERE id=? AND tenant_id=? FOR UPDATE',[$data['student_id'],$identity['tenant_id']]);
            $canonical=function($value)use(&$canonical){if(!is_array($value))return $value;if(!array_is_list($value))ksort($value);return array_map($canonical,$value);};
            $hash=hash('sha256',json_encode($canonical(['plan_id'=>(int)$planId]+$data),JSON_THROW_ON_ERROR));
            $existing=$db->query('SELECT id,request_hash FROM fee_plan_assignments WHERE tenant_id=? AND request_key=? FOR UPDATE',[$identity['tenant_id'],$data['request_key']])->getRowArray();
            if($existing){if(!hash_equals($existing['request_hash'],$hash))throw new DomainException('Request key was already used for different assignment details.',409);return ['id'=>(int)$existing['id'],'replayed'=>true];}
            $quote=self::quote($identity,$plan,$data);
            if($db->query('SELECT id FROM fee_plan_assignments WHERE tenant_id=? AND plan_id=? AND student_id=? AND start_on=? FOR UPDATE',[$identity['tenant_id'],$planId,$data['student_id'],$data['start_on']])->getRowArray())throw new DomainException('This learner already has this plan for the same start date. Open its assignment instead.',409);
            $now=gmdate('Y-m-d H:i:s');$db->table('fee_plan_assignments')->insert(['tenant_id'=>$identity['tenant_id'],'plan_id'=>$planId,'student_id'=>$data['student_id'],'plan_revision'=>$plan['revision'],'start_on'=>$data['start_on'],'issued_on'=>$data['issued_on'],'snapshot'=>json_encode($quote,JSON_THROW_ON_ERROR),'request_key'=>$data['request_key'],'request_hash'=>$hash,'created_by'=>$identity['user_id'],'created_at'=>$now]);$assignment=(int)$db->insertID();
            foreach($quote['schedule'] as $line){
                $db->table('fee_invoices')->insert(['tenant_id'=>$identity['tenant_id'],'student_id'=>$data['student_id'],'invoice_number'=>'INV-'.strtoupper(bin2hex(random_bytes(8))),'issued_on'=>$data['issued_on'],'due_on'=>$line['due_on'],'currency'=>$plan['currency'],'status'=>'open','created_at'=>$now]);$invoice=(int)$db->insertID();
                $db->table('fee_invoice_items')->insert(['tenant_id'=>$identity['tenant_id'],'invoice_id'=>$invoice,'description'=>$line['label'],'amount'=>$line['amount']]);
                DynamicForms::capture($identity,'invoice',$invoice,$data['custom_forms']??[]);
                $db->table('fee_plan_installments')->insert(['assignment_id'=>$assignment,'position'=>$line['position'],'tenant_id'=>$identity['tenant_id'],'invoice_id'=>$invoice]);
                $db->table('audit_logs')->insert(['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'fee_invoice','entity_id'=>$invoice,'action'=>'fee.invoice_created_from_plan','created_at'=>$now]);
            }
            self::audit($identity,(int)$planId,'fee_plan.assigned');InAppAlerts::student($db,$identity['tenant_id'],$data['student_id'],'Installment plan assigned','Open Finance to review your installment invoices.');
            return ['id'=>$assignment,'replayed'=>false];
    }
    public static function lock(int $tenant): void
    {
        if(!db_connect()->query('INSERT INTO fee_plan_locks(tenant_id) VALUES(?) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)',[$tenant]))throw new DomainException('Fee plan is busy. Refresh and retry.',409);
    }
    public static function audit(array $identity,int $id,string $action): void
    {
        db_connect()->table('audit_logs')->insert(['tenant_id'=>$identity['tenant_id'],'actor_user_id'=>$identity['user_id'],'entity_type'=>'fee_plan','entity_id'=>$id,'action'=>$action,'created_at'=>gmdate('Y-m-d H:i:s')]);
    }
}
