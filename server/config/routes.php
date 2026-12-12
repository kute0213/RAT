<?php
declare(strict_types=1);

use Bridge\Api\AuthController;
use Bridge\Api\NodeController;
use Bridge\Api\ResultController;
use Bridge\Api\SystemController;
use Bridge\Api\TaskController;
use Bridge\Middleware\AdminAuthMiddleware;
use Bridge\Middleware\EnvelopeMiddleware;
use Bridge\Middleware\NodeAuthMiddleware;
use Bridge\Middleware\RateLimitMiddleware;

/**
 * 集中式路由表。
 *
 * 结构：[METHOD, PATH, [Controller, action], [middleware...], options]
 * options:
 *   enforce_ts => bool   是否校验 ts 窗口（默认 true）
 *   rate       => int    每分钟允许次数（默认 240）
 */
return [
    // ==================== 系统 ====================
    ['GET',  '/api/system/installed', [SystemController::class, 'installed'], [RateLimitMiddleware::class], ['enforce_ts' => false, 'rate' => 60]],
    ['GET',  '/api/system/health',    [SystemController::class, 'health'],    [RateLimitMiddleware::class], ['enforce_ts' => false, 'rate' => 120]],
    ['POST', '/api/system/install',   [SystemController::class, 'install'],   [EnvelopeMiddleware::class, RateLimitMiddleware::class], ['enforce_ts' => false, 'rate' => 10]],
    ['GET',  '/api/system/stats',     [SystemController::class, 'stats'],     [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 120]],

    // ==================== 认证 ====================
    ['POST', '/api/auth/login',    [AuthController::class, 'login'],    [EnvelopeMiddleware::class, RateLimitMiddleware::class], ['rate' => 20]],
    ['POST', '/api/auth/logout',   [AuthController::class, 'logout'],   [EnvelopeMiddleware::class, AdminAuthMiddleware::class]],
    ['GET',  '/api/auth/me',       [AuthController::class, 'me'],       [EnvelopeMiddleware::class, AdminAuthMiddleware::class]],
    ['PUT',  '/api/auth/password', [AuthController::class, 'password'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class], ['rate' => 10]],

    // ==================== 节点（管理端） ====================
    ['GET',    '/api/nodes',                 [NodeController::class, 'adminList'],       [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['GET',    '/api/nodes/:uuid',           [NodeController::class, 'adminShow'],       [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['POST',   '/api/nodes/:uuid/token',     [NodeController::class, 'adminResetToken'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 30]],
    ['POST',   '/api/nodes/:uuid/ban',       [NodeController::class, 'adminBan'],        [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 30]],
    ['DELETE', '/api/nodes/:uuid',           [NodeController::class, 'adminDelete'],     [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 30]],

    // ==================== 指令（管理端） ====================
    ['POST',   '/api/tasks',     [TaskController::class, 'create'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 120]],
    ['GET',    '/api/tasks',     [TaskController::class, 'list'],   [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['GET',    '/api/tasks/:id', [TaskController::class, 'show'],   [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['DELETE', '/api/tasks/:id', [TaskController::class, 'delete'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 60]],

    // ==================== 结果（管理端） ====================
    ['GET', '/api/results',              [ResultController::class, 'recent'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['GET', '/api/results/task/:taskId', [ResultController::class, 'byTask'], [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class]],
    ['GET', '/api/results/:id/file',     [ResultController::class, 'file'],   [EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 60]],

    // ==================== 被控端（Agent） ====================
    ['POST', '/api/node/register', [NodeController::class, 'register'], [EnvelopeMiddleware::class, RateLimitMiddleware::class], ['rate' => 30]],
    ['POST', '/api/node/poll',     [NodeController::class, 'poll'],     [EnvelopeMiddleware::class, NodeAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 600]],
    ['POST', '/api/node/result',   [NodeController::class, 'result'],   [EnvelopeMiddleware::class, NodeAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 300]],
    ['POST', '/api/node/upload',   [NodeController::class, 'upload'],   [EnvelopeMiddleware::class, NodeAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 120]],
    ['GET',  '/api/node/download', [NodeController::class, 'download'], [EnvelopeMiddleware::class, NodeAuthMiddleware::class, RateLimitMiddleware::class], ['rate' => 120]],
];
