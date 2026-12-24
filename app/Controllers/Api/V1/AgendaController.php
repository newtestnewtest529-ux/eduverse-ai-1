<?php

namespace App\Controllers\Api\V1;

use App\Services\AgendaActivities;
use App\Services\AgendaEmail;
use App\Services\AgendaCalendar;
use App\Services\AccountMail;
use App\Services\AuthService;
use App\Services\ClassSessionTime;
use App\Services\InstitutionProfile;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\RESTful\ResourceController;
use DateTimeImmutable;
use DateTimeZone;

final class AgendaController extends ResourceController
{
    protected $format = 'json';
    private const PAGE_SIZE = 20;

    public function index()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone($db, $tenant));
        $requested = $this->request->getGet('start');
        $start = $requested === null ? new DateTimeImmutable('today', $zone)
            : (is_string($requested) ? DateTimeImmutable::createFromFormat('!Y-m-d', $requested, $zone) : false);
        if (!$start || ($requested !== null && $start->format('Y-m-d') !== $requested)
            || $start->format('Y') < '1001' || $start->format('Y') > '9998') {
            return $this->failValidationErrors(['start' => 'Choose a valid start date.']);
        }
        $days = $this->request->getGet('days') ?? '7';
        $kind = $this->request->getGet('kind') ?? 'all';
        if (!in_array($days, ['7', '30'], true) || !in_array($kind, ['all', ...AgendaActivities::KINDS], true)) {
            return $this->failValidationErrors(['kind' => 'Choose an activity type and a 7- or 30-day view.']);
        }
        $end = $start->modify('+' . $days . ' days')->setTime(0, 0);
        $queries = AgendaActivities::window($identity, $start, $end, $kind);
        $result = $this->page($queries, $start, $end);
        $result['meta'] += ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'), 'days' => (int) $days];
        return $this->respond($result);
    }

    public function calendarStatus()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        $db = db_connect();
        $row = $db->table('tenants t')->select('t.calendar_access,k.created_at')
            ->join('agenda_subscriptions k', 'k.tenant_id=t.id AND k.user_id=' . (int) $identity['user_id'], 'left')
            ->where('t.id', $identity['tenant_id'])->get()->getRowArray();
        $allowed = ($row['calendar_access'] ?? null) === 'enabled';
        $createdAt = $allowed ? $row['created_at'] : null;
        return $this->respond(['active' => $createdAt !== null, 'created_at' => $createdAt, 'allowed' => $allowed]);
    }

    public function createCalendar()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        $db = db_connect();
        if (!$db->transBegin()) return $this->failServerError('The calendar link could not be created.');
        $committed = false;
        try {
            $tenant = $db->query("SELECT id,calendar_access FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE",
                [$identity['tenant_id']])->getRowArray();
            $user = $db->query("SELECT id FROM users WHERE id=? AND tenant_id=? AND status='active' LOCK IN SHARE MODE",
                [$identity['user_id'], $identity['tenant_id']])->getRowArray();
            // Check the session under the same locks used by password reset and workspace suspension.
            $current = (new AuthService())->authenticate($this->request);
            if (!$tenant || !$user || !$current) return $this->failUnauthorized();
            if (!AgendaActivities::supportedRole($current)) return $this->failForbidden();
            if ($tenant['calendar_access'] !== 'enabled') return $this->failForbidden('Calendar subscriptions are disabled for this workspace.');
            $token = bin2hex(random_bytes(32));
            $createdAt = gmdate(AgendaActivities::FORMAT);
            $db->table('agenda_subscriptions')->upsert([
                'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'],
                'token_hash' => hash('sha256', $token), 'created_at' => $createdAt,
            ]);
            $committed = $db->transStatus() && $db->transCommit();
            return $committed
                ? $this->respondCreated(['active' => true, 'created_at' => $createdAt, 'path' => '/calendar/' . $token . '.ics'])
                : $this->failServerError('The calendar link could not be created.');
        } finally {
            if (!$committed) $db->transRollback();
        }
    }

    public function revokeCalendar()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!$this->subscription($identity)->delete()) return $this->failServerError('The calendar link could not be revoked.');
        return $this->respond(['active' => false, 'created_at' => null]);
    }

    public function calendarFeed(string $token)
    {
        $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('Referrer-Policy', 'no-referrer')->setHeader('X-Robots-Tag', 'noindex, nofollow');
        $identity = db_connect()->table('agenda_subscriptions k')
            ->select('k.tenant_id,k.user_id,m.role')
            ->join('tenants t', 't.id=k.tenant_id')
            ->join('users u', 'u.id=k.user_id AND u.tenant_id=k.tenant_id')
            ->join('tenant_memberships m', 'm.user_id=k.user_id AND m.tenant_id=k.tenant_id')
            ->where(['k.token_hash' => hash('sha256', $token), 't.access_status' => 'active', 't.calendar_access' => 'enabled', 'u.status' => 'active'])
            ->orderBy('m.id')->get(1)->getRowArray();
        if (!$identity || !AgendaActivities::supportedRole($identity)) return $this->failNotFound('Calendar unavailable.');
        $zone = new DateTimeZone(InstitutionProfile::scheduleTimezone(db_connect(), (int) $identity['tenant_id']));
        $start = new DateTimeImmutable('today', $zone);
        $end = $start->modify('+' . AgendaCalendar::DAYS . ' days')->setTime(0, 0);
        $query = AgendaActivities::combine(AgendaActivities::window($identity, $start, $end, 'all'))->orderBy('event_at')->orderBy('kind')->orderBy('event_id');
        $calendar = AgendaCalendar::render($query->get()->getResultArray(), (int) $identity['tenant_id'], $zone);
        return $this->response->setContentType('text/calendar')->setHeader('Content-Disposition', 'inline; filename="eduverse-agenda.ics"')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($calendar);
    }

    private function subscription(array $identity): BaseBuilder
    {
        return db_connect()->table('agenda_subscriptions')->where([
            'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'],
        ]);
    }

    public function reminders()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        $preferences = AgendaActivities::preferences($identity);
        [$queries, $now, $end] = AgendaActivities::due($identity, $preferences, new DateTimeImmutable('now', new DateTimeZone('UTC')));
        return $this->respond($this->page($queries, $now, $end) + ['preferences' => $preferences]);
    }

    public function saveReminderPreferences()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        try {
            $payload = $this->request->getJSON(true);
        } catch (HTTPException) {
            $payload = null;
        }
        if (!is_array($payload) || array_diff_key($payload, AgendaActivities::REMINDER_TYPES)) {
            return $this->failValidationErrors(['preferences' => 'Send settings for sessions, assignments, exams, and quizzes.']);
        }
        $values = [];
        $savedAt = gmdate(AgendaActivities::FORMAT);
        foreach (AgendaActivities::REMINDER_TYPES as $kind => $type) {
            if (in_array($kind, ['quiz', 'exam_close', 'quiz_close'], true) && !array_key_exists($kind, $payload)) continue;
            $lead = $payload[$kind] ?? null;
            if (!in_array($lead, AgendaActivities::LEAD_TIMES, true)) {
                return $this->failValidationErrors([$kind => 'Choose Off, 15 minutes, 1 hour, or 24 hours.']);
            }
            $values[] = [
                'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'], 'channel' => 'in_app',
                'notification_type' => $type, 'enabled' => (int) ($lead > 0), 'lead_minutes' => $lead, 'updated_at' => $savedAt,
            ];
        }
        if (db_connect()->table('notification_preferences')->upsertBatch($values) === false) {
            return $this->failServerError('Reminder preferences could not be saved.');
        }
        return $this->respond(['preferences' => array_intersect_key($payload, AgendaActivities::REMINDER_TYPES)]);
    }

    private function identity(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        return (new AuthService())->authenticate($this->request);
    }

    public function reminderEmail()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        $preference = AgendaEmail::preference($identity)->select('enabled')->get()->getRowArray();
        return $this->respond(['enabled' => (bool) ($preference['enabled'] ?? false),
            'available' => AccountMail::available(), 'verified' => AgendaEmail::verified($identity)]);
    }

    public function saveReminderEmail()
    {
        $identity = $this->identity();
        if (!$identity) return $this->failUnauthorized();
        if (!AgendaActivities::supportedRole($identity)) return $this->failForbidden();
        try {
            $payload = $this->request->getJSON(true);
        } catch (HTTPException) {
            $payload = null;
        }
        if (!is_array($payload) || array_keys($payload) !== ['enabled'] || !is_bool($payload['enabled'])) {
            return $this->failValidationErrors(['enabled' => 'Choose whether to receive email reminders.']);
        }
        $enabled = $payload['enabled'];
        if ($enabled && !AccountMail::available()) return $this->fail('Email reminders are unavailable.', 503);
        if ($enabled && !AgendaEmail::verified($identity)) return $this->failForbidden('Confirm your email address before enabling reminders.');
        $saved = db_connect()->table('notification_preferences')->upsert(AgendaEmail::preferenceKey($identity) + [
            'enabled' => (int) $enabled, 'updated_at' => gmdate(AgendaActivities::FORMAT),
        ]);
        return $saved ? $this->respond(['enabled' => $enabled]) : $this->failServerError('Email preference could not be saved.');
    }

    private function page(array $queries, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $rawPage = $this->request->getGet('page');
        $page = is_string($rawPage) ? max(1, min(100000, (int) $rawPage)) : 1;
        $meta = ['timezone' => $start->getTimezone()->getName(), 'page' => $page, 'per_page' => self::PAGE_SIZE, 'total' => 0];
        if (!$queries) return ['data' => [], 'meta' => $meta];
        $visible = AgendaActivities::combine($queries);
        $total = $visible->countAllResults(false);
        $items = $visible->orderBy(AgendaActivities::localOrder($start, $end), 'ASC', false)
            ->orderBy('event_at')->orderBy('kind')->orderBy('event_id')
            ->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        $utc = new DateTimeZone('UTC');
        $zone = $start->getTimezone();
        foreach ($items as &$item) {
            $legacy = (bool) $item['legacy_local'];
            $item['local_at'] = $legacy ? $item['event_at']
                : (new DateTimeImmutable($item['event_at'], $utc))->setTimezone($zone)->format(AgendaActivities::FORMAT);
            $item['local_end'] = $item['end_at'] === null || $legacy ? $item['end_at']
                : (new DateTimeImmutable($item['end_at'], $utc))->setTimezone($zone)->format(AgendaActivities::FORMAT);
            $item['id'] = (int) $item['event_id'];
            $item['course_id'] = isset($item['course_id']) ? (int) $item['course_id'] : null;
            $item['all_day'] = $item['kind'] === 'holiday';
            $item['start_date'] = $item['all_day'] ? substr($item['local_at'], 0, 10) : null;
            $item['end_date'] = $item['all_day'] ? substr($item['local_end'], 0, 10) : null;
            $startUtc = $legacy ? ClassSessionTime::utc($item['event_at'], $zone) : $item['event_at'];
            $endUtc = $item['end_at'] === null ? null : ($legacy ? ClassSessionTime::utc($item['end_at'], $zone) : $item['end_at']);
            $item['starts_at'] = !$item['all_day'] && $startUtc !== null ? (new DateTimeImmutable($startUtc, $utc))->format(DATE_RFC3339) : null;
            $item['ends_at'] = !$item['all_day'] && $endUtc !== null ? (new DateTimeImmutable($endUtc, $utc))->format(DATE_RFC3339) : null;
            $item['resource'] = ['type' => str_replace('_close', '', $item['kind']), 'id' => $item['id']];
            unset($item['event_id'], $item['event_at'], $item['end_at'], $item['legacy_local']);
        }
        unset($item);
        $meta['total'] = $total;
        return ['data' => $items, 'meta' => $meta];
    }
}
