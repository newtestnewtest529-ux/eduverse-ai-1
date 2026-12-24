<?php

namespace App\Controllers\Api\V1;

use App\Services\AcademicHolidays;
use App\Services\AuthService;
use App\Services\SessionConflicts;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\RESTful\ResourceController;

final class AcademicHolidaysController extends ResourceController
{
    protected $format = 'json';

    public function listForYear($yearId)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$db->table('academic_years')->where(['id' => $yearId, 'tenant_id' => $tenant])->get(1)->getRowArray()) {
            return $this->failNotFound('Academic period not found.');
        }
        $requested = $this->request->getGet('page');
        $page = is_string($requested) ? max(1, min(100000, (int) $requested)) : 1;
        $query = AcademicHolidays::records($db, $tenant, (int) $yearId)->select('id,name,starts_on,ends_on');
        $total = $query->countAllResults(false);
        return $this->respond(['data' => $query->orderBy('starts_on')->orderBy('id')->get(20, ($page - 1) * 20)->getResultArray(),
            'meta' => ['page' => $page, 'per_page' => 20, 'total' => $total]]);
    }

    public function saveForYear($yearId, $id = null)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        try {
            $payload = $this->request->getJSON(true);
        } catch (HTTPException) {
            $payload = null;
        }
        $rules = ['name' => 'required|max_length[140]', 'starts_on' => 'required|valid_date[Y-m-d]', 'ends_on' => 'required|valid_date[Y-m-d]'];
        if (!is_array($payload) || array_diff_key($payload, $rules + ['expected' => ''])) return $this->failValidationErrors(['name' => 'Enter a name and date range.']);
        $expected = $payload['expected'] ?? null;
        if (array_key_exists('expected', $payload) && ($id === null || !$this->validExpected($expected))) return $this->failValidationErrors(['expected' => 'Send the original holiday name and dates.']);
        unset($payload['expected']);
        if (is_string($payload['name'] ?? null)) $payload['name'] = trim($payload['name']);
        if (!$this->validateData($payload, $rules)) return $this->failValidationErrors($this->validator->getErrors());
        if ($payload['ends_on'] < $payload['starts_on']) return $this->failValidationErrors(['ends_on' => 'End date must be on or after the start date.']);
        if ($payload['starts_on'] < '1001-01-01' || $payload['ends_on'] > '9998-12-31') {
            return $this->failValidationErrors(['starts_on' => 'Choose dates within the supported calendar range.']);
        }
        return $this->change($identity, (int) $yearId, $id === null ? null : (int) $id, $payload, $expected);
    }

    public function deleteForYear($yearId, $id)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        try {
            $body = trim($this->request->getBody()) === '' ? [] : $this->request->getJSON(true);
        } catch (HTTPException) {
            $body = null;
        }
        if (!is_array($body) || array_diff_key($body, ['expected' => '']) || (array_key_exists('expected', $body) && !$this->validExpected($body['expected']))) return $this->failValidationErrors(['expected' => 'Send the original holiday name and dates.']);
        return $this->change($identity, (int) $yearId, (int) $id, null, $body['expected'] ?? null);
    }

    private function validExpected(mixed $value): bool
    {
        return is_array($value) && count($value) === 3 && !array_diff_key($value, array_flip(['name', 'starts_on', 'ends_on']))
            && is_string($value['name'] ?? null) && is_string($value['starts_on'] ?? null) && is_string($value['ends_on'] ?? null)
            && strlen($value['name']) <= 560 && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value['starts_on']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value['ends_on']);
    }

    private function change(array $identity, int $yearId, ?int $id, ?array $payload, ?array $expected = null)
    {
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        if (!$db->transBegin()) return $this->failServerError('Holiday could not be saved.');
        $committed = false;
        try {
            if (!SessionConflicts::lockWorkspace($db, $tenant)) return $this->failForbidden('Workspace unavailable.');
            $year = $db->table('academic_years')->select('starts_on,ends_on')->where(['id' => $yearId, 'tenant_id' => $tenant])->get()->getRowArray();
            if (!$year) return $this->failNotFound('Academic period not found.');
            $holidays = AcademicHolidays::records($db, $tenant, $yearId);
            if ($id !== null) {
                $current = (clone $holidays)->where('id', $id)->get()->getRowArray();
                if (!$current) return $this->failNotFound('Holiday not found.');
                if ($expected !== null && array_filter($expected, static fn ($value, $key) => $current[$key] !== $value, ARRAY_FILTER_USE_BOTH)) return $this->fail(['expected' => 'This holiday changed. Reload the holiday register before trying again.'], 409);
            }
            if ($payload !== null) {
                if ($payload['starts_on'] < $year['starts_on'] || $payload['ends_on'] > $year['ends_on']) {
                    return $this->failValidationErrors(['starts_on' => 'Choose dates within this academic period.']);
                }
                $overlap = (clone $holidays)->where('starts_on <=', $payload['ends_on'])->where('ends_on >=', $payload['starts_on']);
                if ($id !== null) $overlap->where('id !=', $id);
                if ($overlap->countAllResults()) return $this->fail(['starts_on' => 'These dates overlap another holiday.'], 409);
                if (AcademicHolidays::overlapsScheduledSession($db, $tenant, $yearId, $payload['starts_on'], $payload['ends_on'])) {
                    return $this->fail(['starts_on' => 'A session is already scheduled on these dates. Choose different dates.'], 409);
                }
            }
            $action = match (true) {
                $payload === null => 'removed',
                $id === null => 'created',
                default => 'updated',
            };
            $saved = match ($action) {
                'removed' => $holidays->where('id', $id)->delete(),
                'updated' => $holidays->where('id', $id)->update($payload),
                'created' => $db->table('academic_calendar_periods')->insert($payload + [
                    'tenant_id' => $tenant, 'academic_year_id' => $yearId, 'is_instructional' => 0,
                ]),
            };
            if (!$saved) return $this->failServerError('Holiday change could not be saved.');
            $id ??= (int) $db->insertID();
            $db->table('audit_logs')->insert(['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'],
                'action' => 'academics.holiday_' . $action, 'entity_type' => 'academic_holiday', 'entity_id' => $id,
                'created_at' => gmdate('Y-m-d H:i:s')]);
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) return $this->failServerError('Holiday change could not be saved.');
            return $this->respond(['id' => $id], $action === 'created' ? 201 : 200);
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function manager(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? null, ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
