<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 管理员鉴权：HS256 JWT + bcrypt 密码。
 */
final class Auth
{
    private const TTL = 43200; // 12 小时

    /** @return array<string,mixed> JWT 载荷 */
    public static function login(string $username, string $password): array
    {
        $admin = Db::fetch('SELECT * FROM admins WHERE username = ? LIMIT 1', [$username]);
        if ($admin === null || !password_verify($password, (string) $admin['password_hash'])) {
            throw ApiException::auth('用户名或密码错误');
        }

        Db::execute('UPDATE admins SET last_login = ? WHERE id = ?', [Schema::now(), $admin['id']]);

        $token = self::issue($username);
        return [
            'token'      => $token,
            'expires_in' => self::TTL,
            'user'       => ['username' => $username],
        ];
    }

    public static function issue(string $username): string
    {
        $now = time();
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];
        $payload = [
            'sub' => $username,
            'iat' => $now,
            'exp' => $now + self::TTL,
            'jti' => bin2hex(random_bytes(8)),
            'iss' => 'ratbridge',
        ];

        $h = self::b64(json_encode($header, JSON_UNESCAPED_SLASHES) ?: '{}');
        $p = self::b64(json_encode($payload, JSON_UNESCAPED_SLASHES) ?: '{}');
        $sig = self::b64(hash_hmac('sha256', $h . '.' . $p, self::secret(), true));

        return $h . '.' . $p . '.' . $sig;
    }

    /** @return array<string,mixed>|null */
    public static function verify(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$h, $p, $sig] = $parts;

        $expected = self::b64(hash_hmac('sha256', $h . '.' . $p, self::secret(), true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }

        $payload = json_decode(self::unb64($p), true);
        if (!is_array($payload)) {
            return null;
        }
        if (($payload['iss'] ?? '') !== 'ratbridge') {
            return null;
        }
        if ((int) ($payload['exp'] ?? 0) < time()) {
            return null;
        }
        return $payload;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    public static function changePassword(string $username, string $old, string $new): void
    {
        $admin = Db::fetch('SELECT * FROM admins WHERE username = ? LIMIT 1', [$username]);
        if ($admin === null || !password_verify($old, (string) $admin['password_hash'])) {
            throw ApiException::auth('原密码错误');
        }
        if (strlen($new) < 8) {
            throw ApiException::param('新密码至少 8 位');
        }
        Db::execute('UPDATE admins SET password_hash = ? WHERE username = ?', [self::hashPassword($new), $username]);
    }

    private static function secret(): string
    {
        $secret = (string) Config::get('jwt_secret', '');
        return $secret !== '' ? $secret : 'ratbridge-insecure-default-secret';
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function unb64(string $encoded): string
    {
        $pad = strlen($encoded) % 4;
        if ($pad > 0) {
            $encoded .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
