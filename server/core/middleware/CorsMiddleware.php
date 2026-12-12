<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\Request;

/**
 * 跨域与预检处理（前后端分离时前端可能独立部署）。
 */
final class CorsMiddleware
{
    public static function handle(Request $req, callable $next): void
    {
        $origin = $req->header('origin');
        if (!headers_sent()) {
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Timestamp');
            header('Access-Control-Max-Age: 86400');
            header('Vary: Origin');
            if ($origin !== null && $origin !== '') {
                header('Access-Control-Allow-Origin: ' . $origin);
            }
        }

        if ($req->method === 'OPTIONS') {
            http_response_code(204);
            return;
        }

        $next($req);
    }
}
