<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\ApiException;
use Bridge\Config;
use Bridge\Request;

/**
 * 强制 HTTPS（配置 force_https 打开时）。
 */
final class HttpsMiddleware
{
    public static function handle(Request $req, callable $next): void
    {
        if ((bool) Config::get('force_https', false) && !$req->isHttps()) {
            throw new ApiException(ApiException::SIGN_INVALID, '必须使用 HTTPS 访问', 403);
        }
        $next($req);
    }
}
