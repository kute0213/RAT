<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\ApiException;
use Bridge\Auth;
use Bridge\Db;
use Bridge\Request;

/**
 * 管理员鉴权：Authorization: Bearer <JWT>，或信封 token 字段。
 */
final class AdminAuthMiddleware
{
    public static function handle(Request $req, callable $next): void
    {
        $token = self::extractToken($req);
        if ($token === '') {
            throw ApiException::auth('缺少管理员令牌');
        }

        $payload = Auth::verify($token);
        if ($payload === null) {
            throw ApiException::auth('令牌无效或已过期');
        }

        $username = (string) ($payload['sub'] ?? '');
        $admin = Db::fetch('SELECT id, username FROM admins WHERE username = ? LIMIT 1', [$username]);
        if ($admin === null) {
            throw ApiException::auth('管理员不存在');
        }

        $req->setAttr('admin', $admin);
        $req->setAttr('admin_token_payload', $payload);
        $next($req);
    }

    private static function extractToken(Request $req): string
    {
        $header = $req->header('authorization', '') ?? '';
        if (stripos($header, 'bearer ') === 0) {
            return trim(substr($header, 7));
        }
        $env = $req->envelope();
        $token = $env['token'] ?? '';
        return is_string($token) ? $token : '';
    }
}
