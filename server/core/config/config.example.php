<?php
// 配置示例。真实配置由 install.php 写入 uploads/config/config.php，请勿直接使用本文件。
return [
    // 应用信息
    'app' => [
        'name'    => 'RAT Bridge',
        'version' => '1.0.0',
    ],

    // 数据库：sqlite 或 mysql
    'db' => [
        'type' => 'sqlite',
        'path' => __DIR__ . '/../../uploads/config/db.sqlite',
        // MySQL 示例：
        // 'type'     => 'mysql',
        // 'host'     => '127.0.0.1',
        // 'port'     => 3306,
        // 'database' => 'ratbridge',
        // 'username' => 'root',
        // 'password' => '',
    ],

    // JWT 签名密钥（安装时随机生成，务必保密）
    'jwt_secret' => 'CHANGE_ME_RANDOM_64_HEX',

    // 雪花节点标识：0-1023，安装时随机生成
    'node_id' => 1,

    // 建议的轮询间隔（秒），仅作为下发给 Agent 的建议值
    'poll_interval' => 5,

    // 是否强制 HTTPS（生产环境必须为 true）
    'force_https' => true,

    // 单 IP 每分钟默认请求上限
    'rate_limit' => 240,

    // 单文件上传上限（字节）
    'upload_max_bytes' => 10485760,
];
