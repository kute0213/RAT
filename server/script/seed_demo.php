<?php
declare(strict_types=1);

/**
 * 【杂物脚本】仅用于本地演示/调试，不被应用任何代码调用或依赖。
 *
 * 用法：php script/seed_demo.php
 * 前提：已完成安装（uploads/install/install.lock 存在）。
 */

use Bridge\Bootstrap;
use Bridge\Config;
use Bridge\Db;
use Bridge\Schema;
use Bridge\Uuid;

require dirname(__DIR__) . '/core/Bootstrap.php';
Bootstrap::boot();

if (!Config::installed()) {
    fwrite(STDERR, "系统尚未安装，请先访问 /install.php\n");
    exit(1);
}

$uuid = Uuid::next();
$token = Uuid::token();
$now = Schema::now();

Db::insert(
    'INSERT INTO nodes (uuid, token, hostname, ip, os, arch, version, status, last_seen, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
    [$uuid, $token, 'demo-node', '127.0.0.1', 'linux', 'amd64', 'demo', 'online', $now, $now]
);

Db::insert(
    'INSERT INTO tasks (uuid, type, payload, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
    [$uuid, 'cmd.exec', json_encode(['command' => 'echo hello'], JSON_UNESCAPED_UNICODE), 'pending', 'seed', $now]
);

echo "演示节点已创建\n";
echo "  UUID : {$uuid}\n";
echo "  Token: {$token}\n";
