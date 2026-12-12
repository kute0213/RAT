<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\ApiException;
use Bridge\Request;

/**
 * 统一信封校验：ver / type / ts。
 */
final class EnvelopeMiddleware
{
    public const WINDOW = 300; // 秒

    public static function handle(Request $req, callable $next): void
    {
        $env = $req->envelope();

        if (($env['ver'] ?? '') !== '1.0') {
            throw new ApiException(ApiException::PARAM_ERROR, '协议版本 ver 必须为 1.0', 400);
        }

        $type = $env['type'] ?? '';
        if (!is_string($type) || $type === '') {
            throw new ApiException(ApiException::PARAM_ERROR, '请求缺少 type 字段', 400);
        }

        if ($req->attr('enforce_ts', true) === true) {
            $ts = $env['ts'] ?? ($req->query['ts'] ?? null);
            $ts = is_numeric($ts) ? (int) $ts : 0;
            if ($ts <= 0) {
                throw new ApiException(ApiException::SIGN_INVALID, '请求缺少时间戳 ts', 401);
            }
            if (abs(time() - $ts) > self::WINDOW) {
                throw new ApiException(ApiException::SIGN_INVALID, '时间戳超出允许窗口（±5 分钟）', 401);
            }
        }

        $next($req);
    }
}
