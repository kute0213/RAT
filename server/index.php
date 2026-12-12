<?php
declare(strict_types=1);

/**
 * 统一入口：所有 API 请求与前端页面都经过此处。
 */

require __DIR__ . '/core/Bootstrap.php';

\Bridge\Bootstrap::boot();
\Bridge\App::run();
