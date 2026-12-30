<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/** Server-only connection to the independent Workforce control plane (V1 or V2). */
final class CentralWorkforce
{
    public const OFFER = 'learning_companion';
    public static function enabled(): bool
    {
        return LearningCompanion::setting('EDUVERSE_WORKFORCE_ENABLED', 'no') === 'yes';
    }
    public static function workspaceId(string $id): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/', $id) === 1;
    }
    public static function tokenVariable(int $tenant): string
    {
        return 'EDUVERSE_WORKFORCE_TOKEN_'.$tenant;
    }
    private static function unavailable(): DomainException
    {
        return new DomainException('Central AI access is temporarily unavailable. Your teacher is still available.', 503);
    }
    private static function configuration(int $tenant): array
    {
        $origin = (string)LearningCompanion::setting('EDUVERSE_WORKFORCE_ORIGIN', '');
        $token = (string)LearningCompanion::setting(self::tokenVariable($tenant), '');
        $parts = parse_url($origin);
        // Only a deployment operator may set this HTTPS origin; no client-provided URLs or tokens.
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) ||
            !preg_match('/\A[a-zA-Z0-9.-]+\z/', $parts['host']) ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) ||
            isset($parts['fragment']) || isset($parts['port']) ||
            !in_array($parts['path'] ?? '', ['', '/'], true) ||
            !preg_match('/\A(?:wf_[A-Za-z0-9_-]{43}|wf2_[a-f0-9]{64})\z/', $token)) {
            throw self::unavailable();
        }
        return [rtrim($origin, '/'), $token];
    }
    private static function request(int $tenant, string $endpoint, ?array $payload = null): array
    {
        [$origin,$token] = self::configuration($tenant);
        if (!function_exists('curl_init')) throw self::unavailable();
        $c = curl_init($origin.'/api/connect/v1/'.$endpoint);
        if ($c === false) throw self::unavailable();
        try {
            $headers = ['Accept: application/json', 'Authorization: Bearer '.$token];
            $options = [CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8, CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2];
            if ($payload !== null) {
                $headers[] = 'Content-Type: application/json';
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
            }
            $options[CURLOPT_HTTPHEADER] = $headers;
            if (!curl_setopt_array($c, $options)) throw self::unavailable();
            $raw = curl_exec($c);
            $status = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
            if (!is_string($raw) || strlen($raw)>262144 || $status<200 || $status>=300)
                throw self::unavailable();
            $response = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($response) || array_is_list($response)) throw self::unavailable();
            return $response;
        } catch (\Throwable) {
            // Never log URLs with credentials, response bodies, tokens, or learner content.
            throw self::unavailable();
        } finally {
            curl_close($c);
        }
    }
    public static function verifyPolicy(array $response, string $expectedWorkspace): array
    {
        if (!self::workspaceId($expectedWorkspace) || ($response['business_id'] ?? null) !== $expectedWorkspace ||
            !is_array($response['offers'] ?? null)) throw self::unavailable();
        if (($response['status'] ?? null) !== 'active')
            throw new DomainException('Central AI workspace is paused. Your teacher is still available.',403);
        foreach ($response['offers'] as $offer) {
            if (!is_array($offer) || ($offer['offer_key'] ?? null) !== self::OFFER) continue;
            if (($offer['kind'] ?? null) !== 'external' || !is_array($offer['policy'] ?? null))
                throw self::unavailable();
            $policy = $offer['policy'];
            if (($policy['allowed'] ?? null) !== true)
                throw new DomainException('Central AI access is not currently granted.',403);
            if (!is_int($policy['remaining_today'] ?? null)) throw self::unavailable();
            if ($policy['remaining_today'] < 1)
                throw new DomainException('The central AI allowance is used for today.',429);
            return $policy;
        }
        throw self::unavailable();
    }
    public static function verifyReservation(array $response): string
    {
        if (($response['duplicate'] ?? null) === true)
            throw new DomainException('This AI request has already been reserved. Check your study history.',409);
        if (($response['allowed'] ?? null) === false && ($response['duplicate'] ?? null) === false)
            throw new DomainException('Central AI access or allowance is unavailable.',429);
        if (($response['allowed'] ?? null) !== true || ($response['duplicate'] ?? null) !== false ||
            !is_string($response['receipt_id'] ?? null) || !self::workspaceId($response['receipt_id']))
            throw self::unavailable();
        return $response['receipt_id'];
    }
    public static function inspect(int $tenant, string $workspace): array
    {
        return self::verifyPolicy(self::request($tenant,'policy'),$workspace);
    }
    public static function linkRow(int $tenant): ?array
    {
        return db_connect()->table('ai_workforce_central_links')->where('tenant_id',$tenant)->get()->getRowArray();
    }
    /** Called within the existing local authorization/turn transaction. No network I/O. */
    public static function prepare($db, int $tenant, int $turn): void
    {
        if (!self::enabled()) return;
        $link = $db->table('ai_workforce_central_links')->where('tenant_id',$tenant)->get()->getRowArray();
        if (!$link) return; // unlinked institutions continue their existing local flow
        if ($link['status'] !== 'active') throw new DomainException('Central AI access is paused.',403);
        self::configuration($tenant);
        if (!self::workspaceId($link['workspace_id'])) throw self::unavailable();
        if (!$db->table('ai_workforce_central_reservations')->insert([
            'turn_id'=>$turn, 'workspace_id'=>$link['workspace_id'],
            'event_key'=>bin2hex(random_bytes(32)), 'created_at'=>gmdate('Y-m-d H:i:s')
        ])) throw self::unavailable();
    }
    /** Called after the local transaction commits and before any model execution. */
    public static function reserve(int $tenant, int $turn): void
    {
        if (!self::enabled()) return;
        $link = self::linkRow($tenant);
        if (!$link) return;
        $db = db_connect();
        $record = $db->table('ai_workforce_central_reservations r')
            ->select('r.*')->join('companion_turns t','t.id=r.turn_id')
            ->where(['r.turn_id'=>$turn,'t.tenant_id'=>$tenant,'t.status'=>'pending'])->get()->getRowArray();
        if ($link['status'] !== 'active' || !$record || $record['receipt_id'] !== null ||
            $record['workspace_id'] !== $link['workspace_id']) throw self::unavailable();
        self::inspect($tenant,$record['workspace_id']); // verifies token belongs to the mapped workspace
        $receipt = self::verifyReservation(self::request($tenant,'reserve',[
            'offer_key'=>self::OFFER,'event_key'=>$record['event_key'],'units'=>1
        ]));
        if (!$db->table('ai_workforce_central_reservations')->where(['turn_id'=>$turn,'receipt_id'=>null])
            ->update(['receipt_id'=>$receipt,'reserved_at'=>gmdate('Y-m-d H:i:s')]) || $db->affectedRows() !== 1)
            throw self::unavailable();
    }
}
