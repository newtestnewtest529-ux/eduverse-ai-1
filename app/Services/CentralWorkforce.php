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
    private static function origin(): string
    {
        $origin = (string)LearningCompanion::setting('EDUVERSE_WORKFORCE_ORIGIN', '');
        $parts = parse_url($origin);
        // Only a deployment operator may set this HTTPS origin; no client-provided URLs or tokens.
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) ||
            !preg_match('/\A[a-zA-Z0-9.-]+\z/', $parts['host']) ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) ||
            isset($parts['fragment']) || isset($parts['port']) ||
            !in_array($parts['path'] ?? '', ['', '/'], true)) {
            throw self::unavailable();
        }
        return rtrim($origin, '/');
    }
    /** A navigation URL only. No connector credentials or customer data pass to the browser. */
    public static function assistedUrl(?string $workspace, string $status): ?string
    {
        if ($status !== 'active' || !$workspace || !self::workspaceId($workspace)) return null;
        try { return self::origin().'/?connect=1&workspace='.rawurlencode($workspace); }
        catch (\DomainException) { return null; }
    }
    public static function validToken(string $token): bool
    {
        return preg_match('/\A(?:wf_[A-Za-z0-9_-]{43}|wf2_[a-f0-9]{64})\z/', $token) === 1;
    }
    private static function credential(int $tenant, $db = null): ?array
    {
        $db = $db ?? db_connect();
        if (!$db->tableExists('ai_workforce_central_credentials')) return null;
        return $db->table('ai_workforce_central_credentials')->where('tenant_id',$tenant)->get()->getRowArray();
    }
    private static function key(): string
    {
        $key=base64_decode((string)LearningCompanion::setting('EDUVERSE_AI_CREDENTIAL_KEY',''),true);
        if (!is_string($key) || strlen($key)!==32 || !function_exists('openssl_encrypt'))
            throw new DomainException('Secure AI credential storage needs the existing platform encryption key.',503);
        return $key;
    }
    private static function aad(int $tenant,string $workspace,string $installation): string
    {
        return 'eduverse-workforce-installation-v1:'.$tenant.':'.$workspace.':'.$installation;
    }
    public static function seal(string $token,int $tenant,string $workspace,string $installation): string
    {
        if (!self::validToken($token) || !self::workspaceId($workspace) || !self::workspaceId($installation))
            throw self::unavailable();
        $nonce=random_bytes(12); $tag='';
        $cipher=openssl_encrypt($token,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$nonce,$tag,self::aad($tenant,$workspace,$installation));
        if ($cipher===false || strlen($tag)!==16) throw self::unavailable();
        return base64_encode($nonce.$tag.$cipher);
    }
    public static function open(string $value,int $tenant,string $workspace,string $installation): string
    {
        $raw=base64_decode($value,true);
        if (!is_string($raw) || strlen($raw)<29) throw self::unavailable();
        $token=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),self::aad($tenant,$workspace,$installation));
        if (!is_string($token) || !self::validToken($token)) throw self::unavailable();
        return $token;
    }
    private static function configuration(int $tenant): array
    {
        $origin=self::origin();
        $credential=self::credential($tenant);
        if ($credential) {
            $link=self::linkRow($tenant);
            if (!$link) throw self::unavailable();
            $token=self::open($credential['token_cipher'],$tenant,$link['workspace_id'],$credential['installation_id']);
        } else {
            // Existing manually provisioned installations continue to work.
            $token=(string)LearningCompanion::setting(self::tokenVariable($tenant),'');
        }
        if (!self::validToken($token)) throw self::unavailable();
        return [$origin,$token];
    }
    private static function request(int $tenant, string $endpoint, ?array $payload = null): array
    {
        [$origin,$token] = self::configuration($tenant);
        return self::http($origin,$endpoint,$token,$payload);
    }
    private static function http(string $origin,string $endpoint,?string $token,?array $payload=null): array
    {
        if (!function_exists('curl_init')) throw self::unavailable();
        $c = curl_init($origin.'/api/connect/v1/'.$endpoint);
        if ($c === false) throw self::unavailable();
        try {
            $headers = ['Accept: application/json'];
            if ($token!==null) $headers[]='Authorization: Bearer '.$token;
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
    private static function institution(int $tenant): array
    {
        $row=db_connect()->table('tenants')->select('id,name,slug')->where('id',$tenant)->get()->getRowArray();
        if (!$row) throw new DomainException('Institution not found.',404);
        return $row;
    }
    public static function connection(int $tenant): array
    {
        $institution=self::institution($tenant);
        $link=self::linkRow($tenant);
        $stored=self::credential($tenant);
        $ready=false;
        try { self::origin(); self::key(); $ready=function_exists('curl_init') && db_connect()->tableExists('ai_workforce_central_credentials'); } catch (\Throwable) {}
        return ['tenant_id'=>(int)$institution['id'],'name'=>$institution['name'],'slug'=>$institution['slug'],
            'external_ref'=>'eduverse:'.$tenant,'workspace_id'=>$link['workspace_id']??null,
            'status'=>$link['status']??'unlinked','installation_id'=>$stored['installation_id']??null,
            'credential_source'=>$stored?'encrypted':($link?'legacy':'none'),
            'pairing_ready'=>$ready,'enforcement_enabled'=>self::enabled(),
            'assisted_url'=>self::assistedUrl($link['workspace_id']??null,$link['status']??'unlinked')];
    }
    private static function snapshot(int $tenant,$db): array
    {
        return [$db->table('ai_workforce_central_links')->where('tenant_id',$tenant)->get()->getRowArray(),self::credential($tenant,$db)];
    }
    private static function commit(int $tenant,array $snapshot,array $identity,string $action,callable $write): void
    {
        $db=db_connect(); $done=false;
        if (!$db->transBegin()) throw self::unavailable();
        try {
            if (!$db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$tenant])->getRowArray())
                throw new DomainException('Institution not found.',404);
            // Lock link row to serialize with the legacy CLI as well.
            $db->query('SELECT tenant_id FROM ai_workforce_central_links WHERE tenant_id=? FOR UPDATE',[$tenant]);
            if (self::snapshot($tenant,$db)!==$snapshot)
                throw new DomainException('Connection changed. Refresh and generate a new code if needed.',409);
            $write($db);
            LearningDelivery::audit($identity,$tenant,$action);
            $done=$db->transStatus() && $db->transCommit();
            if (!$done) throw self::unavailable();
        } finally { if (!$done) $db->transRollback(); }
    }
    public static function pair(int $tenant,string $code,array $identity): array
    {
        self::institution($tenant);
        if (!preg_match('/\Awfp_[A-Za-z0-9_-]{43}\z/',$code))
            throw new DomainException('Enter a valid one-time pairing code.',400);
        $db=db_connect();
        // Check local prerequisites before consuming a one-time code.
        if (!$db->tableExists('ai_workforce_central_credentials')) throw new DomainException('Run the Workforce credential migration first.',503);
        self::key(); $origin=self::origin();
        $snapshot=self::snapshot($tenant,$db);
        $ref='eduverse:'.$tenant;
        $r=self::http($origin,'pair',null,['code'=>$code,'type'=>'eduverse','external_ref'=>$ref]);
        $workspace=$r['business_id']??''; $install=$r['installation_id']??''; $token=$r['token']??'';
        if (!is_string($workspace)||!self::workspaceId($workspace)||!is_string($install)||!self::workspaceId($install)||
            !is_string($token)||!self::validToken($token)||($r['type']??null)!=='eduverse'||($r['external_ref']??null)!==$ref||
            ($r['scopes']??null)!==['policy:read','usage:reserve']) throw self::unavailable();
        if ($snapshot[0] && $snapshot[0]['workspace_id']!==$workspace)
            throw new DomainException('This code is for a different central workspace. Existing connection was not changed.',409);
        $policy=self::http($origin,'policy',$token);
        if (($policy['business_id']??null)!==$workspace || ($policy['status']??null)!=='active' || !is_array($policy['offers']??null))
            throw self::unavailable();
        // Rotation of active connections also checks entitlement before replacing the old token.
        if (($snapshot[0]['status']??null)==='active') self::verifyPolicy($policy,$workspace);
        $cipher=self::seal($token,$tenant,$workspace,$install);
        self::commit($tenant,$snapshot,$identity,'workforce_connection_paired',function($db)use($tenant,$snapshot,$workspace,$install,$cipher){
            $time=gmdate('Y-m-d H:i:s');
            if (!$snapshot[0] && !$db->table('ai_workforce_central_links')->insert(['tenant_id'=>$tenant,'workspace_id'=>$workspace,'status'=>'paused','updated_at'=>$time]))
                throw self::unavailable();
            $row=['installation_id'=>$install,'token_cipher'=>$cipher,'updated_at'=>$time];
            $ok=$snapshot[1]?$db->table('ai_workforce_central_credentials')->where('tenant_id',$tenant)->update($row):
                $db->table('ai_workforce_central_credentials')->insert(['tenant_id'=>$tenant,'created_at'=>$time]+$row);
            if (!$ok) throw self::unavailable();
        });
        return self::connection($tenant);
    }
    public static function setStatus(int $tenant,string $status,array $identity): array
    {
        if (!in_array($status,['active','paused'],true)) throw new DomainException('Unsupported status.',400);
        self::institution($tenant);
        $snapshot=self::snapshot($tenant,db_connect());
        if (!$snapshot[0]) throw new DomainException('Pair an installation first.',409);
        if ($status==='active') self::inspect($tenant,$snapshot[0]['workspace_id']);
        self::commit($tenant,$snapshot,$identity,'workforce_connection_'.$status,function($db)use($tenant,$status){
            if (!$db->table('ai_workforce_central_links')->where('tenant_id',$tenant)->update(['status'=>$status,'updated_at'=>gmdate('Y-m-d H:i:s')]))
                throw self::unavailable();
        });
        return self::connection($tenant);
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
