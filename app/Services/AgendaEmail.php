<?php

namespace App\Services;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

final class AgendaEmail
{
    private const TYPE = 'agenda_delivery';
    private const VERIFIED_ACTIONS = ['account.invitation_accepted', 'account.password_reset', 'account.email_verified'];

    public static function preference(array $identity): BaseBuilder
    {
        return db_connect()->table('notification_preferences')->where(self::preferenceKey($identity));
    }

    public static function preferenceKey(array $identity): array
    {
        return [
            'tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id'],
            'channel' => 'email', 'notification_type' => self::TYPE,
        ];
    }

    public static function verified(array $identity): bool
    {
        return db_connect()->table('audit_logs')->select('id')
            ->where(['tenant_id' => $identity['tenant_id'], 'entity_id' => $identity['user_id'], 'entity_type' => 'user'])
            ->whereIn('action', self::VERIFIED_ACTIONS)->get(1)->getRowArray() !== null;
    }

    public static function dispatch(BaseConnection $db): int
    {
        if (!AccountMail::available() || !$db->tableExists('agenda_email_deliveries')) return 0;
        $lock = "CONCAT('eduverse-agenda-email-',LEFT(SHA2(DATABASE(),256),40))";
        $locked = $db->query("SELECT GET_LOCK($lock,0) AS acquired")->getRowArray();
        if (empty($locked['acquired'])) return 0;
        try {
            $lastId = 0;
            $sent = 0;
            while ($recipients = self::recipients($db, $lastId)) {
                foreach ($recipients as $identity) {
                    $lastId = (int) $identity['preference_id'];
                    if (self::sendDue($db, $identity)) $sent++;
                }
            }
            $db->table('agenda_email_deliveries')->where('claimed_at <', gmdate(AgendaActivities::FORMAT, time() - 30 * 86400))->delete();
            return $sent;
        } finally {
            $db->query("SELECT RELEASE_LOCK($lock)");
        }
    }

    private static function recipients(BaseConnection $db, int $after): array
    {
        return $db->table('notification_preferences p')->select('p.id AS preference_id,p.tenant_id,p.user_id,u.email,t.slug,m.role')
            ->join('tenants t', 't.id=p.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->join('tenant_memberships m', 'm.user_id=p.user_id AND m.tenant_id=p.tenant_id')
            ->where(['p.channel' => 'email', 'p.notification_type' => self::TYPE, 'p.enabled' => 1,
                't.access_status' => 'active', 'u.status' => 'active'])
            ->where('m.id = (SELECT MIN(primary_membership.id) FROM tenant_memberships primary_membership
                WHERE primary_membership.user_id=p.user_id AND primary_membership.tenant_id=p.tenant_id)', null, false)
            ->where('p.id >', $after)->orderBy('p.id')->get(100)->getResultArray();
    }

    private static function sendDue(BaseConnection $db, array $identity): bool
    {
        if (!AgendaActivities::supportedRole($identity) || !self::verified($identity)) return false;
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        [$queries] = AgendaActivities::due($identity, AgendaActivities::preferences($identity), $now);
        if (!$queries) return false;
        $events = AgendaActivities::combine($queries)
            ->select('activities.kind,activities.event_id,activities.event_at')
            ->join('agenda_email_deliveries d',
                'd.kind=activities.kind AND d.event_id=activities.event_id AND d.event_at=activities.event_at'
                . ' AND d.tenant_id=' . (int) $identity['tenant_id'] . ' AND d.user_id=' . (int) $identity['user_id'], 'left')
            ->where('d.user_id', null)->get()->getResultArray();
        if (!$events || !self::canSend($db, $identity)) return false;

        $keys = ['tenant_id' => $identity['tenant_id'], 'user_id' => $identity['user_id']];
        $claims = array_map(fn (array $event) => $keys + $event + [
            'claimed_at' => $now->format(AgendaActivities::FORMAT), 'status' => 'claimed',
        ], $events);
        $db->transStart();
        $db->table('agenda_email_deliveries')->insertBatch($claims);
        if (!$db->transComplete()) throw new RuntimeException('Agenda email claims could not be saved.');
        // Keep a durable claim if SMTP acceptance is uncertain, since retrying could send a duplicate.
        $sent = false;
        try {
            $sent = AccountMail::agendaReminder($identity['email'], $identity['slug'], count($claims));
        } catch (Throwable) {
            // Do not log SMTP details or recipient information.
        }
        if (!$sent) log_message('error', 'Agenda reminder email delivery failed.');
        $statuses = array_map(fn (array $event) => $keys + $event + ['status' => $sent ? 'sent' : 'failed'], $events);
        $db->table('agenda_email_deliveries')->updateBatch($statuses, ['tenant_id', 'user_id', 'kind', 'event_id', 'event_at']);
        return $sent;
    }

    private static function canSend(BaseConnection $db, array $identity): bool
    {
        return $db->table('notification_preferences p')->select('p.id')
            ->join('tenants t', 't.id=p.tenant_id')
            ->join('users u', 'u.id=p.user_id AND u.tenant_id=p.tenant_id')
            ->where(['p.id' => $identity['preference_id'], 'p.enabled' => 1, 't.access_status' => 'active',
                'u.status' => 'active', 'u.email' => $identity['email']])->get(1)->getRowArray() !== null;
    }
}
