<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\FocusSessions;
use CodeIgniter\RESTful\ResourceController;
use DomainException;

final class FocusSessionsController extends ResourceController
{
    protected $format = 'json';

    public function index()
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return $this->respond((new FocusSessions())->current((new AuthService())->authenticate($this->request)));
    }

    public function save($id = null)
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $data = $this->request->getJSON(true) ?? [];
        if ($id === null && $data !== []) return $this->failValidationErrors(['body' => 'Start a focus session without duration or timestamp overrides.']);
        if ($id !== null && (!is_array($data) || !$this->validateData($data, ['status' => 'required|in_list[completed,cancelled]']))) {
            return $this->failValidationErrors(['status' => 'Choose completed or cancelled.']);
        }
        try {
            return $this->respond((new FocusSessions())->save((new AuthService())->authenticate($this->request),
                $id === null ? null : (int) $id, $data['status'] ?? null));
        } catch (DomainException $error) {
            return $this->fail($error->getMessage(), $error->getCode());
        }
    }
}
