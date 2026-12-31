<?php
declare(strict_types=1);
namespace App\Controllers\Api\V1;

use App\Services\{AuthService,CentralWorkforce};
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class CentralWorkforceController extends ResourceController
{
    protected $format = 'json';

    private function run(callable $work)
    {
        $this->response->setHeader('Cache-Control','no-store');
        try {
            $identity=(new AuthService())->authenticate($this->request);
            if (!$identity) throw new DomainException('Sign in to manage central AI connections.',401);
            if (!AuthService::isPlatformOperator($identity))
                throw new DomainException('Platform operator access is required.',403);
            return $this->respond($work($identity));
        } catch (DomainException $e) {
            return $this->fail($e->getMessage(),$e->getCode()?:400);
        } catch (\Throwable) {
            // No exception message, request body, code or token in logs.
            log_message('error','Central Workforce connection operation failed.');
            return $this->failServerError('Central connection could not be saved. Refresh and check the connection; if necessary, generate a new pairing code.');
        }
    }
    public function connection($tenant) { return $this->run(fn()=>CentralWorkforce::connection((int)$tenant)); }
    public function pair($tenant) {
        return $this->run(function($identity)use($tenant){
            $body=$this->request->getBody();
            if (strlen($body)>512) throw new DomainException('Pairing request too large.',413);
            $d=json_decode($body,true);
            if (!is_array($d)||array_keys($d)!==['code']||!is_string($d['code']))
                throw new DomainException('Enter the one-time pairing code.',400);
            return CentralWorkforce::pair((int)$tenant,$d['code'],$identity);
        });
    }
    public function activate($tenant) { return $this->run(fn($identity)=>CentralWorkforce::setStatus((int)$tenant,'active',$identity)); }
    public function pause($tenant) { return $this->run(fn($identity)=>CentralWorkforce::setStatus((int)$tenant,'paused',$identity)); }
}
