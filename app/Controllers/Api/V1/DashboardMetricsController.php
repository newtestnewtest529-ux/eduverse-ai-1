<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\DashboardMetrics;
use CodeIgniter\RESTful\ResourceController;

final class DashboardMetricsController extends ResourceController
{
    protected $format = 'json';

    public function show($id = null)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return $this->respond(['data' => (new DashboardMetrics())->read((new AuthService())->authenticate($this->request))]);
    }
}
