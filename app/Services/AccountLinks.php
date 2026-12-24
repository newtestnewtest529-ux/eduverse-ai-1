<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

final class AccountLinks
{
    public const INVITE = 'invitation';
    public const RESET = 'password_reset';
    public const VERIFY = 'email_verification';

    public static function issue(BaseConnection $db, int $user, string $purpose): string
    {
        $now = gmdate('Y-m-d H:i:s');
        $token = bin2hex(random_bytes(32));
        if (!$db->table('identity_tokens')->where(['user_id' => $user, 'purpose' => $purpose, 'consumed_at' => null])
            ->update(['consumed_at' => $now])
            || !$db->table('identity_tokens')->insert([
                'user_id' => $user, 'token_hash' => hash('sha256', $token), 'purpose' => $purpose,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + ($purpose === self::INVITE ? 172800 : 1800)), 'created_at' => $now,
            ])) throw new RuntimeException('The account link could not be issued.');
        return $token;
    }

    public static function invalidate(BaseConnection $db, string $token): void
    {
        $db->table('identity_tokens')->where('token_hash', hash('sha256', $token))->update(['consumed_at' => gmdate('Y-m-d H:i:s')]);
    }
}
