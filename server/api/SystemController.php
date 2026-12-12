<?php
declare(strict_types=1);

namespace Bridge\Api;

use Bridge\ApiException;
use Bridge\Auth;
use Bridge\Bootstrap;
use Bridge\Config;
use Bridge\Controller;
use Bridge\Db;
use Bridge\Request;
use Bridge\Schema;

/**
 * 系统：安装状态、健康检查、统计、安装执行。
 */
final class SystemController extends Controller
{
    /** GET /api/system/installed */
    public function installed(Request $req, array $params): array
    {
        return [
            'installed' => Config::installed(),
            'version'   => Bootstrap::VERSION,
            'php'       => PHP_VERSION,
        ];
    }

    /** GET /api/system/health */
    public function health(Request $req, array $params): array
    {
        $db = false;
        if (Config::installed()) {
            try {
                Db::query('SELECT 1');
                $db = true;
            } catch (\Throwable) {
                $db = false;
            }
        }

        return [
            'status'    => $db ? 'ok' : 'degraded',
            'version'   => Bootstrap::VERSION,
            'php'       => PHP_VERSION,
            'installed' => Config::installed(),
            'db'        => $db,
            'time'      => gmdate('c'),
        ];
    }

    /** GET /api/system/stats */
    public function stats(Request $req, array $params): array
    {
        $nodesTotal = (int) (Db::fetch('SELECT COUNT(*) AS c FROM nodes')['c'] ?? 0);
        $nodesOnline = (int) (Db::fetch("SELECT COUNT(*) AS c FROM nodes WHERE status = 'online'")['c'] ?? 0);
        $tasksPending = (int) (Db::fetch("SELECT COUNT(*) AS c FROM tasks WHERE status IN ('pending','acked','running')")['c'] ?? 0);
        $tasksDone = (int) (Db::fetch("SELECT COUNT(*) AS c FROM tasks WHERE status IN ('done','failed')")['c'] ?? 0);

        return [
            'nodes_total'    => $nodesTotal,
            'nodes_online'   => $nodesOnline,
            'tasks_pending'  => $tasksPending,
            'tasks_finished' => $tasksDone,
            'server_time'    => gmdate('c'),
        ];
    }

    /** POST /api/system/install */
    public function install(Request $req, array $params): array
    {
        if (Config::installed()) {
            throw new ApiException(ApiException::INSTALLED, '系统已安装，如需重装请手动删除 uploads/install/install.lock', 409);
        }

        $p = $req->payload();

        $username = trim((string) ($p['username'] ?? ''));
        $password = (string) ($p['password'] ?? '');
        $dbType = strtolower((string) ($p['db_type'] ?? 'sqlite'));
        $pollInterval = max(1, min(60, (int) ($p['poll_interval'] ?? 5)));
        $forceHttps = !empty($p['force_https']);

        if (preg_match('/^[A-Za-z0-9_]{3,32}$/', $username) !== 1) {
            throw ApiException::param('管理员用户名需为 3-32 位字母/数字/下划线');
        }
        if (strlen($password) < 8) {
            throw ApiException::param('管理员密码至少 8 位');
        }
        if (!in_array($dbType, ['sqlite', 'mysql'], true)) {
            throw ApiException::param('db_type 仅支持 sqlite / mysql');
        }

        $db = ['type' => $dbType];
        if ($dbType === 'mysql') {
            $host = trim((string) ($p['db_host'] ?? '127.0.0.1'));
            $port = (int) ($p['db_port'] ?? 3306);
            $dbName = trim((string) ($p['db_name'] ?? 'ratbridge'));
            $dbUser = (string) ($p['db_user'] ?? 'root');
            $dbPass = (string) ($p['db_pass'] ?? '');

            if (preg_match('/^[A-Za-z0-9_]{1,64}$/', $dbName) !== 1) {
                throw ApiException::param('数据库名仅允许字母/数字/下划线');
            }
            if ($port < 1 || $port > 65535) {
                throw ApiException::param('数据库端口不合法');
            }

            $this->ensureMysqlDatabase($host, $port, $dbName, $dbUser, $dbPass);

            $db += [
                'host'     => $host,
                'port'     => $port,
                'database' => $dbName,
                'username' => $dbUser,
                'password' => $dbPass,
            ];
        } else {
            $db['path'] = Bootstrap::root() . '/uploads/config/db.sqlite';
        }

        $config = [
            'app'           => ['name' => 'RAT Bridge', 'version' => Bootstrap::VERSION],
            'db'            => $db,
            'jwt_secret'    => bin2hex(random_bytes(32)),
            'node_id'       => random_int(1, 1023),
            'poll_interval' => $pollInterval,
            'force_https'   => $forceHttps,
            'rate_limit'    => 240,
            'installed_at'  => gmdate('c'),
        ];

        $configWritten = false;
        try {
            if (!Config::write($config)) {
                throw ApiException::internal('写入配置文件失败，请检查 uploads/config 目录权限');
            }
            $configWritten = true;

            Db::reset();
            Schema::create(Db::pdo());

            Db::insert(
                'INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)',
                [$username, Auth::hashPassword($password), Schema::now()]
            );

            $lock = [
                'installed_at' => gmdate('c'),
                'version'      => Bootstrap::VERSION,
                'db_type'      => $dbType,
                'admin'        => $username,
                'checksum'     => hash('sha256', (string) file_get_contents(Config::path())),
            ];
            $lockPath = Config::lockPath();
            if (file_put_contents($lockPath, (string) json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
                throw ApiException::internal('写入安装锁失败，请检查 uploads/install 目录权限');
            }
            @chmod($lockPath, 0640);
        } catch (\Throwable $e) {
            if ($configWritten) {
                @unlink(Config::path());
            }
            @unlink(Config::lockPath());
            Db::reset();
            if ($e instanceof ApiException) {
                throw $e;
            }
            throw ApiException::internal('安装失败: ' . $e->getMessage());
        }

        return [
            'installed'     => true,
            'version'       => Bootstrap::VERSION,
            'admin'         => $username,
            'poll_interval' => $pollInterval,
            'login_url'     => '/',
        ];
    }

    private function ensureMysqlDatabase(string $host, int $port, string $dbName, string $user, string $pass): void
    {
        try {
            $pdo = new \PDO(
                sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port),
                $user,
                $pass,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );
            $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $dbName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\Throwable $e) {
            throw ApiException::internal('连接 MySQL 失败: ' . $e->getMessage());
        }
    }
}
