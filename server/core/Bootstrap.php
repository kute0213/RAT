<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 应用引导：自动加载、配置、时区、运行时目录。
 */
final class Bootstrap
{
    public const VERSION = '1.0.0';

    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        date_default_timezone_set('UTC');
        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');

        if (function_exists('mb_internal_encoding')) {
            mb_internal_encoding('UTF-8');
        }

        self::registerAutoloader();
        self::ensureRuntimeDirs();
        Config::load();
    }

    public static function root(): string
    {
        return dirname(__DIR__);
    }

    private static function registerAutoloader(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefixes = [
                'Bridge\\Api\\'        => self::root() . '/api/',
                'Bridge\\Middleware\\' => self::root() . '/core/middleware/',
                'Bridge\\'             => self::root() . '/core/',
            ];

            foreach ($prefixes as $prefix => $dir) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }
                $relative = substr($class, strlen($prefix));
                $file = $dir . str_replace('\\', '/', $relative) . '.php';
                if (is_file($file)) {
                    require_once $file;
                    return;
                }
            }
        });
    }

    private static function ensureRuntimeDirs(): void
    {
        $dirs = [
            'uploads/config',
            'uploads/install',
            'uploads/nodes',
            'uploads/results',
            'uploads/tokens',
            'uploads/cache',
            'uploads/logs',
            'uploads/tmp',
        ];
        foreach ($dirs as $dir) {
            $path = self::root() . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0775, true);
            }
        }
    }
}
