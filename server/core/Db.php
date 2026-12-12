<?php
declare(strict_types=1);

namespace Bridge;

/**
 * PDO 单例封装，SQLite / MySQL 双适配。
 */
final class Db
{
    private static ?\PDO $pdo = null;

    /** @return array<string,mixed> */
    public static function config(): array
    {
        $cfg = Config::get('db', []);
        if (!is_array($cfg)) {
            $cfg = [];
        }
        return $cfg + [
            'type' => 'sqlite',
            'path' => Bootstrap::root() . '/uploads/config/db.sqlite',
        ];
    }

    public static function pdo(): \PDO
    {
        if (self::$pdo instanceof \PDO) {
            return self::$pdo;
        }

        $cfg = self::config();
        $type = strtolower((string) ($cfg['type'] ?? 'sqlite'));

        if ($type === 'mysql') {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                (string) ($cfg['host'] ?? '127.0.0.1'),
                (int) ($cfg['port'] ?? 3306),
                (string) ($cfg['database'] ?? 'ratbridge')
            );
            $pdo = new \PDO($dsn, (string) ($cfg['username'] ?? 'root'), (string) ($cfg['password'] ?? ''), [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } else {
            $path = (string) ($cfg['path'] ?? Bootstrap::root() . '/uploads/config/db.sqlite');
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $pdo = new \PDO('sqlite:' . $path, null, null, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            @chmod($path, 0660);
        }

        self::$pdo = $pdo;
        return $pdo;
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }

    /** @param array<int|string,mixed> $params */
    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * @param array<int|string,mixed> $params
     * @return array<string,mixed>|null
     */
    public static function fetch(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<int|string,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $rows = self::query($sql, $params)->fetchAll();
        return is_array($rows) ? $rows : [];
    }

    /** @param array<int|string,mixed> $params */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    /**
     * @param array<string,mixed> $data
     * @param array<int|string,mixed> $params
     */
    public static function insert(string $sql, array $params = []): int
    {
        self::query($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    public static function tableExists(string $table): bool
    {
        try {
            self::query('SELECT 1 FROM ' . $table . ' LIMIT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
