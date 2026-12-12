# 05 · API 文档

所有接口：`/api/v1/` 前缀，统一信封（见 [03-协议规范](03-协议规范.md)）。下面示例只写 `data` 内容，外层信封省略。

鉴权两套，互不混用：

- 控制台：`Authorization: Bearer <token>`
- 终端：`X-Node-Id` + `X-Timestamp` + `X-Nonce` + `X-Sign`

---

## 1. 路由总览

| 分类 | 方法 | 路径 | 鉴权 | 说明 |
| --- | --- | --- | --- | --- |
| 认证 | POST | `/auth/login` | 无 | 控制台登录 |
| 认证 | POST | `/auth/logout` | 控制台 | 注销当前令牌 |
| 认证 | GET | `/auth/me` | 控制台 | 当前身份与权限 |
| 认证 | POST | `/auth/password` | 控制台 | 修改自己的密码 |
| 认证 | POST | `/auth/token/refresh` | 控制台 | 续期令牌 |
| 节点 | POST | `/node/register` | 无（限流） | 终端注册并领取 UUID |
| 节点 | POST | `/node/heartbeat` | 终端 | 心跳保活 |
| 节点 | GET | `/node/list` | 控制台 | 节点列表（分页/筛选） |
| 节点 | GET | `/node/{uuid}` | 控制台 | 节点详情 |
| 节点 | POST | `/node/{uuid}/label` | 控制台 | 重命名 |
| 节点 | POST | `/node/{uuid}/revoke` | 控制台 | 吊销 |
| 会话 | POST | `/session/open` | 控制台 | 开启会话 |
| 会话 | POST | `/session/close` | 双方 | 关闭会话 |
| 会话 | GET | `/session/list` | 控制台 | 会话列表 |
| 会话 | GET | `/session/{uuid}` | 双方 | 会话详情 |
| 消息 | POST | `/msg/send` | 双方 | 发送消息 |
| 消息 | POST | `/msg/ack` | 双方 | 批量回执 |
| 消息 | GET | `/msg/history` | 控制台 | 历史消息 |
| 通道 | POST | `/channel/poll` | 双方 | 长轮询拉取 |
| 通道 | POST | `/channel/ping` | 双方 | 应用层保活 |
| 管理 | GET | `/admin/audit` | 控制台(admin) | 审计查询 |
| 管理 | GET | `/admin/stats` | 控制台(admin) | 运行统计 |
| 管理 | POST | `/admin/gc` | 控制台(admin) | 手动清理过期数据 |

---

## 2. 认证

### 2.1 POST /auth/login

```json
{ "v": 1, "type": "auth.login",
  "payload": { "username": "admin", "password": "******" } }
```

成功：

```json
{
  "token": "eyJhbGciOi...",
  "expires_at": 1765543200000,
  "admin": { "id": 1, "username": "admin", "role": "admin", "must_change_password": true }
}
```

- 连续失败 5 次锁定 10 分钟（`1103`）。
- `must_change_password=true` 时控制台强制跳转改密页，除 `/auth/password` 外其它接口返回 `1102`。

### 2.2 POST /auth/password

```json
{ "v": 1, "type": "auth.password",
  "payload": { "old_password": "admin1324", "new_password": "新密码" } }
```

规则：长度 ≥ 10，至少含大小写字母与数字；不得与用户名相同；不得与前 3 次历史密码重复。成功后**吊销该账号全部其它令牌**。

### 2.3 GET /auth/me

返回 `id / username / role / created_at / last_login_at / permissions[]`。

### 2.4 POST /auth/logout

吊销当前令牌，`data` 为空对象。

### 2.5 POST /auth/token/refresh

剩余有效期 ≥ 1/2 时才允许续期，否则要求重新登录（防止令牌无限续命）。

---

## 3. 节点

### 3.1 POST /node/register

首次注册请求体：

```json
{ "v": 1, "type": "node.register",
  "payload": { "label": "lab-vm-01", "version": "0.1.0", "fingerprint": "sha256:..." } }
```

成功：

```json
{
  "node_uuid": "N-7K3M9-Q2X4T-8V2R",
  "node_secret": "q8Zr...Base64URL(32B)",
  "issued_at": 1765500000123,
  "poll": { "url": "/api/v1/channel/poll", "wait_ms": 15000, "heartbeat_ms": 20000 }
}
```

**`node_secret` 只返回一次**，服务端不保存明文。终端必须持久化。

### 3.2 POST /node/heartbeat

```json
{ "v": 1, "type": "node.heartbeat",
  "payload": { "state": "idle", "load": 0.12, "version": "0.1.0" } }
```

返回服务端时间与待办数量 `{ "server_ts": 1765500000123, "pending": 3 }`。

### 3.3 GET /node/list

查询参数：`page`、`page_size`、`state`（`online|offline|revoked`）、`q`（按 label 模糊）。

```json
{
  "page": 1, "page_size": 20, "total": 3,
  "items": [
    { "uuid": "N-7K3M9-Q2X4T-8V2R", "label": "lab-vm-01",
      "state": "online", "last_seen_at": 1765500000123,
      "last_ip": "10.0.0.12", "version": "0.1.0", "created_at": 1765400000000 }
  ]
}
```

### 3.4 POST /node/{uuid}/revoke

吊销后：签名校验直接拒绝（`1201`），该节点所有未投递消息标记 `expired`，所有会话自动关闭。**不可撤销**。

---

## 4. 会话

### 4.1 POST /session/open

```json
{ "v": 1, "type": "session.open",
  "payload": { "node_uuid": "N-7K3M9-Q2X4T-8V2R", "title": "演示会话" } }
```

成功：

```json
{ "sid": "S-2P8N5-R1W6Y-3B4Q", "node_uuid": "N-...", "state": "open",
  "created_at": 1765500000123 }
```

节点离线时：`allow_offline_open=true` 则照常创建并排队，否则返回 `1202`。

### 4.2 POST /session/close

`payload.sid`，双方均可调用。关闭后残留消息标记 `expired`。

### 4.3 GET /session/list

按 `state`、`node_uuid`、分页筛选，返回 `unread` 计数。

---

## 5. 消息

### 5.1 POST /msg/send

```json
{ "v": 1, "type": "msg.send",
  "payload": {
    "sid": "S-2P8N5-R1W6Y-3B4Q",
    "to": "N-7K3M9-Q2X4T-8V2R",
    "type": "cmd.request",
    "client_msg_id": "c-1765500000-7f3a",
    "reply_to": null,
    "body": { },
    "ttl": 30000
  } }
```

成功：

```json
{ "id": "M-9X2V4-B7N1Q-5K8T", "seq": 129, "state": "pending", "expire_at": 1765500030123 }
```

规则：
- `type` 必须在白名单（`config/command_whitelist.php`）内，否则 `1600`。
- `client_msg_id` 幂等，重复提交返回同一条记录。
- `to` 必须是当前会话的合法对端，否则 `1302`。
- `body` 序列化后 ≤ 64 KB。

### 5.2 POST /msg/ack

```json
{ "v": 1, "type": "msg.ack", "payload": { "ids": ["M-...", "M-..."] } }
```

返回 `{ "acked": 2, "ignored": 0 }`。

### 5.3 GET /msg/history

参数：`sid`（必填）、`before_seq`、`limit`（默认 50，上限 200）。返回按 `seq` 倒序，仅返回已投递或已回执的消息，**不返回 payload 明文的敏感字段脱敏例外**。

---

## 6. 通道

### 6.1 POST /channel/poll

```json
{ "v": 1, "type": "channel.poll",
  "payload": { "cursor": 128, "wait_ms": 15000, "limit": 50 } }
```

有数据：

```json
{ "messages": [ { "id": "M-...", "type": "cmd.result", "seq": 129, "...": "..." } ],
  "cursor": 129, "timeout": false, "server_ts": 1765500000123 }
```

超时无数据：

```json
{ "messages": [], "cursor": 128, "timeout": true, "server_ts": 1765500015123 }
```

- `wait_ms` 上限 20000，超过按 20000。
- 客户端收到 `timeout: true` 立即发起下一次请求，**不需要退避**。
- 服务端在挂起期间每 250ms 查一次库；连续 3 次查询异常则提前返回 `1901`。

### 6.2 POST /channel/ping

轻量保活，不挂起，返回 `{ "server_ts": ..., "online": true }`。用于移动端切后台等场景。

---

## 7. 管理

### 7.1 GET /admin/audit

参数：`page`、`page_size`、`actor`、`action`、`from`、`to`。

```json
{ "page": 1, "page_size": 20, "total": 42,
  "items": [ { "id": "A-...", "actor_type": "admin", "actor_uuid": "C-...",
               "action": "node.revoke", "target": "N-...",
               "ip": "10.0.0.2", "created_at": 1765500000123 } ] }
```

### 7.2 GET /admin/stats

```json
{ "nodes": { "online": 2, "offline": 1, "revoked": 0 },
  "sessions": { "open": 1 },
  "messages": { "pending": 4, "acked_today": 918 },
  "storage": { "db_bytes": 233472, "log_bytes": 12043 },
  "poll": { "active": 2, "avg_wait_ms": 8200 } }
```

### 7.3 POST /admin/gc

无参数，执行：过期消息标记、5 分钟前 nonce 清理、7 天前日志滚动。返回各类清理条数。

---

## 8. 调用示例

登录并拉取节点：

```bash
TOKEN=$(curl -s https://example.com/api/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"v":1,"type":"auth.login","payload":{"username":"admin","password":"admin1324"}}' \
  | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')

curl -s "https://example.com/api/v1/node/list?page=1&page_size=20" \
  -H "Authorization: Bearer $TOKEN"
```

长轮询：

```bash
curl -s https://example.com/api/v1/channel/poll \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' \
  -d '{"v":1,"type":"channel.poll","payload":{"cursor":0,"wait_ms":15000}}'
```

---

## 9. 约定补充

- 所有时间字段命名以 `_at` 结尾，值为毫秒整数。
- 所有 ID 字段命名以 `uuid` / `id` / `sid` 结尾，禁止混用。
- 布尔字段用 `is_` / `allow_` / `must_` 前缀。
- 接口任何变更必须同 PR 更新本文档，否则不予合并。
