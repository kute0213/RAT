<?php
declare(strict_types=1);

namespace Bridge\Middleware;

use Bridge\ApiException;
use Bridge\Bootstrap;
use Bridge\Request;

/**
 * 简单文件滑动窗口限流：按 IP + 路由键。
 */
final class RateLimitMiddleware
{
    public const DEFAULT_LIMIT = 240; // 次 / 分钟
    public const WINDOW = 60;

    public static function handle(Request $req, callable $next): void
    {
        $limit = (int) $req->attr('rate_limit', 0);
        if ($limit <= 0) {
            $limit = self::DEFAULT_LIMIT;
        }

        $key = preg_replace('/[0-9]+/', ':id', $req->path) ?? $req->path;
        $file = Bootstrap::root() . '/storage/cache/rl-' . md5($req->ip() . '|' . $key) . '.json';
        $now = time();

        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            $next($req);
            return;
        }

        try {
            if (!flock($fh, LOCK_EX)) {
                $next($req);
                return;
            }
            $raw = stream_get_contents($fh);
            $hits = json_decode((string) $raw, true);
            if (!is_array($hits)) {
                $hits = [];
            }
            $hits = array_values(array_filter($hits, static fn ($t) => is_int($t) && $t > $now - self::WINDOW));

            if (count($hits) >= $limit) {
                flock($fh, LOCK_UN);
                fclose($fh);
                throw new ApiException(ApiException::RATE_LIMITED, '请求过于频繁，请稍后再试', 429);
            }

            $hits[] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($hits));
            fflush($fh);
            flock($fh, LOCK_UN);
        } finally {
            if (is_resource($fh)) {
                fclose($fh);
            }
        }

        $next($req);
    }
}
