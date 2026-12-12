<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 控制器基类：仅持有路由选项，业务逻辑下沉到 core 服务。
 */
abstract class Controller
{
    /** @param array<string,mixed> $options */
    public function __construct(protected array $options = [])
    {
    }
}
