<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\RESTful\ResourceController;

final class CampusController extends ResourceController
{
    protected $format = 'json';

    private const TABLES = [
        'vehicles' => 'transport_vehicles', 'routes' => 'transport_routes',
        'hostels' => 'hostels', 'rooms' => 'hostel_rooms',
        'transport-assignments' => 'transport_assignments', 'hostel-assignments' => 'hostel_assignments',
    ];

    public function listRecords($resource)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $db = db_connect();
        $query = $db->table(self::TABLES[$resource] . ' a')->select('a.*')->where('a.tenant_id', $identity['tenant_id']);
        if ($resource === 'routes') {
            $query->join('transport_vehicles v', 'v.id=a.vehicle_id AND v.tenant_id=a.tenant_id')->select('v.name AS vehicle_name');
        } elseif ($resource === 'rooms') {
            $query->join('hostels h', 'h.id=a.hostel_id AND h.tenant_id=a.tenant_id')->select('h.name AS hostel_name');
        } elseif (str_ends_with($resource, '-assignments')) {
            $query->join('student_profiles p', 'p.id=a.student_id AND p.tenant_id=a.tenant_id')
                ->join('users u', 'u.id=p.user_id AND u.tenant_id=a.tenant_id')->select('u.display_name,p.student_number');
            if ($resource === 'transport-assignments') {
                $query->join('transport_routes r', 'r.id=a.route_id AND r.tenant_id=a.tenant_id')
                    ->join('transport_vehicles v', 'v.id=r.vehicle_id AND v.tenant_id=a.tenant_id')->select('r.name AS route_name,v.name AS vehicle_name');
            } else {
                $query->join('hostel_rooms r', 'r.id=a.room_id AND r.tenant_id=a.tenant_id')
                    ->join('hostels h', 'h.id=r.hostel_id AND h.tenant_id=a.tenant_id')->select('r.room_number,h.name AS hostel_name');
            }
        }
        $page = max(1, min(100000, (int) $this->request->getGet('page')));
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('a.id', 'DESC')->get(25, ($page - 1) * 25)->getResultArray();
        return $this->respond(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => 25, 'total' => $total]]);
    }

    public function createRecord($resource)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        $id = 'required|is_natural_no_zero';
        $capacity = $id . '|less_than_equal_to[65535]';
        $date = 'valid_date[Y-m-d]';
        $rules = match ($resource) {
            'vehicles' => ['name' => 'required|max_length[100]', 'vehicle_identifier' => 'required|max_length[40]', 'capacity' => $capacity],
            'routes' => ['vehicle_id' => $id, 'name' => 'required|max_length[100]', 'position' => $capacity],
            'hostels' => ['name' => 'required|max_length[100]', 'address' => 'permit_empty|max_length[255]'],
            'rooms' => ['hostel_id' => $id, 'room_number' => 'required|max_length[32]', 'capacity' => $capacity],
            'transport-assignments' => ['route_id' => $id, 'student_id' => $id, 'pickup_point' => 'required|max_length[180]',
                'valid_from' => 'required|' . $date, 'valid_until' => 'permit_empty|' . $date],
            'hostel-assignments' => ['room_id' => $id, 'student_id' => $id, 'starts_on' => 'required|' . $date, 'ends_on' => 'permit_empty|' . $date],
        };
        if (is_array($data)) $data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $data);
        if (!is_array($data) || !$this->validateData($data, $rules)) return $this->failValidationErrors($this->validator?->getErrors() ?: ['body' => 'A JSON object is required.']);
        $tenant = $identity['tenant_id'];
        $db = db_connect();
        $data = array_intersect_key($data, $rules);
        if (str_ends_with($resource, '-assignments')) return $this->allocate($db, $tenant, $resource, $data);
        if ($resource === 'routes' && !$db->table('transport_vehicles')->where(['tenant_id' => $tenant, 'id' => $data['vehicle_id']])->countAllResults()) {
            return $this->failNotFound('Vehicle not found.');
        }
        if ($resource === 'rooms' && !$db->table('hostels')->where(['tenant_id' => $tenant, 'id' => $data['hostel_id']])->countAllResults()) {
            return $this->failNotFound('Hostel not found.');
        }
        try {
            if ($db->table(self::TABLES[$resource])->insert(['tenant_id' => $tenant] + $data)) {
                return $this->respondCreated(['id' => (int) $db->insertID()]);
            }
            if ((int) $db->error()['code'] === 1062) return $this->fail('This campus record already exists.', 409);
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) return $this->fail('This campus record already exists.', 409);
            throw $error;
        }
        return $this->failServerError('The campus record could not be saved.');
    }

    private function allocate(BaseConnection $db, int $tenant, string $resource, array $data)
    {
        $transport = $resource === 'transport-assignments';
        $from = $transport ? 'valid_from' : 'starts_on';
        $until = $transport ? 'valid_until' : 'ends_on';
        $data[$until] = ($data[$until] ?? '') ?: null;
        if ($data[$until] !== null && $data[$until] < $data[$from]) {
            return $this->failValidationErrors([$until => 'End date must follow or equal the start date.']);
        }
        if ($transport) {
            $route = $db->table('transport_routes')->select('vehicle_id')
                ->where(['tenant_id' => $tenant, 'id' => $data['route_id']])->get()->getRowArray();
            if (!$route) return $this->failNotFound('Route not found.');
        }
        if (!$db->transBegin()) return $this->failServerError('The assignment could not be saved.');
        $committed = false;
        try {
            if ($transport) {
                $capacity = $db->query("SELECT capacity FROM transport_vehicles WHERE tenant_id=? AND id=? AND status='active' FOR UPDATE",
                    [$tenant, $route['vehicle_id']])->getRowArray();
                $occupants = $db->table('transport_assignments a')
                    ->join('transport_routes r', 'r.id=a.route_id AND r.tenant_id=a.tenant_id')
                    ->where('r.vehicle_id', $route['vehicle_id']);
            } else {
                $capacity = $db->query('SELECT capacity FROM hostel_rooms WHERE tenant_id=? AND id=? FOR UPDATE',
                    [$tenant, $data['room_id']])->getRowArray();
                $occupants = $db->table('hostel_assignments a')->where('a.room_id', $data['room_id']);
            }
            if (!$capacity) return $this->failNotFound('The selected room or active vehicle is unavailable.');
            $student = $db->query('SELECT id FROM student_profiles WHERE tenant_id=? AND id=? FOR UPDATE',
                [$tenant, $data['student_id']])->getRowArray();
            if (!$student) return $this->failNotFound('Learner not found.');
            $assignments = $db->table(self::TABLES[$resource] . ' a')->where(['a.tenant_id' => $tenant, 'a.student_id' => $student['id']]);
            if ($this->overlapping($assignments, $from, $until, $data)->countAllResults()) {
                return $this->fail(['student_id' => 'This learner already has an overlapping assignment.'], 409);
            }
            $rows = $this->overlapping($occupants->where('a.tenant_id', $tenant), $from, $until, $data)
                ->select('a.' . $from . ',a.' . $until)->get()->getResultArray();
            if ($this->peakOccupancy($rows, $from, $until, $data[$from]) >= (int) $capacity['capacity']) {
                return $this->fail([$transport ? 'route_id' : 'room_id' => 'There is no remaining capacity for this date range.'], 409);
            }
            if (!$db->table(self::TABLES[$resource])->insert(['tenant_id' => $tenant] + $data)) {
                return $this->failServerError('The assignment could not be saved.');
            }
            $id = (int) $db->insertID();
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respondCreated(['id' => $id]) : $this->failServerError('The assignment could not be saved.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    private function overlapping(BaseBuilder $query, string $from, string $until, array $data): BaseBuilder
    {
        if ($data[$until] !== null) $query->where('a.' . $from . ' <=', $data[$until]);
        return $query->groupStart()->where('a.' . $until, null)->orWhere('a.' . $until . ' >=', $data[$from])->groupEnd();
    }

    private function peakOccupancy(array $rows, string $from, string $until, string $start): int
    {
        $points = [];
        foreach ($rows as $row) {
            $arrive = max($start, $row[$from]);
            $points[$arrive] = ($points[$arrive] ?? 0) + 1;
            if ($row[$until] !== null && $row[$until] < '9999-12-31') {
                $leave = (new \DateTimeImmutable($row[$until]))->modify('+1 day')->format('Y-m-d');
                $points[$leave] = ($points[$leave] ?? 0) - 1;
            }
        }
        ksort($points);
        $peak = $active = 0;
        foreach ($points as $change) {
            $active += $change;
            $peak = max($peak, $active);
        }
        return $peak;
    }

    public function end($resource, $id)
    {
        $identity = $this->manager();
        if (!$identity) return $this->failForbidden();
        $data = $this->request->getJSON(true);
        if (!is_array($data) || !$this->validateData($data, ['ends_on' => 'required|valid_date[Y-m-d]'])) {
            return $this->failValidationErrors(['ends_on' => 'Choose the final occupied date.']);
        }
        [$from, $until] = $resource === 'transport-assignments' ? ['valid_from', 'valid_until'] : ['starts_on', 'ends_on'];
        $db = db_connect();
        $key = ['tenant_id' => $identity['tenant_id'], 'id' => $id];
        $row = $db->table(self::TABLES[$resource])->where($key)->get()->getRowArray();
        if (!$row) return $this->failNotFound('Assignment not found.');
        $end = $data['ends_on'];
        if ($end < $row[$from]) return $this->failValidationErrors(['ends_on' => 'End date cannot precede the start date.']);
        if ($row[$until] === $end) return $this->respond(['ends_on' => $end]);
        $changed = $db->table(self::TABLES[$resource])->where($key)->groupStart()->where($until, null)
            ->orWhere($until . ' >', $end)->groupEnd()->update([$until => $end]);
        if (!$changed) return $this->failServerError('The end date could not be saved.');
        if (!$db->affectedRows()) return $this->fail(['ends_on' => 'The end date must shorten the current assignment.'], 409);
        return $this->respond(['ends_on' => $end]);
    }

    private function manager(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'], ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
