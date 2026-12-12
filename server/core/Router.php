<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 集中式路由器。
 *
 * 路由表条目格式：
 *   ['METHOD', '/api/path/:param', [Controller::class, 'method'], ['MiddlewareA', 'MiddlewareB'], ['rate' => 60]]
 */
final class Router
{
    /** @var array<int,array<string,mixed>> */
    private static array $routes = [];

    public static function load(string $file): void
    {
        /** @var mixed $routes */
        $routes = require $file;
        if (is_array($routes)) {
            self::$routes = $routes;
        }
    }

    public static function dispatch(Request $req): void
    {
        foreach (self::$routes as $route) {
            [$method, $pattern, $handler] = $route;
            if (!is_string($method) || !is_string($pattern) || !is_array($handler)) {
                continue;
            }
            if (strtoupper($method) !== $req->method) {
                continue;
            }

            $params = self::match($pattern, $req->path);
            if ($params === null) {
                continue;
            }

            /** @var array<int,class-string> $middleware */
            $middleware = $route[3] ?? [];
            /** @var array<string,mixed> $options */
            $options = $route[4] ?? [];

            if (array_key_exists('enforce_ts', $options)) {
                $req->setAttr('enforce_ts', (bool) $options['enforce_ts']);
            }
            if (array_key_exists('rate', $options)) {
                $req->setAttr('rate_limit', (int) $options['rate']);
            }

            $core = static function (Request $req, array $params) use ($handler, $options): void {
                [$class, $action] = $handler;
                if (!class_exists($class)) {
                    throw ApiException::internal('controller not found: ' . $class);
                }
                $controller = new $class($options);
                if (!method_exists($controller, $action)) {
                    throw ApiException::internal('action not found: ' . $action);
                }
                /** @var mixed $data */
                $data = $controller->{$action}($req, $params);
                if ($data !== null) {
                    Response::ok($data);
                }
            };

            $pipeline = static function (Request $req, array $params, array $middleware, callable $core): void {
                $next = $core;
                foreach (array_reverse($middleware) as $class) {
                    $prev = $next;
                    $next = static function (Request $req, array $params) use ($class, $prev): void {
                        if (!class_exists($class)) {
                            throw ApiException::internal('middleware not found: ' . $class);
                        }
                        $class::handle($req, static fn (Request $r) => $prev($r, $params));
                    };
                }
                $next($req, $params);
            };

            $pipeline($req, $params, $middleware, $core);
            return;
        }

        throw ApiException::notFound('route not found: ' . $req->method . ' ' . $req->path);
    }

    /**
     * 把 /api/nodes/:uuid 编译为正则并匹配。
     *
     * @return array<string,string>|null
     */
    private static function match(string $pattern, string $path): ?array
    {
        $regex = preg_replace_callback(
            '/:([a-zA-Z_][a-zA-Z0-9_]*)/',
            static fn (array $m): string => '(?P<' . $m[1] . '>[^/]+)',
            $pattern
        );
        $regex = '#^' . $regex . '$#';
        if (preg_match($regex, $path, $matches) !== 1) {
            return null;
        }
        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = rawurldecode($value);
            }
        }
        return $params;
    }
}
