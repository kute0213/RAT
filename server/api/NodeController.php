<?php
declare(strict_types=1);

namespace Bridge\Api;

use Bridge\ApiException;
use Bridge\Bootstrap;
use Bridge\Config;
use Bridge\Controller;
use Bridge\Db;
use Bridge\Request;
use Bridge\Response;
use Bridge\Schema;
use Bridge\TaskBus;
use Bridge\Uuid;

/**
 * 节点（被控端）注册、轮询、回传，以及管理端节点操作。
 */
final class NodeController extends Controller
{
    private const ONLINE_WINDOW = 90; // 秒

    /** POST /api/node/register */
    public function register(Request $req, array $params): array
    {
        $hostname = substr(trim($req->str('hostname')), 0, 128);
        $os = substr(trim($req->str('os')), 0, 64);
        $arch = substr(trim($req->str('arch')), 0, 32);
        $version = substr(trim($req->str('version')), 0, 32);

        $now = Schema::now();
        $uuid = '';
        $token = Uuid::token();

        for ($i = 0; $i < 5; $i++) {
            $candidate = Uuid::next();
            $exists = Db::fetch('SELECT id FROM nodes WHERE uuid = ? LIMIT 1', [$candidate]);
            if ($exists === null) {
                $uuid = $candidate;
                break;
            }
        }
        if ($uuid === '') {
            throw ApiException::internal('UUID 生成冲突，请稍后重试');
        }

        Db::insert(
            'INSERT INTO nodes (uuid, token, hostname, ip, os, arch, version, status, last_seen, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$uuid, $token, $hostname, $req->ip(), $os, $arch, $version, 'online', $now, $now]
        );

        return [
            'uuid'          => $uuid,
            'token'         => $token,
            'poll_interval' => (int) Config::get('poll_interval', 5),
            'server_ts'     => time(),
        ];
    }

    /** POST /api/node/poll */
    public function poll(Request $req, array $params): array
    {
        /** @var array<string,mixed> $node */
        $node = $req->attr('node', []);
        $uuid = (string) ($node['uuid'] ?? '');
        $now = Schema::now();

        $fields = [];
        $args = [];
        foreach (['hostname' => 128, 'os' => 64, 'arch' => 32, 'version' => 32] as $key => $max) {
            $value = $req->str($key);
            if ($value !== '') {
                $fields[] = $key . ' = ?';
                $args[] = substr($value, 0, $max);
            }
        }

        $sql = 'UPDATE nodes SET last_seen = ?, ip = ?, status = ?' . ($fields ? ', ' . implode(', ', $fields) : '') . ' WHERE uuid = ?';
        Db::execute($sql, array_merge([$now, $req->ip(), 'online'], $args, [$uuid]));

        // 顺带提交结果（合并上报）
        $results = $req->payload()['results'] ?? null;
        $accepted = 0;
        if (is_array($results)) {
            foreach ($results as $item) {
                if (is_array($item)) {
                    TaskBus::submit($uuid, $item);
                    $accepted++;
                }
            }
        }

        $wait = (int) $req->int('wait', 0);
        $wait = max(0, min(20, $wait));
        $tasks = TaskBus::pull($uuid, 10);

        $deadline = microtime(true) + $wait;
        while ($tasks === [] && microtime(true) < $deadline) {
            usleep(700000);
            $tasks = TaskBus::pull($uuid, 10);
        }

        return [
            'tasks'         => $tasks,
            'accepted'      => $accepted,
            'poll_interval' => (int) Config::get('poll_interval', 5),
            'server_ts'     => time(),
        ];
    }

    /** POST /api/node/result */
    public function result(Request $req, array $params): array
    {
        /** @var array<string,mixed> $node */
        $node = $req->attr('node', []);
        $uuid = (string) ($node['uuid'] ?? '');

        $payload = $req->payload();
        $ids = [];

        if (isset($payload['results']) && is_array($payload['results'])) {
            foreach ($payload['results'] as $item) {
                if (is_array($item)) {
                    $ids[] = TaskBus::submit($uuid, $item);
                }
            }
        } else {
            $ids[] = TaskBus::submit($uuid, $payload);
        }

        return ['result_ids' => $ids, 'count' => count($ids)];
    }

    /** POST /api/node/upload */
    public function upload(Request $req, array $params): array
    {
        /** @var array<string,mixed> $node */
        $node = $req->attr('node', []);
        $uuid = (string) ($node['uuid'] ?? '');

        $filename = trim($req->str('filename'));
        $b64 = $req->str('content_base64');
        $taskId = $req->int('task_id', 0);

        if ($filename === '' || $b64 === '') {
            throw ApiException::param('filename 与 content_base64 必填');
        }

        $maxBytes = (int) Config::get('upload_max_bytes', 10 * 1024 * 1024);
        $binary = base64_decode($b64, true);
        if ($binary === false) {
            throw ApiException::param('content_base64 不是合法 Base64');
        }
        if (strlen($binary) > $maxBytes) {
            throw ApiException::param('文件超过大小上限 ' . $maxBytes . ' 字节');
        }

        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($filename)) ?: 'upload.bin';
        $safe = substr($safe, 0, 100);
        $stored = gmdate('YmdHis') . '-' . bin2hex(random_bytes(4)) . '-' . $safe;

        $dir = Bootstrap::root() . '/uploads/nodes/' . $uuid;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw ApiException::internal('创建上传目录失败');
        }

        $full = $dir . '/' . $stored;
        if (file_put_contents($full, $binary, LOCK_EX) === false) {
            throw ApiException::internal('写入文件失败');
        }
        @chmod($full, 0640);

        $relative = 'uploads/nodes/' . $uuid . '/' . $stored;

        if ($taskId > 0) {
            $task = Db::fetch('SELECT id FROM tasks WHERE id = ? AND uuid = ? LIMIT 1', [$taskId, $uuid]);
            if ($task !== null) {
                Db::insert(
                    'INSERT INTO results (task_id, uuid, code, stdout, stderr, file_path, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$taskId, $uuid, 0, '', '', $relative, Schema::now()]
                );
                Db::execute('UPDATE tasks SET status = ?, done_at = ? WHERE id = ?', ['done', Schema::now(), $taskId]);
            }
        }

        return [
            'file'   => $relative,
            'size'   => strlen($binary),
            'sha256' => hash('sha256', $binary),
        ];
    }

    /** GET /api/node/download?name=xxx */
    public function download(Request $req, array $params): void
    {
        /** @var array<string,mixed> $node */
        $node = $req->attr('node', []);
        $uuid = (string) ($node['uuid'] ?? '');

        $name = basename($req->str('name'));
        if ($name === '' || $name === '.' || $name === '..') {
            throw ApiException::param('name 不合法');
        }

        $base = realpath(Bootstrap::root() . '/uploads/nodes/' . $uuid);
        $file = realpath(Bootstrap::root() . '/uploads/nodes/' . $uuid . '/' . $name);

        if ($base === false || $file === false || !str_starts_with($file, $base) || !is_file($file)) {
            throw ApiException::notFound('文件不存在');
        }

        Response::streamFile($file, $name);
    }

    // ------------------------------------------------------------------
    // 管理端
    // ------------------------------------------------------------------

    /** GET /api/nodes */
    public function adminList(Request $req, array $params): array
    {
        $page = max(1, $req->int('page', 1));
        $size = max(1, min(100, $req->int('size', 20)));
        $offset = ($page - 1) * $size;
        $status = $req->str('status');

        $where = [];
        $args = [];
        if (in_array($status, ['online', 'offline', 'banned'], true)) {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $total = (int) (Db::fetch('SELECT COUNT(*) AS c FROM nodes' . $whereSql, $args)['c'] ?? 0);
        $rows = Db::fetchAll(
            'SELECT * FROM nodes' . $whereSql . ' ORDER BY last_seen DESC, id DESC LIMIT ' . $size . ' OFFSET ' . $offset,
            $args
        );

        $items = array_map([self::class, 'publicNode'], $rows);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    /** GET /api/nodes/:uuid */
    public function adminShow(Request $req, array $params): array
    {
        $uuid = (string) ($params['uuid'] ?? '');
        $row = Db::fetch('SELECT * FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
        if ($row === null) {
            throw ApiException::notFound('节点不存在');
        }
        $node = self::publicNode($row);

        $taskCount = (int) (Db::fetch('SELECT COUNT(*) AS c FROM tasks WHERE uuid = ?', [$uuid])['c'] ?? 0);
        $node['task_count'] = $taskCount;

        return $node;
    }

    /** POST /api/nodes/:uuid/token */
    public function adminResetToken(Request $req, array $params): array
    {
        $uuid = (string) ($params['uuid'] ?? '');
        $row = Db::fetch('SELECT * FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
        if ($row === null) {
            throw ApiException::notFound('节点不存在');
        }

        $token = Uuid::token();
        Db::execute('UPDATE nodes SET token = ? WHERE uuid = ?', [$token, $uuid]);

        return ['uuid' => $uuid, 'token' => $token];
    }

    /** POST /api/nodes/:uuid/ban */
    public function adminBan(Request $req, array $params): array
    {
        $uuid = (string) ($params['uuid'] ?? '');
        $row = Db::fetch('SELECT * FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
        if ($row === null) {
            throw ApiException::notFound('节点不存在');
        }

        $action = $req->str('action', 'ban');
        $status = $action === 'unban' ? 'offline' : 'banned';
        Db::execute('UPDATE nodes SET status = ? WHERE uuid = ?', [$status, $uuid]);

        return ['uuid' => $uuid, 'status' => $status];
    }

    /** DELETE /api/nodes/:uuid */
    public function adminDelete(Request $req, array $params): array
    {
        $uuid = (string) ($params['uuid'] ?? '');
        $row = Db::fetch('SELECT id FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
        if ($row === null) {
            throw ApiException::notFound('节点不存在');
        }

        Db::execute('DELETE FROM nodes WHERE uuid = ?', [$uuid]);
        Db::execute('DELETE FROM tasks WHERE uuid = ?', [$uuid]);
        Db::execute('DELETE FROM results WHERE uuid = ?', [$uuid]);

        return ['deleted' => true, 'uuid' => $uuid];
    }

    /** @param array<string,mixed> $row */
    private static function publicNode(array $row): array
    {
        $status = (string) ($row['status'] ?? 'offline');
        $lastSeen = (string) ($row['last_seen'] ?? '');

        if ($status === 'online') {
            $threshold = gmdate('Y-m-d H:i:s', time() - self::ONLINE_WINDOW);
            if ($lastSeen === '' || $lastSeen < $threshold) {
                $status = 'offline';
            }
        }

        return [
            'uuid'       => (string) $row['uuid'],
            'hostname'   => (string) ($row['hostname'] ?? ''),
            'ip'         => (string) ($row['ip'] ?? ''),
            'os'         => (string) ($row['os'] ?? ''),
            'arch'       => (string) ($row['arch'] ?? ''),
            'version'    => (string) ($row['version'] ?? ''),
            'status'     => $status,
            'last_seen'  => $lastSeen,
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }
}
