<?php

namespace App\Filters;

use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class ApiAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        try {
        $identity = (new AuthService())->authenticate($request);
        if ($identity === null) {
            return service('response')->setStatusCode(401)->setJSON(['error' => ['code' => 'unauthorized', 'message' => 'A valid bearer token and tenant are required.']]);
        }
        $module = \App\Services\ModuleAccess::forController(service('router')->controllerName()) ?? \App\Services\ModuleAccess::forPath($request->getUri()->getPath());
        if (preg_match('#/library/(?:fines(?:/|$)|loans/[0-9]+/fine(?:/|$)|reports/fines(?:/|$))#', $request->getUri()->getPath()) && !\App\Services\ModuleAccess::enabled($identity['tenant_id'], 'finance')) $module = 'finance';
        if ($module && !\App\Services\ModuleAccess::enabled($identity['tenant_id'], $module)) {
            return service('response')->setStatusCode(403)->setHeader('Cache-Control', 'no-store')->setJSON(['error' => ['code' => 'module_not_enabled', 'module' => $module, 'message' => 'This module is not included in the workspace subscription.']]);
        }
        return null;
        } catch (\Throwable $error) {
            log_message('error', 'API authorization unavailable: {kind}', ['kind'=>get_class($error)]);
            return service('response')->setStatusCode(503)->setHeader('Cache-Control','no-store')->setJSON(['error'=>['code'=>'authorization_unavailable','message'=>'Authorization is temporarily unavailable. Your request was not processed.']]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response;
    }
}
