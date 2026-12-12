# 开发规范

> 适用于后续所有对 `server/` 的修改。提交前请逐条自检。

---

## 1. 架构分层

```
请求 → index.php → App（静态资源 / 异常兜底）
                 → Router（路由表 core/config/routes.php）
                 → Middleware（core/middleware/，信封 → 鉴权 → 限流）
                 → Controller（api/，只做参数校验 + 编排）
                 → Core 服务（core/，业务与数据访问）
                 → Db（PDO 预处理）
```

职责边界：

| 层 | 可以做 | 不可以做 |
| --- | --- | --- |
| Controller | 读取 `payload`、参数校验、调用 Core、返回数组 | 写 SQL、直接 `echo`、设置响应头 |
| Core 服务 | 业务规则、SQL、事务 | 读取 `$_GET/$_POST`、依赖 HTTP 上下文 |
| Middleware | 鉴权、限流、协议校验 | 业务逻辑 |
| Schema | DDL 定义 | 运行时 CURD |

---

## 2. 目录约定

| 目录 | 说明 | 是否可被访问 |
| --- | --- | --- |
| `public/` | 前端静态资源（控制台） | 只读直出 |
| `api/` | 控制器，命名空间 `Bridge\Api` | 禁止直接访问 `.php` |
| `core/` | 框架与服务，`Bridge\` | 禁止访问 |
| `core/middleware/` | 中间件，`Bridge\Middleware` | 禁止访问 |
| `core/config/` | 路由表 `routes.php`、配置示例 | 禁止访问 |
| `uploads/` | **所有运行时文件**：配置/安装锁/数据库/上传/缓存/日志/临时 | 禁止访问（PHP 读写） |
| `script/` | **杂物**：手动脚本 | 禁止访问，且禁止被任何代码引用 |
| `docs/` | 文档 | 禁止访问 |

> 运行时产生的任何文件都必须落在 `uploads/` 下并按用途建子目录，禁止在 `core/`、`public/` 等目录写入运行时数据。

---

## 3. 编码规范

1. `declare(strict_types=1);` 必须写在每个 PHP 文件首行。
2. 命名空间 `Bridge\...`，类名 PascalCase，方法 camelCase。
3. 所有 SQL 必须使用 `Db::query/fetch/fetchAll/insert/execute` 的**参数绑定**，禁止字符串拼接用户输入。
4. 所有响应必须通过 `Response::ok()` / `Response::error()`，控制器返回数组即可，禁止 `echo json_encode`。
5. 所有业务失败抛 `ApiException`，不要返回 `false` 或静默吞掉。
6. 时间统一 UTC：`gmdate('Y-m-d H:i:s')`，禁止 `date()`。
7. 禁止使用 `eval`、`exec`、`system`、`passthru`、`shell_exec`、`popen`、`proc_open`。
8. 文件路径拼接后必须 `realpath` 校验是否位于允许目录内。
9. 输出到 HTML 的内容必须转义（前端 `esc()`）。
10. 不在代码中硬编码密钥；`jwt_secret` 只存在于 `uploads/config/config.php`。

---

## 4. 新增接口流程

1. 在 `api/XxxController.php` 增加方法，签名固定：

```php
public function action(Request $req, array $params): array
```

2. 在 `core/config/routes.php` 按分组登记：

```php
['POST', '/api/xxx', [XxxController::class, 'action'], [
    EnvelopeMiddleware::class, AdminAuthMiddleware::class, RateLimitMiddleware::class,
], ['rate' => 60]],
```

3. 在 `docs/API.md` 补接口说明（请求/响应/错误码）。
4. 本地语法检查：`php -l` 全部改动文件。
5. 冒烟测试：登录 → 调用新接口 → 检查错误分支（无 token / 错 token / 缺参数）。
6. 更新 `README.md` 的变更记录。

---

## 5. 错误码使用

| 场景 | 码 |
| --- | --- |
| 参数缺失/格式错误 | 4001 |
| 未登录、token 无效、节点被封禁 | 4002 |
| ts 超窗、ver 不是 1.0 | 4003 |
| 触发限流 | 4004 |
| 资源不存在 / 路由不存在 | 4040 |
| 未捕获异常 | 5000 |
| 未安装 | 9001 |
| 重复安装 | 9002 |

新增错误码必须先写入 `ApiException` 常量与 `docs/API.md` 错误码表。

---

## 6. 安全红线

- 生产环境 `force_https = true`，`.htaccess` 强制跳转 HTTPS。
- `uploads/` 全目录禁止执行 PHP（`.htaccess` 双重保护）。
- 节点 token 重置后必须立即失效（当前实现：直接换 token 值）。
- 管理端密码修改后，旧 JWT 在过期前仍有效（无状态 JWT 的已知取舍），文档中已声明。
- 日志中禁止记录密码、完整 token。
- 任何上传文件名必须 `basename` + 白名单字符过滤。

---

## 7. 测试清单（每次改动）

| 项 | 命令/方式 |
| --- | --- |
| 语法 | `find . -name '*.php' -exec php -l {} \;` |
| 未安装拦截 | 删除 lock 后访问 `/api/nodes` 应返回 9001 |
| 安装 | `/install.php` 完整走一遍（SQLite） |
| 安装锁 | 再次访问 install.php 应显示 LOCKED |
| 鉴权 | 无 token 调管理接口返回 4002 |
| Agent 主流程 | register → poll → result → 管理端看到 done |
| 限流 | 循环请求登录接口触发 4004 |
| 越权文件 | `/api/results/1/file` 指向非 uploads 路径应 4040 |

---

## 8. Git 规范

- 分支：`main` 保持可部署；功能分支 `feat/xxx`。
- 提交信息：`feat: ...` / `fix: ...` / `docs: ...` / `chore: ...`。
- 禁止提交：`uploads/config/*`、`uploads/install/install.lock`、`uploads/cache/*`、`uploads/logs/*`、`script/certs/*`、`*.sqlite`。
- 提交者必须为项目所有者本人（不使用自动化代理身份）。
- 每次功能变更同步更新 `docs/README.md` 的变更记录表。
