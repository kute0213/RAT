# RAT Bridge - 实现设计文档

> 授权设备 & 隔离实验学习环境专用，请在隔离网络中使用。

---

## 1. 项目定位

一个 HTTPS/JSON 协议的中转服务器（C2 Bridge）。

- **被控端（Agent）**：通过 HTTPS 轮询本服务端，每轮询周期获取指令、上报结果。
- **控制端（Controller / Web UI）**：管理员通过浏览器访问本服务端的前端控制台，下发指令、查看被控端状态。
- **角色区分**：Agent 与 Controller 都只与 Bridge 通信，互不直连，Bridge 负责暂存/转发所有消息。

> 目标：让学生根据 API 文档自行实现 Agent 端。

---

## 2. 技术栈

| 层 | 选择 |
| --- | --- |
| 语言 | PHP 8.1+ |
| 数据库 | SQLite（默认）；可选 PDO MySQL 适配器 |
| 协议 | HTTPS (TLS 1.2+/1.3) |
| 数据格式 | 统一 JSON 信封（所有请求/响应都使用同一结构） |
| 前端 | 原生 ES6 + 轻量 CSS（前后端完全分离） |
| UUID | 雪花算法风格的 64-bit 十进制字符串（PHP 侧生成） |

---

## 3. 目录结构

```
./server/
├── install.php                 # 安装向导（带安装锁）
├── index.php                   # 单一入口（路由分发）
├── .htaccess                   # URL 重写 + HTTPS 强制（Apache）
├── public/                     # 控制端前端（静态文件）
│   ├── index.html
│   ├── css/
│   └── js/
├── api/                        # 业务控制器（按资源分类）
│   ├── AuthController.php
│   ├── NodeController.php      # 被控端（节点）
│   ├── TaskController.php      # 指令 / 任务
│   ├── ResultController.php    # 结果回传
│   └── SystemController.php    # 健康检查、安装状态
├── core/                       # 核心框架层
│   ├── Bootstrap.php           # 引导：自动加载、时区、运行时目录
│   ├── App.php                 # 静态资源直出 + 异常兜底
│   ├── Router.php              # 路由匹配与中间件管道
│   ├── Request.php             # 请求封装（信封 / 查询 / 头 / 属性）
│   ├── Response.php            # 统一 JSON 响应与文件流
│   ├── ApiException.php        # 业务异常 → 错误码
│   ├── Config.php              # uploads/config/config.php 读写
│   ├── Db.php                  # PDO 封装（SQLite/MySQL）
│   ├── Schema.php              # 表结构定义
│   ├── TaskBus.php             # 指令领取 / 结果回传
│   ├── Controller.php          # 控制器基类
│   ├── Auth.php                # JWT + bcrypt
│   ├── Logger.php              # uploads/logs 日志
│   └── Uuid.php                # 雪花风格 UUID + token
├── core/middleware/
│   ├── CorsMiddleware.php
│   ├── HttpsMiddleware.php
│   ├── EnvelopeMiddleware.php   # 信封 / ts 校验
│   ├── AdminAuthMiddleware.php
│   ├── NodeAuthMiddleware.php   # Agent 用 UUID + token 鉴权
│   └── RateLimitMiddleware.php
├── core/config/
│   ├── config.example.php      # 示例配置
│   └── routes.php              # 路由表（集中式，整齐分类）
├── uploads/                    # 所有运行时文件（分类存放，非公开）
│   ├── config/                 # 运行时配置 config.php、db.sqlite
│   ├── install/                # 安装锁 install.lock
│   ├── nodes/                  # 被控端上传的文件（按 UUID 分目录）
│   ├── results/                # 结果文件
│   ├── tokens/                 # 临时 token 存储（如需要）
│   ├── cache/                  # 限流计数等缓存
│   ├── logs/                   # 应用日志
│   └── tmp/                    # 临时文件
├── script/                     # 杂物：一次性脚本、调试脚本、示例数据
│   ├── seed_demo.php
│   ├── gen_cert.sh             
│   └── README.txt              # 说明此文件夹内容不被依赖
└── docs/
    ├── IMPLEMENTATION.md       # 本文档
    ├── README.md               # 项目总览（对外）
    ├── API.md                  # API 详细文档
    ├── DB.md                   # 数据库表结构
    ├── DEV_GUIDE.md            # 开发规范
    └── DEPLOY.md               # 部署说明
```

> 主目录只放：`install.php`、`index.php`、`.htaccess` 与 `api/`、`core/`、`public/`、`uploads/`、`script/`、`docs/` 六个目录。
> 所有运行时数据（配置、数据库、上传、缓存、日志、临时文件）统一位于 `uploads/`。

---

## 4. 统一 JSON 信封协议

所有请求/响应都包在同一个结构里，避免每个端点自定义字段。

### 4.1 请求信封

```json
{
  "ver": "1.0",
  "type": "agent.poll",
  "uuid": "2987654321098765432",
  "token": "jwt-or-node-token",
  "ts": 1734000000,
  "payload": { /* 具体业务数据 */ }
}
```

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| ver | string | 协议版本，当前固定 `1.0` |
| type | string | 业务类型标识，见第 6 节 |
| uuid | string | Agent 用 UUID；Controller 用 admin 用户名或空 |
| token | string | 鉴权凭证（JWT / Node Token） |
| ts | int | Unix 时间戳，用于重放保护（服务端校验 ±5 分钟） |
| payload | object \| array \| null | 业务载荷 |

### 4.2 响应信封

```json
{
  "ver": "1.0",
  "ok": true,
  "code": 0,
  "msg": "ok",
  "ts": 1734000000,
  "data": { /* 具体返回数据 */ }
}
```

| code | 含义 |
| --- | --- |
| 0 | 成功 |
| 4001 | 参数错误 |
| 4002 | 鉴权失败 |
| 4003 | 签名/时间戳校验失败 |
| 4004 | 频率限制 |
| 4040 | 资源不存在 |
| 5000 | 服务端内部错误 |
| 9001 | 安装未完成 |
| 9002 | 已安装（禁止重复安装） |

HTTP 状态码与 `code` 配合使用：200/400/401/404/429/500。

---

## 5. 数据库设计（SQLite/MySQL 双适配）

见 [DB.md](./DB.md)，以下是核心表。

### 5.1 `nodes`（被控端/节点）

| 列 | 类型 | 说明 |
| --- | --- | --- |
| id | INTEGER PK | 自增 |
| uuid | VARCHAR(32) UNIQUE | 雪花风格 UUID 字符串 |
| hostname | VARCHAR(128) | 被控端主机名（Agent 上报） |
| ip | VARCHAR(64) | 最后一次出现的 IP |
| os | VARCHAR(64) | 操作系统 |
| arch | VARCHAR(32) | 架构 amd64/arm64 |
| version | VARCHAR(32) | Agent 版本 |
| status | ENUM | `online`/`offline`/`banned` |
| last_seen | DATETIME | 最后心跳时间 |
| token | VARCHAR(128) | Agent 登录 token（UUID 绑定） |
| created_at | DATETIME | 注册时间 |

### 5.2 `tasks`（指令）

| 列 | 类型 | 说明 |
| --- | --- | --- |
| id | INTEGER PK | |
| uuid | VARCHAR(32) | 目标节点 UUID（`*` 表示广播） |
| type | VARCHAR(64) | 指令类型，如 `cmd.exec`、`file.download` |
| payload | TEXT | JSON 指令参数 |
| status | ENUM | `pending`/`acked`/`running`/`done`/`failed` |
| created_by | VARCHAR(64) | admin 用户名 |
| created_at | DATETIME | |
| acked_at | DATETIME | Agent 领取时间 |
| done_at | DATETIME | |

### 5.3 `results`（结果）

| 列 | 类型 | 说明 |
| --- | --- | --- |
| id | INTEGER PK | |
| task_id | INTEGER FK | 关联 tasks.id |
| uuid | VARCHAR(32) | Agent UUID |
| code | INTEGER | 退出码 |
| stdout | TEXT | 标准输出 |
| stderr | TEXT | 标准错误 |
| file_path | VARCHAR(255) | 若上传文件，路径指向 uploads/results/ |
| uploaded_at | DATETIME | |

### 5.4 `admins`（管理员）

| 列 | 类型 | 说明 |
| --- | --- | --- |
| id | INTEGER PK | |
| username | VARCHAR(64) UNIQUE | |
| password_hash | VARCHAR(255) | password_hash() |
| created_at | DATETIME | |

### 5.5 `settings`（KV 配置）

| 列 | 类型 |
| --- | --- |
| k | VARCHAR(128) PK |
| v | TEXT |

---

## 6. API 路由总览（集中式 routes.php）

### 6.1 系统 / 安装相关

| Method | Path | Auth | 说明 |
| --- | --- | --- | --- |
| GET | `/api/system/installed` | 无 | 是否已安装 |
| POST | `/api/system/install` | 无（安装前） | 执行安装（写 install.lock） |
| GET | `/api/system/health` | 无 | 健康检查 |

### 6.2 Controller（管理员端）

| Method | Path | Auth | 说明 |
| --- | --- | --- | --- |
| POST | `/api/auth/login` | 无 | 登录 → 返回 JWT |
| POST | `/api/auth/logout` | Admin | 登出 |
| GET | `/api/auth/me` | Admin | 当前用户信息 |
| PUT | `/api/auth/password` | Admin | 修改密码 |
| GET | `/api/nodes` | Admin | 节点列表（分页/状态过滤） |
| GET | `/api/nodes/:uuid` | Admin | 单个节点 + 指令总数 |
| POST | `/api/nodes/:uuid/token` | Admin | 重置节点 token |
| POST | `/api/nodes/:uuid/ban` | Admin | 封禁 / 解封 |
| DELETE | `/api/nodes/:uuid` | Admin | 删除节点及其任务/结果 |
| POST | `/api/tasks` | Admin | 下发指令（支持 `*` 广播） |
| GET | `/api/tasks` | Admin | 指令列表（uuid/status/type 过滤） |
| GET | `/api/tasks/:id` | Admin | 指令详情 + 最新结果 |
| DELETE | `/api/tasks/:id` | Admin | 删除 pending 指令 |
| GET | `/api/results` | Admin | 最近结果 |
| GET | `/api/results/task/:taskId` | Admin | 指定指令的全部结果 |
| GET | `/api/results/:id/file` | Admin | 下载结果文件 |

### 6.3 Agent（被控端）

| Method | Path | Auth | 说明 |
| --- | --- | --- | --- |
| POST | `/api/node/register` | 无 | 注册 → 分配 UUID + token |
| POST | `/api/node/poll` | Node | 心跳 + 领取指令（可选合并上报结果） |
| POST | `/api/node/result` | Node | 单独上报结果（支持批量） |
| POST | `/api/node/upload` | Node | 上传文件（base64，存 uploads/nodes/<uuid>/） |
| GET | `/api/node/download` | Node | 取回自己目录下的文件 |

> Agent 端 API 见 [API.md](./API.md) 第 3 节，学生实现的唯一依据。

---

## 7. UUID / Token 设计

### 7.1 Agent UUID（雪花风格 64-bit）

```
| 41 bit 时间戳 (毫秒) | 10 bit 节点标识 | 12 bit 序列 |
```

- 时间戳：从一个自定义起点（如 2024-01-01 00:00:00 UTC）开始，保证未来 69 年不溢出。
- 节点标识：服务端启动时随机生成或配置文件固定；单机部署恒等，理论上不同主机不同。
- 序列号：同毫秒内自增；若溢出则等待下一个毫秒。
- 最终以 **十进制字符串** 返回（最长 20 位），方便 Agent 存到本地文件。

### 7.2 Node Token

- Agent 首次注册时，服务端生成一个 64 字节随机 hex token 绑定 UUID。
- Agent 轮询时必须同时提交 uuid + token。
- 服务端可通过 Controller 手动重置 token（节点被控制端"踢下线"后失效）。

### 7.3 Admin JWT

- HS256 签名，secret 存在 `uploads/config/config.php`。
- 有效期默认 12 小时，支持 `refresh_token` 轮换。

---

## 8. 指令暂存 / 转发流程

```
Controller                Bridge                  Agent
    │  POST /api/tasks       │                        │
    │ ─────────────────────>│                        │
    │                        │  INSERT INTO tasks     │
    │  {task_id, ...}        │                        │
    │ <─────────────────────│                        │
    │                        │                        │
    │                        │   轮询 /api/node/poll   │
    │                        │<───────────────────────│
    │                        │  查 pending tasks      │
    │                        │───────────────────────>│
    │                        │  {task_id, type, payload}│
    │                        │                        │
    │                        │   结果 /api/node/result│
    │                        │<───────────────────────│
    │                        │  INSERT INTO results   │
    │                        │───────────────────────>│
    │  GET /api/tasks/:id    │                        │
    │ ─────────────────────>│                        │
    │  {result...}           │                        │
    │ <─────────────────────│                        │
```

Bridge 不保存 Agent 代码、不信任 Agent 执行结果，仅做中转 & 状态记录。

---

## 9. 安装向导 install.php

1. 访问 `https://host/install.php`
2. 检测 `uploads/install/install.lock`：存在则直接显示"已安装"并提供重置链接（需要手动删除 lock）。
3. 填写：
   - 管理员用户名（默认 admin）
   - 管理员密码（默认 admin1324，前端提示修改）
   - 数据库类型（SQLite 自动，MySQL 可选）
   - HTTPS 证书检查开关（生产强制开启）
4. 写入：
   - `uploads/config/config.php`（数据库、JWT secret、节点标识等）
   - `uploads/config/db.sqlite`（若 SQLite）
   - `uploads/install/install.lock`（含安装时间、版本）
5. 自动创建数据库表并写入初始 admin。
6. 跳转首页 `/`。

### 安装锁

- 路径：`./server/uploads/install/install.lock`
- 内容：JSON（时间戳 + 版本 + 校验和）
- 每次启动检查此文件，存在则跳过安装逻辑。

---

## 10. 开发规范（摘要）

详见 [DEV_GUIDE.md](./DEV_GUIDE.md)，要点：

1. **严格分层**：Controller 只处理输入输出 + 鉴权；业务逻辑下沉到 Service/Model。
2. **所有响应走 `JsonResponse::ok/error`**，禁止直接 `echo json_encode`。
3. **路由集中配置**：全部写在 `core/config/routes.php`，禁止控制器里自己挂路由。
4. **SQL 必须用 PDO 预处理**，严禁拼字符串。
5. **统一错误码**：见第 4.2 节，所有抛出的业务异常都映射到这些码。
6. **时区统一 UTC**，存 DB 用 DATETIME，展示时再转。
7. **upload 和 script 严格隔离**：`script/` 内文件绝不被自动加载或路由命中。
8. **禁止 eval / exec / system / passthru**（服务端自身）。
9. **Git 忽略**：`uploads/config/*`、`uploads/install/install.lock`、`uploads/logs/*`、`uploads/cache/*`。

---

## 11. 安全考虑（本项目自身）

- 强制 HTTPS：`core/middleware/HttpsMiddleware.php` 检测非 HTTPS 直接 403。
- 时间戳窗口：请求 `ts` 与服务端相差超过 5 分钟 → 4003。
- 节点 token 与 UUID 绑定，重置后旧 token 立即失效。
- Admin 密码使用 `password_hash(PASSWORD_BCRYPT)`。
- 上传目录禁止执行 PHP（`.htaccess` + 重写规则）。
- 频率限制：IP + 端点级别，默认 60 次/分钟。

---

## 12. 待学生实现的 Agent 规格（摘录给 API.md）

- 必须在隔离环境中运行。
- 启动时：POST `/api/node/register` 获取 uuid + token，**落盘保存**。
- 每隔 3~10 秒随机 POST `/api/node/poll`。
- poll 返回 pending tasks 时，执行后调 `/api/node/result`；大文件走 `/api/node/upload`。
- 所有请求都用 HTTPS + 统一 JSON 信封。

> 详情见 [API.md](./API.md) 第 3 节。
