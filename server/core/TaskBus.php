<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 指令总线：下发、领取、回传。
 */
final class TaskBus
{
    public const MAX_TEXT = 262144; // 单字段 256KB 落库上限

    /** @return array<int,array<string,mixed>> */
    public static function pull(string $uuid, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $rows = Db::fetchAll(
            "SELECT * FROM tasks WHERE uuid = ? AND status = 'pending' ORDER BY id ASC LIMIT {$limit}",
            [$uuid]
        );

        $now = Schema::now();
        $out = [];
        foreach ($rows as $row) {
            $affected = Db::execute(
                "UPDATE tasks SET status = 'acked', acked_at = ? WHERE id = ? AND status = 'pending'",
                [$now, $row['id']]
            );
            if ($affected === 0) {
                continue;
            }
            $row['status'] = 'acked';
            $row['acked_at'] = $now;
            $out[] = self::export($row);
        }
        return $out;
    }

    /** @param array<string,mixed> $item */
    public static function submit(string $uuid, array $item): int
    {
        $taskId = (int) ($item['task_id'] ?? 0);
        if ($taskId <= 0) {
            throw ApiException::param('result.task_id 必填');
        }

        $task = Db::fetch('SELECT * FROM tasks WHERE id = ? AND uuid = ? LIMIT 1', [$taskId, $uuid]);
        if ($task === null) {
            throw ApiException::notFound('任务不存在或不属于该节点: ' . $taskId);
        }

        $code = (int) ($item['code'] ?? 0);
        $stdout = self::clip((string) ($item['stdout'] ?? ''));
        $stderr = self::clip((string) ($item['stderr'] ?? ''));

        $resultId = Db::insert(
            'INSERT INTO results (task_id, uuid, code, stdout, stderr, file_path, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$taskId, $uuid, $code, $stdout, $stderr, null, Schema::now()]
        );

        Db::execute(
            'UPDATE tasks SET status = ?, done_at = ? WHERE id = ?',
            [$code === 0 ? 'done' : 'failed', Schema::now(), $taskId]
        );

        return $resultId;
    }

    /** @return array<string,mixed> */
    public static function export(array $row): array
    {
        $payload = null;
        if (isset($row['payload']) && is_string($row['payload']) && $row['payload'] !== '') {
            $decoded = json_decode($row['payload'], true);
            if ($decoded === null) {
                $payload = $row['payload'];
            } elseif ($decoded === []) {
                $payload = new \stdClass();
            } else {
                $payload = $decoded;
            }
        }
        return [
            'id'         => (int) $row['id'],
            'type'       => (string) $row['type'],
            'payload'    => $payload,
            'status'     => (string) $row['status'],
            'created_at' => $row['created_at'] ?? null,
        ];
    }

    private static function clip(string $text): string
    {
        if (strlen($text) <= self::MAX_TEXT) {
            return $text;
        }
        return substr($text, 0, self::MAX_TEXT) . "\n...[truncated]";
    }
}
