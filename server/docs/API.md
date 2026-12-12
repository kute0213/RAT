# API 文档

> 适用版本：1.0.0 · 协议版本：`1.0`
> 所有接口均为 HTTPS + JSON，字符集 UTF-8。

---

## 1. 通用约定

### 1.1 Base URL

```
https://<你的域名>/
```

所有接口路径以 `/api/` 开头。若部署在子目录（如 `https://host/ratbridge/`），路径相应变为 `/ratbridge/api/...`。

### 1.2 请求信封（所有接口统一）

```json
{
  "ver": "1.0",
  "type": "task.create",
  "uuid": "admin",
  "token": "<JWT 或 节点 Token>",
  "ts": 1734000000,
  "payload": {}
}
```

| 字段 | 必填 | 说明 |
| --- | --- | --- |
| ver | 是 | 固定 `1.0` |
| type | 是 | 业务类型字符串，仅用于标识与日志，建议 `资源.动作` |
| uuid | 视接口 | 管理端固定 `admin`；Agent 填自己保存的 UUID |
| token | 视接口 | 管理端 JWT；Agent 填注册时下发的 token |
| ts | 是 | Unix 秒级时间戳，服务端允许 ±300 秒偏差 |
| payload | 否 | 业务参数对象 |

- `GET` 请求没有请求体，允许把 `ver` / `type` / `ts` 放在查询参数中：

```
GET /api/nodes?ver=1.0&type=node.list&ts=1734000000
```

- 管理端鉴权也支持标准头：`Authorization: Bearer <JWT>`（推荐）。

### 1.3 响应信封（所有接口统一）

```json
{
  "ver": "1.0",
  "ok": true,
  "code": 0,
  "msg": "ok",
  "ts": 1734000000,
  "data": {}
}
```

失败时 `ok=false`、`code` 为错误码、`data=null`。

### 1.4 错误码

| code | HTTP | 含义 |
| --- | --- | --- |
| 0 | 200 | 成功 |
| 4001 | 400 | 参数错误 |
| 4002 | 401 | 鉴权失败（token 错误 / 过期 / 节点被封禁） |
| 4003 | 401 | 时间戳缺失或超出窗口 / 协议版本错误 |
| 4004 | 429 | 触发频率限制 |
| 4040 | 404 | 资源不存在 / 路由不存在 |
| 5000 | 500 | 服务端内部错误 |
| 9001 | 503 | 尚未安装 |
| 9002 | 409 | 已安装，禁止重复安装 |

### 1.5 频率限制

| 范围 | 默认上限 |
| --- | --- |
| 普通管理接口 | 240 次/分钟/IP/路由 |
| 登录 | 20 次/分钟/IP |
| Agent 轮询 | 600 次/分钟/IP |
| Agent 注册 | 30 次/分钟/IP |

超限返回 `4004`。

---

## 2. 管理端接口

### 2.1 登录

`POST /api/auth/login`

```json
{
  "ver": "1.0",
  "type": "auth.login",
  "ts": 1734000000,
  "payload": { "username": "admin", "password": "********" }
}
```

返回：

```json
{
  "ok": true, "code": 0, "msg": "ok",
  "data": {
    "token": "eyJhbGciOiJIUzI1NiIs...",
    "expires_in": 43200,
    "user": { "username": "admin" }
  }
}
```

### 2.2 当前用户

`GET /api/auth/me` → `data: { "id": 1, "username": "admin" }`

### 2.3 修改密码

`PUT /api/auth/password`

```json
{ "payload": { "old_password": "old", "new_password": "new-at-least-8" } }
```

### 2.4 登出

`POST /api/auth/logout` → `data: { "logged_out": true }`（JWT 无状态，客户端删除令牌即可）

### 2.5 节点列表

`GET /api/nodes?page=1&size=20&status=online`

`status` 可选：`online` / `offline` / `banned`。

```json
{
  "data": {
    "items": [
      {
        "uuid": "2987654321098765432",
        "hostname": "lab-pc",
        "ip": "10.0.0.8",
        "os": "windows",
        "arch": "amd64",
        "version": "1.0.0",
        "status": "online",
        "last_seen": "2026-12-12 10:00:00",
        "created_at": "2026-12-01 09:00:00"
      }
    ],
    "total": 1, "page": 1, "size": 20
  }
}
```

> 在线判定：`status=online` 且 `last_seen` 在 90 秒内，否则展示为 `offline`。

### 2.6 节点详情

`GET /api/nodes/:uuid` → 同上字段 + `task_count`

### 2.7 重置节点令牌

`POST /api/nodes/:uuid/token` → `data: { "uuid": "...", "token": "<新 token>" }`

> 旧 token 立即失效，Agent 必须更新本地 token（或重新注册）。

### 2.8 封禁 / 解封

`POST /api/nodes/:uuid/ban`

```json
{ "payload": { "action": "ban" } }
```

`action`：`ban`（默认）或 `unban`。被封禁节点轮询返回 4002。

### 2.9 删除节点

`DELETE /api/nodes/:uuid` → 同时删除该节点全部指令与结果记录。

### 2.10 下发指令

`POST /api/tasks`

```json
{
  "payload": {
    "uuid": "2987654321098765432",
    "type": "cmd.exec",
    "payload": { "command": "whoami" }
  }
}
```

- `uuid` 为 `*` 时广播给所有非封禁节点，返回 `ids` 数组。
- `type` 规则：`^[a-z0-9_.-]{3,64}$`，由服务端透传，不解释语义。
- 内层 `payload` 必须是 JSON 对象。

返回：`data: { "ids": [12], "count": 1 }`

### 2.11 指令列表

`GET /api/tasks?page=1&size=20&status=pending&uuid=<uuid>&type=cmd.exec`

返回字段：`id / uuid / type / payload / status / created_by / created_at / acked_at / done_at`。

### 2.12 指令详情（含最新结果）

`GET /api/tasks/:id` → `data: { "task": {...}, "result": {...} | null }`

### 2.13 删除待领取指令

`DELETE /api/tasks/:id`，仅允许删除 `pending` 状态。

### 2.14 结果

| 接口 | 说明 |
| --- | --- |
| `GET /api/results?limit=30&uuid=<uuid>` | 最近结果 |
| `GET /api/results/task/:taskId` | 某条指令的全部结果 |
| `GET /api/results/:id/file` | 下载结果关联文件（二进制流） |

结果对象：

```json
{
  "id": 7, "task_id": 12, "uuid": "298...",
  "code": 0,
  "stdout": "hello",
  "stderr": "",
  "file_path": "uploads/nodes/298.../20261212-abc-file.bin",
  "uploaded_at": "2026-12-12 10:00:05"
}
```

### 2.15 系统

| 接口 | 鉴权 | 说明 |
| --- | --- | --- |
| `GET /api/system/installed` | 无 | `{ installed, version, php }` |
| `GET /api/system/health` | 无 | `{ status, version, php, installed, db, time }` |
| `GET /api/system/stats` | 管理员 | 节点/指令统计 |
| `POST /api/system/install` | 无（仅首次） | 执行安装，写安装锁 |

`POST /api/system/install` 参数：

```json
{
  "payload": {
    "username": "admin",
    "password": "admin1324",
    "db_type": "sqlite",
    "poll_interval": 5,
    "force_https": true,
    "db_host": "127.0.0.1",
    "db_port": 3306,
    "db_name": "ratbridge",
    "db_user": "root",
    "db_pass": ""
  }
}
```

---

## 3. Agent（被控端）接口规范

> 本节是学生自行实现 Agent 的唯一依据。服务端不提供 Agent 代码。

### 3.1 通用要求

1. 必须使用 HTTPS（TLS 1.2+），校验服务端证书；实验环境可自签名。
2. 所有请求使用统一请求信封，`type` 建议用下表取值。
3. 所有响应都必须检查 `ok/code`，不要假设成功。
4. 网络异常、超时（建议 10 秒）时退避重试：1s → 2s → 4s，上限 30s。
5. 日志中不要打印完整 token。

### 3.2 注册

`POST /api/node/register`（无需 uuid/token）

```json
{
  "ver": "1.0",
  "type": "node.register",
  "uuid": "",
  "token": "",
  "ts": 1734000000,
  "payload": {
    "hostname": "lab-pc",
    "os": "windows",
    "arch": "amd64",
    "version": "client-1.0.0"
  }
}
```

返回：

```json
{
  "ok": true, "code": 0,
  "data": {
    "uuid": "2987654321098765432",
    "token": "3f9a...（64 hex）",
    "poll_interval": 5,
    "server_ts": 1734000001
  }
}
```

**必须**把 `uuid` 与 `token` 持久化到本地（如文件/注册表），后续启动复用，不得重复注册。
建议同时记录 `poll_interval` 作为默认轮询周期。

### 3.3 轮询

`POST /api/node/poll`（需要 uuid + token）

```json
{
  "ver": "1.0",
  "type": "node.poll",
  "uuid": "2987654321098765432",
  "token": "3f9a...",
  "ts": 1734000005,
  "payload": {
    "hostname": "lab-pc",
    "os": "windows",
    "arch": "amd64",
    "version": "client-1.0.0",
    "wait": 0,
    "results": []
  }
}
```

| 字段 | 说明 |
| --- | --- |
| hostname/os/arch/version | 可选，服务端会刷新节点信息 |
| wait | 可选长轮询秒数，0-20；服务端最多挂起该时长等待新指令 |
| results | 可选，顺带上报执行结果（结构同 3.4 的单个结果） |

返回：

```json
{
  "ok": true, "code": 0,
  "data": {
    "tasks": [
      { "id": 12, "type": "cmd.exec", "payload": { "command": "whoami" }, "status": "acked", "created_at": "..." }
    ],
    "accepted": 0,
    "poll_interval": 5,
    "server_ts": 1734000006
  }
}
```

- `tasks` 为空数组表示暂无指令。
- 服务端领取即把状态置为 `acked`，**同一指令不会被重复下发**（除非服务端重置状态）。
- 建议轮询周期 = `poll_interval` ± 随机抖动 0~2 秒，避免同步尖峰。

### 3.4 上报结果

`POST /api/node/result`

单个：

```json
{
  "payload": {
    "task_id": 12,
    "code": 0,
    "stdout": "lab-pc\\admin",
    "stderr": ""
  }
}
```

批量：

```json
{
  "payload": {
    "results": [
      { "task_id": 12, "code": 0, "stdout": "ok", "stderr": "" },
      { "task_id": 13, "code": 1, "stdout": "", "stderr": "not found" }
    ]
  }
}
```

- `code=0` → 任务标记 `done`；非 0 → `failed`。
- `stdout/stderr` 单字段超过 256KB 会被服务端截断。
- 重复上报会追加新结果记录，任务详情/列表取最新一条。

### 3.5 上传文件

`POST /api/node/upload`

```json
{
  "payload": {
    "task_id": 12,
    "filename": "report.zip",
    "content_base64": "UEsDBBQAAAAI..."
  }
}
```

- 单文件上限默认 10MB（服务端配置 `upload_max_bytes`）。
- 返回：`{ "file": "uploads/nodes/<uuid>/...", "size": 12345, "sha256": "..." }`
- 带 `task_id` 时自动生成一条结果记录并把任务置为 `done`。
- 大文件建议分片后多次调用，自行在 `filename` 中标注分片序号。

### 3.6 下载服务端文件

`GET /api/node/download?name=<文件名>&ver=1.0&type=node.download&ts=<ts>`

- 只能访问自己目录 `uploads/nodes/<uuid>/` 下的文件。
- 成功时返回二进制流（`Content-Disposition: attachment`），失败返回 JSON 错误。
- 由于是 GET，uuid/token 需要放在查询参数里（或改用头部 `Authorization: Bearer <token>` 并配合 `uuid` 查询）。

### 3.7 指令类型约定（服务端不解析，仅透传）

| type | 建议 payload | 说明 |
| --- | --- | --- |
| `cmd.exec` | `{ "command": "...", "timeout": 30 }` | 执行命令 |
| `sys.info` | `{}` | 采集系统信息 |
| `file.download` | `{ "path": "...", "max_bytes": 10485760 }` | 采集文件并上传 |
| `file.upload` | `{ "name": "...", "content_base64": "..." }` | 下发文件到被控端 |
| `script.run` | `{ "lang": "python", "code": "..." }` | 运行脚本 |
| `ping` | `{}` | 连通性测试 |

> 学生可自定义 type，只要满足正则 `^[a-z0-9_.-]{3,64}$`。

### 3.8 Agent 主循环伪代码

```
if 本地存在 uuid && token:
    loop:
        resp = POST /api/node/poll {uuid, token, payload:{..., results: pendingResults}}
        if resp.ok:
            for task in resp.data.tasks:
                result = execute(task)          // 自行实现
                pendingResults.append(result)
            if pendingResults not empty:
                POST /api/node/result {results: pendingResults}
                pendingResults.clear()
        else if resp.code == 4002:
            // token 失效：回到注册流程或提示人工处理
        sleep(resp.data.poll_interval or 5, jitter)
else:
    reg = POST /api/node/register {hostname, os, arch, version}
    save(reg.uuid, reg.token)
    goto loop
```

---

## 4. curl 示例

```bash
# 健康检查
curl -s https://host/api/system/health

# 登录
curl -s -X POST https://host/api/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"ver":"1.0","type":"auth.login","ts":'$(date +%s)',"payload":{"username":"admin","password":"admin1324"}}'

# 下发指令（替换 TOKEN）
curl -s -X POST https://host/api/tasks \
  -H 'Content-Type: application/json' \
  -H 'Authorization: Bearer <TOKEN>' \
  -d '{"ver":"1.0","type":"task.create","ts":'$(date +%s)',"payload":{"uuid":"*","type":"cmd.exec","payload":{"command":"whoami"}}}'

# Agent 注册
curl -s -X POST https://host/api/node/register \
  -H 'Content-Type: application/json' \
  -d '{"ver":"1.0","type":"node.register","ts":'$(date +%s)',"payload":{"hostname":"lab-pc","os":"linux","arch":"amd64","version":"1.0.0"}}'
```
