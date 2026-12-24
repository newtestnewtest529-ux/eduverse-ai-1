<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\RESTful\ResourceController;

final class MessagesController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $identity = $this->identity();
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $query = $this->messages($identity);
        $total = $query->countAllResults(false);
        $rows = $query->select('m.id,m.sender_user_id,m.recipient_user_id,m.body,m.sent_at,m.read_at,s.display_name AS sender,r.display_name AS recipient')
            ->join('users s', 's.tenant_id=m.tenant_id AND s.id=m.sender_user_id')
            ->join('users r', 'r.tenant_id=m.tenant_id AND r.id=m.recipient_user_id')
            ->orderBy('m.id', 'DESC')->get(20, ($page - 1) * 20)->getResultArray();
        $data = array_map(static function (array $row) use ($identity): array {
            $incoming = (int) $row['recipient_user_id'] === $identity['user_id'];
            return [
                'id' => (int) $row['id'], 'direction' => $incoming ? 'received' : 'sent',
                'contact' => $incoming ? $row['sender'] : $row['recipient'],
                'body' => $row['body'], 'sent_at' => $row['sent_at'],
                'read_at' => $incoming ? $row['read_at'] : null, 'can_reply' => $incoming,
            ];
        }, $rows);
        return $this->respond(['data' => $data, 'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function create()
    {
        $identity = $this->identity();
        $data = $this->request->getJSON(true);
        $body = is_array($data) && is_string($data['body'] ?? null) ? trim($data['body']) : '';
        if ($body === '' || mb_strlen($body) > 5000) return $this->failValidationErrors(['body' => 'Enter a message of up to 5,000 characters.']);
        if (isset($data['reply_to'], $data['recipient_email'])) {
            return $this->failValidationErrors(['reply_to' => 'Choose a received message or enter a recipient.']);
        }
        $db = db_connect();
        if (isset($data['reply_to'])) {
            if (!$this->validateData($data, ['reply_to' => 'required|is_natural_no_zero'])) {
                return $this->failValidationErrors(['reply_to' => 'Select a received message.']);
            }
            $previous = $this->messages($identity)->select('m.sender_user_id')
                ->where(['m.id' => $data['reply_to'], 'm.recipient_user_id' => $identity['user_id']])->get()->getRowArray();
            if (!$previous) return $this->failNotFound('Received message not found.');
            $target = ['id' => $previous['sender_user_id']];
        } else {
            if (!in_array($identity['role'], ['organization_owner', 'platform_admin'], true)) return $this->failForbidden();
            if (!$this->validateData($data, ['recipient_email' => 'required|valid_email|max_length[254]'])) {
                return $this->failValidationErrors(['recipient_email' => 'Enter the recipient’s workspace email.']);
            }
            $target = ['email' => strtolower(trim($data['recipient_email']))];
        }
        $recipient = $db->table('users')->select('id')->where([
            'tenant_id' => $identity['tenant_id'], 'status' => 'active', 'id !=' => $identity['user_id'],
        ] + $target)->get()->getRowArray();
        if (!$recipient) return $this->failNotFound('Active recipient not found in this workspace.');
        if (!$db->table('direct_messages')->insert([
            'tenant_id' => $identity['tenant_id'], 'sender_user_id' => $identity['user_id'],
            'recipient_user_id' => $recipient['id'], 'body' => $body, 'sent_at' => gmdate('Y-m-d H:i:s'),
        ])) return $this->failServerError('The message could not be sent.');
        return $this->respondCreated(['id' => (int) $db->insertID()]);
    }

    public function read($id)
    {
        $identity = $this->identity();
        $query = db_connect()->table('direct_messages')->where([
            'tenant_id' => $identity['tenant_id'], 'recipient_user_id' => $identity['user_id'], 'id' => $id,
        ]);
        $record = (clone $query)->select('read_at')->get()->getRowArray();
        if (!$record) return $this->failNotFound('Received message not found.');
        if (!$record['read_at'] && !$query->where('read_at', null)->update(['read_at' => gmdate('Y-m-d H:i:s')])) {
            return $this->failServerError('The message could not be marked as read.');
        }
        return $this->respond(['read' => true]);
    }

    private function messages(array $identity): BaseBuilder
    {
        return db_connect()->table('direct_messages m')->where('m.tenant_id', $identity['tenant_id'])
            ->groupStart()->where('m.sender_user_id', $identity['user_id'])
            ->orWhere('m.recipient_user_id', $identity['user_id'])->groupEnd();
    }

    private function identity(): array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return (new AuthService())->authenticate($this->request);
    }
}
