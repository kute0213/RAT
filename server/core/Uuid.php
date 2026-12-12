<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 雪花风格 64-bit ID 生成器。
 *
 * 结构：41 bit 毫秒时间戳（相对 EPOCH） | 10 bit 节点标识 | 12 bit 序列
 * 输出：十进制字符串，最长 19~20 位。
 */
final class Uuid
{
    /** 自定义纪元：2024-01-01 00:00:00 UTC，可用约 69 年。 */
    private const EPOCH = 1704067200000;

    private static int $lastTs = -1;
    private static int $seq = -1;

    public static function next(): string
    {
        $nodeId = (int) Config::get('node_id', 1) & 0x3FF;
        $ts = (int) floor(microtime(true) * 1000);

        if ($ts === self::$lastTs && self::$seq >= 0) {
            self::$seq++;
            if (self::$seq > 0xFFF) {
                // 当前毫秒序列耗尽，等待下一毫秒
                while ($ts <= self::$lastTs) {
                    usleep(200);
                    $ts = (int) floor(microtime(true) * 1000);
                }
                self::$seq = random_int(0, 0xFFF);
            }
        } else {
            self::$seq = random_int(0, 0xFFF);
        }

        self::$lastTs = $ts;

        $id = (($ts - self::EPOCH) << 22) | ($nodeId << 12) | self::$seq;
        return (string) $id;
    }

    /** 生成节点访问 token。 */
    public static function token(): string
    {
        return bin2hex(random_bytes(32));
    }
}
