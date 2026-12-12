<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 统一 JSON 响应信封。
 */
final class Response
{
    public static function ok(mixed $data = null, string $msg = 'ok'): void
    {
        self::send(200, [
            'ver'  => '1.0',
            'ok'   => true,
            'code' => 0,
            'msg'  => $msg,
            'ts'   => time(),
            'data' => $data,
        ]);
    }

    public static function error(int $code, string $msg, int $http = 400): void
    {
        self::send($http, [
            'ver'  => '1.0',
            'ok'   => false,
            'code' => $code,
            'msg'  => $msg,
            'ts'   => time(),
            'data' => null,
        ]);
    }

    /** @param array<string,mixed> $body */
    private static function send(int $http, array $body): void
    {
        if (!headers_sent()) {
            http_response_code($http);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function streamFile(string $path, string $downloadName = ''): void
    {
        if (!is_file($path)) {
            throw ApiException::notFound('file not found');
        }
        if (!headers_sent()) {
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . (string) filesize($path));
            $safe = $downloadName !== '' ? $downloadName : basename($path);
            $safe = str_replace(['"', "\r", "\n"], '', $safe);
            header('Content-Disposition: attachment; filename="' . $safe . '"');
            header('X-Content-Type-Options: nosniff');
        }
        readfile($path);
    }
}
