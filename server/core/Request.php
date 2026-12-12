<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 请求封装：方法、路径、统一 JSON 信封、属性容器。
 */
final class Request
{
    public string $method = 'GET';
    public string $path = '/';
    /** @var array<string,string> */
    public array $query = [];
    /** @var array<string,mixed> */
    public array $json = [];
    /** @var array<string,string> */
    public array $headers = [];
    /** @var array<string,mixed> */
    private array $attrs = [];

    public static function capture(): self
    {
        $req = new self();
        $req->method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $uri = parse_url($uri, PHP_URL_PATH) ?: '/';

        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (str_ends_with($script, '.php')) {
            $scriptDir = rtrim(dirname($script), '/');
            if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($uri, $scriptDir . '/')) {
                $uri = substr($uri, strlen($scriptDir));
            }
        }
        $req->path = '/' . ltrim($uri, '/');
        if ($req->path !== '/' ) {
            $req->path = rtrim($req->path, '/');
        }

        /** @var array<string,string> $q */
        $q = $_GET;
        $req->query = $q;

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $req->headers[$name] = (string) $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $req->headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $req->headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                throw ApiException::param('request body must be a JSON object');
            }
            $req->json = $decoded;
        }

        return $req;
    }

    /** @return array<string,mixed> */
    public function envelope(): array
    {
        if ($this->json !== []) {
            return $this->json;
        }
        // GET 请求允许通过 query 携带信封字段
        $keys = ['ver', 'type', 'uuid', 'token', 'ts'];
        return array_intersect_key($this->query, array_flip($keys));
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        $payload = $this->json['payload'] ?? [];
        return is_array($payload) ? $payload : [];
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        $payload = $this->payload();
        if (array_key_exists($key, $payload)) {
            return $payload[$key];
        }
        return $this->json[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $value = $this->input($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->input($key, $default);
        return is_numeric($value) ? (int) $value : $default;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        $name = strtolower($name);
        return $this->headers[$name] ?? $default;
    }

    public function ip(): string
    {
        foreach (['cf-connecting-ip', 'x-real-ip', 'x-forwarded-for'] as $header) {
            $value = $this->header($header);
            if ($value !== null && $value !== '') {
                $parts = explode(',', $value);
                return trim($parts[0]);
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        $proto = $this->header('x-forwarded-proto');
        return $proto !== null && strtolower($proto) === 'https';
    }

    public function setAttr(string $key, mixed $value): void
    {
        $this->attrs[$key] = $value;
    }

    public function attr(string $key, mixed $default = null): mixed
    {
        return $this->attrs[$key] ?? $default;
    }

    /** 便于测试与 CLI 使用的构造器。 */
    public static function fake(string $method, string $path, array $json = []): self
    {
        $req = new self();
        $req->method = strtoupper($method);
        $req->path = $path;
        $req->json = $json;
        return $req;
    }
}
