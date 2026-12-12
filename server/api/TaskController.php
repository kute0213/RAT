<?php
declare(strict_types=1);

namespace Bridge\Api;

use Bridge\ApiException;
use Bridge\Controller;
use Bridge\Db;
use Bridge\Request;
use Bridge\Schema;
use Bridge\TaskBus;

/**
 * 指令（任务）管理端接口。
 */
final class TaskController extends Controller
{
    /** POST /api/tasks */
    public function create(Request $req, array $params): array
    {
        $admin = $req->attr('admin', []);
        $createdBy = (string) ($admin['username'] ?? 'admin');

        $uuid = trim($req->str('uuid'));
        $type = trim($req->str('type'));
        $body = $req->payload()['payload'] ?? null;

        if ($uuid === '') {
            throw ApiException::param('uuid 必填（* 表示广播全部在线节点）');
        }
        if (preg_match('/^[a-z0-9_.-]{3,64}$/', $type) !== 1) {
            throw ApiException::param('type 需为 3-64 位小写字母/数字/下划线/点/短横线');
        }
        if ($body !== null && !is_array($body)) {
            throw ApiException::param('payload 必须是 JSON 对象');
        }

        $targets = [];
        if ($uuid === '*') {
            $rows = Db::fetchAll("SELECT uuid FROM nodes WHERE status != 'banned'");
            $targets = array_map(static fn (array $r): string => (string) $r['uuid'], $rows);
            if ($targets === []) {
                throw ApiException::param('没有可用的目标节点');
            }
        } else {
            $node = Db::fetch('SELECT uuid FROM nodes WHERE uuid = ? LIMIT 1', [$uuid]);
            if ($node === null) {
                throw ApiException::notFound('目标节点不存在');
            }
            $targets = [$uuid];
        }

        $json = $body === null ? null : (string) json_encode($body, JSON_UNESCAPED_UNICODE);
        $now = Schema::now();
        $ids = [];

        Db::pdo()->beginTransaction();
        try {
            foreach ($targets as $target) {
                $ids[] = Db::insert(
                    'INSERT INTO tasks (uuid, type, payload, status, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                    [$target, $type, $json, 'pending', $createdBy, $now]
                );
            }
            Db::pdo()->commit();
        } catch (\Throwable $e) {
            Db::pdo()->rollBack();
            throw ApiException::internal('创建指令失败: ' . $e->getMessage());
        }

        return ['ids' => $ids, 'count' => count($ids)];
    }

    /** GET /api/tasks */
    public function list(Request $req, array $params): array
    {
        $page = max(1, $req->int('page', 1));
        $size = max(1, min(100, $req->int('size', 20)));
        $offset = ($page - 1) * $size;

        $where = [];
        $args = [];

        $uuid = $req->str('uuid');
        if ($uuid !== '') {
            $where[] = 'uuid = ?';
            $args[] = $uuid;
        }
        $status = $req->str('status');
        if (in_array($status, ['pending', 'acked', 'running', 'done', 'failed'], true)) {
            $where[] = 'status = ?';
            $args[] = $status;
        }
        $type = $req->str('type');
        if ($type !== '') {
            $where[] = 'type = ?';
            $args[] = $type;
        }

        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) (Db::fetch('SELECT COUNT(*) AS c FROM tasks' . $whereSql, $args)['c'] ?? 0);
        $rows = Db::fetchAll(
            'SELECT * FROM tasks' . $whereSql . ' ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . $offset,
            $args
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id'         => (int) $row['id'],
                'uuid'       => (string) $row['uuid'],
                'type'       => (string) $row['type'],
                'payload'    => self::payloadOf($row),
                'status'     => (string) $row['status'],
                'created_by' => (string) $row['created_by'],
                'created_at' => $row['created_at'],
                'acked_at'   => $row['acked_at'],
                'done_at'    => $row['done_at'],
            ];
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'size' => $size];
    }

    /** GET /api/tasks/:id */
    public function show(Request $req, array $params): array
    {
        $id = (int) ($params['id'] ?? 0);
        $row = Db::fetch('SELECT * FROM tasks WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            throw ApiException::notFound('指令不存在');
        }

        $result = Db::fetch('SELECT * FROM results WHERE task_id = ? ORDER BY id DESC LIMIT 1', [$id]);

        return [
            'task'   => [
                'id'         => (int) $row['id'],
                'uuid'       => (string) $row['uuid'],
                'type'       => (string) $row['type'],
                'payload'    => self::payloadOf($row),
                'status'     => (string) $row['status'],
                'created_by' => (string) $row['created_by'],
                'created_at' => $row['created_at'],
                'acked_at'   => $row['acked_at'],
                'done_at'    => $row['done_at'],
            ],
            'result' => $result,
        ];
    }

    /** DELETE /api/tasks/:id */
    public function delete(Request $req, array $params): array
    {
        $id = (int) ($params['id'] ?? 0);
        $row = Db::fetch('SELECT * FROM tasks WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            throw ApiException::notFound('指令不存在');
        }
        if ((string) $row['status'] !== 'pending') {
            throw ApiException::param('仅允许删除 pending 状态的指令');
        }

        Db::execute('DELETE FROM tasks WHERE id = ?', [$id]);
        return ['deleted' => true, 'id' => $id];
    }

    /**
     * 解析指令载荷，空对象保持为 {}（而非 []）。
     *
     * @param array<string,mixed> $row
     */
    private static function payloadOf(array $row): mixed
    {
        $raw = $row['payload'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if ($decoded === null) {
            return $raw;
        }
        return $decoded === [] ? new \stdClass() : $decoded;
    }
}
