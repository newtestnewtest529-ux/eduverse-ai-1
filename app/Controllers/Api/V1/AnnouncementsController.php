<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\RESTful\ResourceController;

final class AnnouncementsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->identity();
        $manage = $this->request->getGet('manage') === '1';
        if ($manage && !$this->manager($identity)) return $this->failForbidden();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = $this->announcements($identity['tenant_id']);
        if (!$manage) {
            $this->publishedFor($query, $identity);
            $query->join('announcement_reads r', 'r.announcement_id=a.id AND r.tenant_id=a.tenant_id AND r.user_id='
                . (int) $identity['user_id'], 'left')->select('r.read_at');
        }
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('a.publish_at', 'DESC')->orderBy('a.id', 'DESC')->get(20, ($page - 1) * 20)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function create()
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $rules = [
            'title' => 'required|max_length[180]', 'body' => 'required|max_length[5000]',
            'audience' => 'required|in_list[all,staff,students,guardians]',
            'publish_at' => 'permit_empty|valid_date[Y-m-d H:i:s]', 'expires_at' => 'permit_empty|valid_date[Y-m-d H:i:s]',
        ];
        if (!is_array($data) || !$this->validateData($data, $rules)) {
            return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        }
        if (trim($data['title']) === '' || trim($data['body']) === '') {
            return $this->failValidationErrors(['body' => 'Enter a title and message.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $publish = ($data['publish_at'] ?? '') ?: $now;
        $expires = ($data['expires_at'] ?? '') ?: null;
        if ($expires !== null && ($expires <= $publish || $expires <= $now)) {
            return $this->failValidationErrors(['expires_at' => 'Expiry must follow the publication time and be in the future.']);
        }
        $db = db_connect();
        if (!$db->table('announcements')->insert([
            'tenant_id' => $identity['tenant_id'], 'author_user_id' => $identity['user_id'],
            'title' => trim($data['title']), 'body' => trim($data['body']), 'audience' => $data['audience'],
            'publish_at' => $publish, 'expires_at' => $expires, 'status' => 'published', 'created_at' => $now,
        ])) return $this->failServerError('The announcement could not be saved.');
        return $this->respondCreated(['id' => (int) $db->insertID()]);
    }

    public function read($id)
    {
        $identity = $this->identity();
        $query = $this->announcements($identity['tenant_id'])->where('a.id', $id);
        if (!$this->publishedFor($query, $identity)->countAllResults()) return $this->failNotFound('Announcement not found.');
        if (!db_connect()->query('INSERT INTO announcement_reads (tenant_id, announcement_id, user_id, read_at) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE read_at=announcement_reads.read_at',
            [$identity['tenant_id'], $id, $identity['user_id'], gmdate('Y-m-d H:i:s')])) {
            return $this->failServerError('The announcement could not be marked as read.');
        }
        return $this->respond(['read' => true]);
    }

    public function withdraw($id)
    {
        $identity = $this->identity();
        if (!$this->manager($identity)) return $this->failForbidden();
        $db = db_connect();
        if (!$db->table('announcements')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id, 'status' => 'published'])
            ->update(['status' => 'withdrawn', 'updated_at' => gmdate('Y-m-d H:i:s')])) {
            return $this->failServerError('The announcement could not be withdrawn.');
        }
        if (!$db->affectedRows()) return $this->failNotFound('Published announcement not found.');
        return $this->respond(['withdrawn' => true]);
    }

    private function announcements(int $tenant): BaseBuilder
    {
        return db_connect()->table('announcements a')->select('a.id, a.title, a.body, a.audience, a.status, a.publish_at, a.expires_at')
            ->where('a.tenant_id', $tenant);
    }

    private function publishedFor(BaseBuilder $query, array $identity): BaseBuilder
    {
        $audience = match ($identity['role']) {
            'student' => 'students',
            'guardian', 'parent' => 'guardians',
            default => 'staff',
        };
        $now = gmdate('Y-m-d H:i:s');
        return $query->where('a.status', 'published')->where('a.publish_at <=', $now)
            ->whereIn('a.audience', ['all', $audience])
            ->groupStart()->where('a.expires_at', null)->orWhere('a.expires_at >', $now)->groupEnd();
    }

    private function identity(): array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return (new AuthService())->authenticate($this->request);
    }

    private function manager(array $identity): bool
    {
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true);
    }
}
