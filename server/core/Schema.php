<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 数据库结构定义（SQLite / MySQL 双适配）。
 * 所有时间字段统一 VARCHAR(32)，存 UTC "Y-m-d H:i:s"。
 */
final class Schema
{
    /** @return array<int,string> */
    public static function statements(string $driver): array
    {
        $isMysql = $driver === 'mysql';
        $pk = $isMysql ? 'INTEGER PRIMARY KEY AUTO_INCREMENT' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $nodesIdx   = $isMysql ? ",\n                KEY idx_nodes_status (status)" : '';
        $tasksIdx   = $isMysql ? ",\n                KEY idx_tasks_uuid_status (uuid, status),\n                KEY idx_tasks_created (created_at)" : '';
        $resultsIdx = $isMysql ? ",\n                KEY idx_results_task (task_id)" : '';

        $tables = [
            "CREATE TABLE IF NOT EXISTS admins (
                id {$pk},
                username VARCHAR(64) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                last_login VARCHAR(32) DEFAULT NULL,
                created_at VARCHAR(32) NOT NULL
            )",

            "CREATE TABLE IF NOT EXISTS nodes (
                id {$pk},
                uuid VARCHAR(32) NOT NULL UNIQUE,
                token VARCHAR(128) NOT NULL,
                hostname VARCHAR(128) DEFAULT '',
                ip VARCHAR(64) DEFAULT '',
                os VARCHAR(64) DEFAULT '',
                arch VARCHAR(32) DEFAULT '',
                version VARCHAR(32) DEFAULT '',
                status VARCHAR(16) NOT NULL DEFAULT 'offline',
                last_seen VARCHAR(32) DEFAULT NULL,
                created_at VARCHAR(32) NOT NULL{$nodesIdx}
            )",

            "CREATE TABLE IF NOT EXISTS tasks (
                id {$pk},
                uuid VARCHAR(32) NOT NULL,
                type VARCHAR(64) NOT NULL,
                payload TEXT DEFAULT NULL,
                status VARCHAR(16) NOT NULL DEFAULT 'pending',
                created_by VARCHAR(64) NOT NULL,
                created_at VARCHAR(32) NOT NULL,
                acked_at VARCHAR(32) DEFAULT NULL,
                done_at VARCHAR(32) DEFAULT NULL{$tasksIdx}
            )",

            "CREATE TABLE IF NOT EXISTS results (
                id {$pk},
                task_id INTEGER NOT NULL,
                uuid VARCHAR(32) NOT NULL,
                code INTEGER NOT NULL DEFAULT 0,
                stdout TEXT DEFAULT NULL,
                stderr TEXT DEFAULT NULL,
                file_path VARCHAR(255) DEFAULT NULL,
                uploaded_at VARCHAR(32) NOT NULL{$resultsIdx}
            )",

            "CREATE TABLE IF NOT EXISTS settings (
                k VARCHAR(128) NOT NULL PRIMARY KEY,
                v TEXT DEFAULT NULL
            )",
        ];

        if ($isMysql) {
            return $tables;
        }

        return array_merge($tables, [
            'CREATE INDEX IF NOT EXISTS idx_tasks_uuid_status ON tasks (uuid, status)',
            'CREATE INDEX IF NOT EXISTS idx_tasks_created ON tasks (created_at)',
            'CREATE INDEX IF NOT EXISTS idx_results_task ON results (task_id)',
            'CREATE INDEX IF NOT EXISTS idx_nodes_status ON nodes (status)',
        ]);
    }

    public static function create(\PDO $pdo): void
    {
        foreach (self::statements(self::driver($pdo)) as $sql) {
            $pdo->exec($sql);
        }
    }

    public static function driver(\PDO $pdo): string
    {
        return $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'mysql' : 'sqlite';
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
