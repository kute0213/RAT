# server · 部署速查

完整说明见 [docs/07-部署文档.md](docs/07-部署文档.md)。这里只放最短路径。

## 1. 要求

PHP ≥ 8.1，扩展 `pdo_sqlite` `json` `mbstring` `openssl`，必须 HTTPS。

## 2. 配置

```bash
cp .env.example .env
# 填入 APP_KEY、SECURITY_PEPPER（各 32 位十六进制）
```

## 3. 初始化

```bash
php script/init.php --migrate --admin=admin --password=admin1324
```

## 4. 指向 Web 根

网站根目录设为 `server/public/`，其余目录保持在 Web 根之外。

## 5. 验证

```bash
curl -s https://你的域名/api/v1/health
```

---

**范围声明**：本目录只提供服务端。不含任何终端程序、命令执行或文件读写能力，仅限自有设备与隔离实验环境。见 [docs/08-安全与授权边界.md](docs/08-安全与授权边界.md)。
