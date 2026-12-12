# RAT Bridge

> **仅用于授权设备与隔离实验学习环境。**
> 这是一个 PHP 编写的 HTTPS 轮询中转服务端示例项目，用于教学演示「控制端—中转—被控端」的协议分层与队列设计。不含任何被控端代码，被控端由学生依据 API 文档自行实现。请勿用于未授权设备或生产网络。

## 组成

- **server/** — 完整服务端（安装向导、管理 API、Agent API、Web 控制台、文档）
- **被控端** — 不在本仓库内，接口规范见 [server/docs/API.md](server/docs/API.md)

## 快速开始

```bash
# 上传 server/ 到站点根目录并启用 HTTPS，然后访问：
https://your-domain/install.php
```

默认管理员账号：`admin` / `admin1324`（安装后请立即修改）。

## 文档

| 文档 | 说明 |
| --- | --- |
| [server/docs/README.md](server/docs/README.md) | 项目总览 |
| [server/docs/IMPLEMENTATION.md](server/docs/IMPLEMENTATION.md) | 实现设计 |
| [server/docs/API.md](server/docs/API.md) | API 文档（含 Agent 规范） |
| [server/docs/DB.md](server/docs/DB.md) | 数据库设计 |
| [server/docs/DEV_GUIDE.md](server/docs/DEV_GUIDE.md) | 开发规范 |
| [server/docs/DEPLOY.md](server/docs/DEPLOY.md) | 部署说明 |

## 许可与免责

本项目仅用于教学与隔离实验。使用者须确保对目标设备拥有明确授权，并遵守所在地法律法规。
