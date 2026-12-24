<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\RESTful\ResourceController;

final class NotificationsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $query = $this->inbox();
        $unread = (clone $query)->where('read_at', null)->countAllResults();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $total = $query->countAllResults(false);
        $rows = $query->select('id,title,body,read_at,created_at')->orderBy('id', 'DESC')
            ->get(20, ($page - 1) * 20)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total, 'unread_total' => $unread]]);
    }

    public function read($id)
    {
        $query = $this->inbox()->where('id', $id);
        $record = (clone $query)->select('read_at')->get()->getRowArray();
        if (!$record) return $this->failNotFound('Notification not found.');
        if (!$record['read_at'] && !$query->where('read_at', null)->update(['read_at' => gmdate('Y-m-d H:i:s')])) {
            return $this->failServerError('The notification could not be marked as read.');
        }
        return $this->respond(['read' => true]);
    }

    private function inbox(): BaseBuilder
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return db_connect()->table('notifications')->where([
            'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'], 'channel' => 'in_app',
        ]);
    }
}
