# 数据库设计

> 默认 SQLite（`uploads/config/db.sqlite`），可选 MySQL。
> 所有时间字段统一 `VARCHAR(32)`，存 **UTC** 的 `YYYY-MM-DD HH:MM:SS` 字符串，展示时由前端转本地时区。

---

## 1. 表总览

| 表 | 作用 |
| --- | --- |
| `admins` | 管理员账户 |
| `nodes` | 被控端节点（UUID + Token） |
| `tasks` | 下发的指令队列 |
| `results` | 指令执行结果 |
| `settings` | 键值配置（预留） |

---

## 2. admins

```sql
CREATE TABLE admins (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  username      VARCHAR(64)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,   -- password_hash(PASSWORD_BCRYPT)
  last_login    VARCHAR(32)  DEFAULT NULL,
  created_at    VARCHAR(32)  NOT NULL
);
```

| 字段 | 说明 |
| --- | --- |
| username | 3-32 位字母/数字/下划线 |
| password_hash | bcrypt 哈希，禁止明文 |
| last_login | 最近一次登录成功时间（UTC） |

---

## 3. nodes

```sql
CREATE TABLE nodes (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid       VARCHAR(32)  NOT NULL UNIQUE,   -- 雪花风格十进制字符串
  token      VARCHAR(128) NOT NULL,          -- 64 hex 随机令牌
  hostname   VARCHAR(128) DEFAULT '',
  ip         VARCHAR(64)  DEFAULT '',
  os         VARCHAR(64)  DEFAULT '',
  arch       VARCHAR(32)  DEFAULT '',
  version    VARCHAR(32)  DEFAULT '',
  status     VARCHAR(16)  NOT NULL DEFAULT 'offline',  -- online/offline/banned
  last_seen  VARCHAR(32)  DEFAULT NULL,
  created_at VARCHAR(32)  NOT NULL
);
```

约定：

- `uuid` 由服务端生成，永不重复；Agent 必须持久化。
- `token` 与 `uuid` 绑定，重置后旧值立即失效。
- 在线判定：`status='online'` 且 `last_seen >= now-90s`（接口层计算，不落库）。
- `status='banned'` 时轮询直接返回 `4002`。

索引：`idx_nodes_status(status)`。

---

## 4. tasks

```sql
CREATE TABLE tasks (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  uuid       VARCHAR(32) NOT NULL,          -- 目标节点 UUID
  type       VARCHAR(64) NOT NULL,          -- 如 cmd.exec
  payload    TEXT        DEFAULT NULL,      -- JSON 字符串
  status     VARCHAR(16) NOT NULL DEFAULT 'pending',
  created_by VARCHAR(64) NOT NULL,
  created_at VARCHAR(32) NOT NULL,
  acked_at   VARCHAR(32) DEFAULT NULL,
  done_at    VARCHAR(32) DEFAULT NULL
);
```

状态机：

```
pending ──(Agent 轮询领取)──> acked ──(结果 code=0)──> done
                                   └──(结果 code≠0)──> failed
```

- 只有 `pending` 可被删除。
- 广播下发（`uuid=*`）会为每个目标节点各生成一条记录。

索引：`idx_tasks_uuid_status(uuid, status)`、`idx_tasks_created(created_at)`。

---

## 5. results

```sql
CREATE TABLE results (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  task_id     INTEGER NOT NULL,
  uuid        VARCHAR(32) NOT NULL,
  code        INTEGER NOT NULL DEFAULT 0,
  stdout      TEXT DEFAULT NULL,
  stderr      TEXT DEFAULT NULL,
  file_path   VARCHAR(255) DEFAULT NULL,   -- 相对项目根目录
  uploaded_at VARCHAR(32) NOT NULL
);
```

- 同一任务可有多条结果，接口取最新一条。
- `stdout/stderr` 单字段超过 256KB 会被截断并追加 `...[truncated]`。
- `file_path` 形如 `uploads/nodes/<uuid>/<stored-name>`，管理端下载时会做 realpath 越界校验。

索引：`idx_results_task(task_id)`。

---

## 6. settings

```sql
CREATE TABLE settings (
  k VARCHAR(128) NOT NULL PRIMARY KEY,
  v TEXT DEFAULT NULL
);
```

预留给后续功能（如公告、Agent 版本策略），当前未使用。

---

## 7. MySQL 差异

- 主键：`INTEGER PRIMARY KEY AUTO_INCREMENT`
- 索引内联在 `CREATE TABLE` 中（MySQL 不支持 `CREATE INDEX IF NOT EXISTS`）
- 连接串强制 `utf8mb4`
- 字符集 `utf8mb4_unicode_ci`，安装时自动 `CREATE DATABASE IF NOT EXISTS`

---

## 8. 初始化与迁移

- 建表逻辑集中在 [`core/Schema.php`](../core/Schema.php)，安装时执行，幂等（`IF NOT EXISTS`）。
- 修改表结构时：
  1. 更新 `Schema::statements()`；
  2. 在 `docs/DB.md` 同步字段说明；
  3. 已部署实例需要手工执行变更 SQL（当前版本不内置迁移器）。
