# RAT Bridge · 中转服务端

> **用途声明**：本项目仅用于**授权设备**与**隔离实验学习环境**。
> 服务端只做 HTTPS 指令/结果暂存与转发，不包含任何被控端实现。
> 严禁用于未授权设备、生产网络或任何真实入侵行为。使用者需自行承担合规责任。

---

## 1. 项目简介

RAT Bridge 是一个 **PHP 编写的 HTTPS 轮询中转服务端**：

- **Agent（被控端）**：通过 HTTPS 轮询服务端领取指令、回传结果。**本项目不提供 Agent 代码**，由学生依据 [API.md](./API.md) 自行实现。
- **Controller（控制端）**：管理员的浏览器控制台（前后端分离，全部走 API）。
- **Bridge（本服务端）**：负责节点注册、UUID 分配、指令暂存、结果落库、文件中转。

所有请求与响应都使用**同一套 JSON 信封**，所有路由集中在 `core/config/routes.php` 分类登记。

---

## 2. 功能特性

| 模块 | 能力 |
| --- | --- |
| 安装 | `install.php` 向导 + 安装锁，支持 SQLite / MySQL |
| 认证 | 管理员 JWT 登录、修改密码、登出 |
| 节点 | 注册、UUID/token 分配、在线状态、重置令牌、封禁/解封、删除 |
| 指令 | 单点下发、广播下发、队列列表、详情、删除待领取 |
| 结果 | 结果落库、stdout/stderr 查看、文件下载 |
| 文件 | Agent 上传（base64）、按节点隔离目录、按节点下载 |
| 协议 | 统一信封、时间戳窗口、错误码、频率限制 |
| 前端 | 单页控制台（节点/指令/结果/设置），6 秒自动刷新 |

---

## 3. 架构

```
浏览器(控制台) ──HTTPS/JSON──┐
                             ├──> PHP 中转服务端 ──> SQLite / MySQL
Agent(学生实现) ──HTTPS/JSON──┘         │
                                       ├── uploads/nodes/<uuid>/   文件
                                       ├── uploads/config/         配置+数据库
                                       └── uploads/logs/           日志
```

请求处理链：

```
index.php → App → Router(core/config/routes.php) → Middleware(信封/鉴权/限流) → Controller → Core 服务 → PDO
```

---

## 4. 目录结构

> 主目录只保留 `install.php` / `index.php` / `.htaccess` 与 5 个文件夹。
> `uploads/` 收纳**全部运行时产生的文件**，按用途分类；`core/` 内含 `config/` 与 `middleware/`。

```
server/
├── install.php          # 安装向导（安装锁）
├── index.php            # 唯一入口
├── .htaccess            # Apache 重写/HTTPS/目录保护
├── public/              # 控制台前端（静态）
│   ├── index.html
│   ├── css/app.css
│   └── js/app.js
├── api/                 # 控制器（按资源分类）
├── core/                # 框架与服务
│   ├── config/          #   路由表 routes.php + 配置示例
│   ├── middleware/      #   中间件（CORS/HTTPS/信封/Admin/Node/限流）
│   └── *.php            #   自动加载、路由、DB、JWT、雪花 UUID、日志...
├── uploads/             # 所有运行时文件（不可直接访问）
│   ├── config/          #   运行时配置 config.php + SQLite 库
│   ├── install/         #   安装锁 install.lock
│   ├── nodes/           #   被控端上传文件（按 UUID 分目录）
│   ├── results/         #   结果文件
│   ├── tokens/          #   临时令牌
│   ├── cache/           #   限流计数等缓存
│   ├── logs/            #   应用日志
│   └── tmp/             #   临时文件
├── script/              # 杂物脚本（不被调用、不被依赖）
└── docs/                # 全部文档
```

---

## 5. 快速开始

```bash
# 1) 上传 server/ 到站点根目录，配置 Web 根与 HTTPS
# 2) 赋权（只需 uploads 可写）
chown -R www-data:www-data uploads
# 3) 浏览器访问
https://your-domain/install.php
# 4) 安装完成后访问
https://your-domain/
```

默认管理员（可在安装时修改）：

- 用户名：`admin`
- 密码：`admin1324`

> 安装后请立即在「设置」中修改密码。

---

## 6. 协议速览

请求：

```json
{ "ver": "1.0", "type": "node.poll", "uuid": "<UUID>", "token": "<TOKEN>", "ts": 1734000000, "payload": {} }
```

响应：

```json
{ "ver": "1.0", "ok": true, "code": 0, "msg": "ok", "ts": 1734000000, "data": {} }
```

指令状态机：

```
pending → acked → done / failed
```

完整字段与示例见 [API.md](./API.md)。

---

## 7. 文档索引

| 文档 | 内容 |
| --- | --- |
| [IMPLEMENTATION.md](./IMPLEMENTATION.md) | 实现设计（架构、模块、流程） |
| [API.md](./API.md) | 全部接口 + **Agent 开发规范** |
| [DB.md](./DB.md) | 数据表、字段、索引、状态机 |
| [DEV_GUIDE.md](./DEV_GUIDE.md) | 分层规范、编码规范、测试清单 |
| [DEPLOY.md](./DEPLOY.md) | Apache/Nginx 部署、权限、证书、排错 |

---

## 8. 变更记录

| 日期 | 版本 | 说明 |
| --- | --- | --- |
| 2026-12-12 | 1.1.0 | 结构调整：`config/`、`middleware/` 合并进 `core/`；`storage/` 合并进 `uploads/`，所有运行时文件统一收敛到 `uploads/` 分类存放 |
| 2026-12-12 | 1.0.1 | 修复控制台 GET 查询串拼接、设置页文档入口改为本地说明、补充 Agent 下载参数说明 |
| 2026-12-12 | 1.0.0 | 首个版本：安装向导、节点/指令/结果/文件 API、控制台、五份文档 |

---

## 9. 安全提示

1. 生产环境必须开启 `force_https`。
2. `uploads/` 目录禁止执行 PHP（已内置 `.htaccess`）。
3. JWT 无状态：改密后旧令牌到期前仍有效，令牌有效期 12 小时。
4. 节点 token 泄露应立即在控制台重置。
5. 日志不记录密码与完整 token。
