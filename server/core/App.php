<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 应用入口：静态资源直出 + 路由分发 + 统一异常兜底。
 */
final class App
{
    private const MIME = [
        'html' => 'text/html; charset=utf-8',
        'css'  => 'text/css; charset=utf-8',
        'js'   => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'svg'  => 'image/svg+xml',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'ico'  => 'image/x-icon',
        'woff2' => 'font/woff2',
    ];

    public static function run(): void
    {
        if (self::serveStatic()) {
            return;
        }

        try {
            $req = Request::capture();

            if (!Config::installed() && !str_starts_with($req->path, '/api/system/')) {
                Response::error(ApiException::NOT_INSTALLED, '服务尚未安装，请访问 /install.php', 503);
                return;
            }

            Router::load(Bootstrap::root() . '/core/config/routes.php');

            \Bridge\Middleware\CorsMiddleware::handle($req, static function (Request $r): void {
                \Bridge\Middleware\HttpsMiddleware::handle($r, static function (Request $r2): void {
                    Router::dispatch($r2);
                });
            });
        } catch (ApiException $e) {
            Response::error($e->getCode(), $e->getMessage(), $e->http);
        } catch (\Throwable $e) {
            Logger::error('uncaught exception', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ]);
            Response::error(ApiException::INTERNAL, '服务器内部错误', 500);
        }
    }

    /**
     * 控制端静态资源直出（兼容 Apache 与 php -S）。
     */
    private static function serveStatic(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return false;
        }

        $base = self::basePath();
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }

        if (!is_string($path) || $path === '') {
            return false;
        }
        if (str_starts_with($path, '/api/')) {
            return false;
        }

        $public = Bootstrap::root() . '/public';

        if ($path === '/' || $path === '/index.html') {
            self::emit($public . '/index.html', 'html');
            return true;
        }

        if (!preg_match('#^/(css|js|assets)/[A-Za-z0-9_\-./]+$#', $path)) {
            return false;
        }

        $file = realpath($public . $path);
        $root = realpath($public);
        if ($file === false || $root === false || !str_starts_with($file, $root) || !is_file($file)) {
            return false;
        }

        self::emit($file, strtolower(pathinfo($file, PATHINFO_EXTENSION)));
        return true;
    }

    private static function basePath(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (!str_ends_with($script, '.php')) {
            return '';
        }
        $dir = rtrim(dirname($script), '/');
        return ($dir === '' || $dir === '/' || $dir === '.') ? '' : $dir;
    }

    private static function emit(string $file, string $ext): void
    {
        if (!is_file($file)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'not found';
            return;
        }
        if (!headers_sent()) {
            header('Content-Type: ' . (self::MIME[$ext] ?? 'application/octet-stream'));
            header('Cache-Control: no-cache');
            header('X-Content-Type-Options: nosniff');
        }
        readfile($file);
    }
}
