<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\ApiException;
use Bridge\Db;
use Bridge\Request;

/**
 * 被控端鉴权：UUID + Token 双因子。
 */
final class NodeAuthMiddleware
{
    public static function handle(Request $req, callable $next): void
    {
        $env = $req->envelope();
        $uuid = isset($env['uuid']) && is_scalar($env['uuid']) ? (string) $env['uuid'] : '';
        $token = isset($env['token']) && is_scalar($env['token']) ? (string) $env['token'] : '';

        if ($uuid === '' || $token === '') {
            throw ApiException::auth('被控端请求必须携带 uuid 与 token');
        }

        $node = Db::fetch('SELECT * FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
        if ($node === null) {
            throw ApiException::auth('节点未注册');
        }
        if (!hash_equals((string) $node['token'], $token)) {
            throw ApiException::auth('节点令牌无效');
        }
        if ((string) $node['status'] === 'banned') {
            throw ApiException::auth('节点已被封禁');
        }

        $req->setAttr('node', $node);
        $next($req);
    }
}
