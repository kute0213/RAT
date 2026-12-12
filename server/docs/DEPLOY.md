# 部署说明

> 目标环境：PHP 8.1+ 的虚拟主机 / 独立服务器（Apache 或 Nginx）。
> 本站必须通过 HTTPS 对外提供服务。

---

## 1. 环境要求

| 项 | 要求 |
| --- | --- |
| PHP | >= 8.1（推荐 8.2/8.3） |
| 扩展 | `pdo`、`pdo_sqlite`（或 `pdo_mysql`）、`openssl`、`json`、`mbstring`（可选） |
| Web 服务器 | Apache 2.4 + `mod_rewrite` / `mod_headers`，或 Nginx |
| 磁盘 | 至少 200MB（含上传空间） |
| 传输 | HTTPS（TLS 1.2+） |

---

## 2. 目录权限

```
server/
├── uploads/config   ← Web 用户可写（写 config.php、db.sqlite）
├── uploads/install  ← Web 用户可写（写 install.lock）
├── uploads/nodes    ← Web 用户可写（Agent 上传）
├── uploads/results  ← Web 用户可写
├── uploads/cache    ← Web 用户可写（限流计数）
├── uploads/logs     ← Web 用户可写（应用日志）
├── uploads/tmp      ← Web 用户可写（临时文件）
└── 其余目录         ← 只读
```

Linux 示例（Apache 用户为 `www-data`）：

```bash
chown -R www-data:www-data uploads
find uploads -type d -exec chmod 775 {} \;
find uploads -type f -exec chmod 664 {} \;
```

> 严禁把 `uploads/` 设为可执行 PHP 的目录，`.htaccess` 已默认禁用执行。

---

## 3. Apache 部署

1. 将仓库中 `server/` 内容上传到站点根目录（或子目录）。
2. 确认启用模块：

```bash
a2enmod rewrite headers
systemctl reload apache2
```

3. 确认 `AllowOverride All`（虚拟主机配置）：

```apache
<Directory /var/www/ratbridge>
    AllowOverride All
    Require all granted
</Directory>
```

4. 根目录 `.htaccess` 已包含：HTTPS 强制跳转、内部目录保护、`/api/*` 统一入口、前端静态资源映射。

---

## 4. Nginx 部署

Nginx 不读取 `.htaccess`，需手写等价配置：

```nginx
server {
    listen 443 ssl http2;
    server_name rat.example.com;

    ssl_certificate     /etc/letsencrypt/live/rat.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/rat.example.com/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;

    root /var/www/ratbridge;
    index index.php;

    # 内部目录禁止访问（core 内含 config 与 middleware）
    location ~ ^/(core|docs|script|uploads)/ {
        deny all;
    }

    # 前端静态资源
    location ~ ^/(css|js|assets)/ {
        rewrite ^/(css|js|assets)/(.*)$ /public/$1/$2 last;
    }

    location = / {
        try_files /public/index.html =404;
    }

    # API 统一入口
    location /api/ {
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    # 上传体积（与服务端 upload_max_bytes 保持一致）
    client_max_body_size 12m;
}

server {
    listen 80;
    server_name rat.example.com;
    return 301 https://$host$request_uri;
}
```

`php.ini` 建议：

```ini
upload_max_filesize = 12M
post_max_size = 14M
max_execution_time = 60
```

> Agent 长轮询 `wait` 最大 20 秒，`max_execution_time` 需大于该值。

---

## 5. 安装步骤

1. 浏览器访问 `https://your-domain/install.php`。
2. 检查预检项全部“通过”。
3. 填写管理员账号（默认建议 `admin`）、强密码、数据库类型。
4. 勾选“强制 HTTPS”。
5. 点击安装 → 自动写入 `uploads/config/config.php`、初始化表、写安装锁。
6. 跳转控制台 `/`，使用管理员登录。
7. 登录后到「设置」立即修改初始密码。

安装锁说明：

- `uploads/install/install.lock` 存在即视为已安装，`install.php` 仅显示锁定页。
- 重装必须手动删除 `uploads/install/install.lock` 与 `uploads/config/config.php`（会丢数据，谨慎）。

---

## 6. 配置项（uploads/config/config.php）

| 键 | 说明 |
| --- | --- |
| `db` | 数据库连接（sqlite/mysql） |
| `jwt_secret` | JWT 签名密钥，泄露等于令牌可伪造 |
| `node_id` | 雪花节点标识 1-1023 |
| `poll_interval` | 下发建议轮询秒数 |
| `force_https` | 是否强制 HTTPS |
| `rate_limit` | 默认每分钟限流（中间件内默认 240） |
| `upload_max_bytes` | 单文件上传上限（默认 10MB） |

修改配置后重启 PHP-FPM 以确保 OPcache 生效。

---

## 7. 证书

- 生产：Let's Encrypt（certbot）或商业证书。
- 实验：`bash script/gen_cert.sh lab.local` 生成自签名证书，浏览器/Agent 需信任该证书。

---

## 8. 常见问题

| 现象 | 排查 |
| --- | --- |
| `/` 返回 404 | 未启用 `mod_rewrite`，或 `AllowOverride` 未设为 All |
| 502/500 | 查看 `uploads/logs/app-*.log` 与 PHP-FPM 日志 |
| 安装提示目录不可写 | 检查 `uploads/*` 属主与权限（含 cache/logs/tmp） |
| 登录后立即 401 | 服务器时间不同步，`ts` 超出 ±300 秒窗口 |
| 上传失败 | `client_max_body_size`、`php.ini` 上限、`upload_max_bytes` 三处需一致 |
| 轮询 4002 | 节点被重置 token 或封禁，需更新 Agent 本地 token |
| 中文乱码 | 数据库/连接串需 `utf8mb4`；文件需 UTF-8 无 BOM |

---

## 9. 备份

- 必须备份：`uploads/config/`（含 SQLite 库）与 `uploads/nodes/`。
- SQLite 建议先 `PRAGMA wal_checkpoint(TRUNCATE)` 再复制，或停机备份。
