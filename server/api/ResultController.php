<?php
declare(strict_types=1);

namespace Bridge\Api;

use Bridge\ApiException;
use Bridge\Bootstrap;
use Bridge\Controller;
use Bridge\Db;
use Bridge\Request;
use Bridge\Response;

/**
 * 结果查询与文件下载（管理端）。
 */
final class ResultController extends Controller
{
    /** GET /api/results/task/:taskId */
    public function byTask(Request $req, array $params): array
    {
        $taskId = (int) ($params['taskId'] ?? 0);
        $task = Db::fetch('SELECT * FROM tasks WHERE id = ? LIMIT 1', [$taskId]);
        if ($task === null) {
            throw ApiException::notFound('指令不存在');
        }

        $rows = Db::fetchAll('SELECT * FROM results WHERE task_id = ? ORDER BY id DESC', [$taskId]);

        return [
            'task_id' => $taskId,
            'status'  => (string) $task['status'],
            'items'   => array_map([self::class, 'publicResult'], $rows),
        ];
    }

    /** GET /api/results */
    public function recent(Request $req, array $params): array
    {
        $limit = max(1, min(100, $req->int('limit', 30)));
        $uuid = $req->str('uuid');

        $where = '';
        $args = [];
        if ($uuid !== '') {
            $where = ' WHERE uuid = ?';
            $args[] = $uuid;
        }

        $rows = Db::fetchAll('SELECT * FROM results' . $where . ' ORDER BY id DESC LIMIT ' . $limit, $args);
        return ['items' => array_map([self::class, 'publicResult'], $rows)];
    }

    /** GET /api/results/:id/file */
    public function file(Request $req, array $params): void
    {
        $id = (int) ($params['id'] ?? 0);
        $row = Db::fetch('SELECT * FROM results WHERE id = ? LIMIT 1', [$id]);
        if ($row === null) {
            throw ApiException::notFound('结果不存在');
        }

        $relative = (string) ($row['file_path'] ?? '');
        if ($relative === '') {
            throw ApiException::notFound('该结果没有关联文件');
        }

        $root = realpath(Bootstrap::root() . '/uploads');
        $full = realpath(Bootstrap::root() . '/' . $relative);
        if ($root === false || $full === false || !str_starts_with($full, $root) || !is_file($full)) {
            throw ApiException::notFound('文件不存在或路径非法');
        }

        Response::streamFile($full, basename($full));
    }

    /** @param array<string,mixed> $row */
    private static function publicResult(array $row): array
    {
        return [
            'id'          => (int) $row['id'],
            'task_id'     => (int) $row['task_id'],
            'uuid'        => (string) $row['uuid'],
            'code'        => (int) $row['code'],
            'stdout'      => (string) ($row['stdout'] ?? ''),
            'stderr'      => (string) ($row['stderr'] ?? ''),
            'file_path'   => $row['file_path'] !== null ? (string) $row['file_path'] : null,
            'uploaded_at' => (string) $row['uploaded_at'],
        ];
    }
}
