<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 运行时配置读写（uploads/config/config.php）。
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $data = [];

    private static bool $loaded = false;

    public static function root(): string
    {
        return Bootstrap::root();
    }

    public static function path(): string
    {
        return self::root() . '/uploads/config/config.php';
    }

    public static function lockPath(): string
    {
        return self::root() . '/uploads/install/install.lock';
    }

    public static function installed(): bool
    {
        return is_file(self::path()) && is_file(self::lockPath());
    }

    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;

        if (is_file(self::path())) {
            /** @var mixed $data */
            $data = include self::path();
            if (is_array($data)) {
                self::$data = $data;
            }
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        return array_key_exists($key, self::$data) ? self::$data[$key] : $default;
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        self::load();
        return self::$data;
    }

    /**
     * 写入配置文件（安装流程使用）。
     *
     * @param array<string,mixed> $data
     */
    public static function write(array $data): bool
    {
        $dir = dirname(self::path());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $export = var_export($data, true);
        $php = "<?php\n// 自动生成，请勿手工编辑（修改后需重启 PHP-FPM）\nreturn " . $export . ";\n";

        $tmp = self::path() . '.tmp';
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, self::path())) {
            @unlink($tmp);
            return false;
        }
        @chmod(self::path(), 0640);

        self::$data = $data;
        self::$loaded = true;
        return true;
    }

    public static function set(string $key, mixed $value): bool
    {
        $data = self::all();
        $data[$key] = $value;
        return self::write($data);
    }
}
