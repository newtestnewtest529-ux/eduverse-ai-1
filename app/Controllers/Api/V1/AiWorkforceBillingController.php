<?php
namespace App\Controllers\Api\V1;

use App\Services\{AuthService,LearningCompanion,AiWorkforceTestBilling};
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class AiWorkforceBillingController extends ResourceController
{
    protected $format='json';

    private function run(callable $work, string $scope)
    {
        $this->response->setHeader('Cache-Control','no-store');
        try{
            $identity=null;
            if($scope!=='webhook'){
                $identity=(new AuthService())->authenticate($this->request);
                if(!$identity)throw new DomainException('Sign in to manage test billing.',401);
                if($scope==='platform'?!AuthService::isPlatformOperator($identity):!LearningCompanion::manager($identity))
                    throw new DomainException('You do not have permission to manage test billing.',403);
            }
            return $this->respond($work($identity));
        }catch(DomainException $e){return $this->fail($e->getMessage(),$e->getCode()?:400);}
        catch(\Throwable $e){
            log_message('error','AI Workforce test billing failed: {kind}',['kind'=>get_class($e)]);
            return $this->failServerError('Test billing could not be processed.');
        }
    }

    private function positive(mixed $value,string $name,int $digits=9): int
    {
        if(!is_string($value)||!preg_match('/\A[1-9][0-9]{0,'.($digits-1).'}\z/',$value))
            throw new DomainException('Invalid '.$name.'.',400);
        return (int)$value;
    }

    private function body(): array
    {
        $raw=(string)$this->request->getBody();
        if(strlen($raw)>2000)throw new DomainException('Checkout request is too large.',413);
        try{$data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new DomainException('Use valid JSON.',400);}
        if(!is_array($data)||array_is_list($data))throw new DomainException('Use a JSON object.',400);
        return $data;
    }

    public function workspace()
    {
        return $this->run(fn($identity)=>AiWorkforceTestBilling::listing((int)$identity['tenant_id'],
            $this->positive($this->request->getGet('page')??'1','page',6)),'workspace');
    }

    public function platform()
    {
        return $this->run(fn()=>AiWorkforceTestBilling::listing(null,
            $this->positive($this->request->getGet('page')??'1','page',6),
            $this->request->getGet('tenant_id')===null?null:$this->positive($this->request->getGet('tenant_id'),'workspace ID')),'platform');
    }

    public function checkout()
    {
        return $this->run(fn($identity)=>AiWorkforceTestBilling::checkout($identity,$this->body()),'workspace');
    }

    public function reconcile($id)
    {
        return $this->run(fn()=>AiWorkforceTestBilling::reconcile($this->positive((string)$id,'order ID',15)),'platform');
    }

    public function webhook()
    {
        return $this->run(fn()=>AiWorkforceTestBilling::webhook((string)$this->request->getBody(),
            $this->request->getHeaderLine('X-Razorpay-Signature'),$this->request->getHeaderLine('X-Razorpay-Event-Id')),'webhook');
    }
}
