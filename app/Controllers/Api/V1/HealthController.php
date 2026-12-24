<?php

namespace App\Controllers\Api\V1;

use CodeIgniter\RESTful\ResourceController;

final class HealthController extends ResourceController
{
    protected $format = 'json';

    public function show($id = null): \CodeIgniter\HTTP\ResponseInterface
    {
        return $this->respond([
            'status' => 'ok',
            'service' => 'eduverse-api',
            'version' => 'v1',
        ]);
    }
}
