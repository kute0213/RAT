<?php
declare(strict_types=1);

use Bridge\Bootstrap;
use Bridge\Config;

require __DIR__ . '/core/Bootstrap.php';

\Bridge\Bootstrap::boot();

$installed = Config::installed();
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
if ($base === '.' || $base === '\\') {
    $base = '';
}

$checks = [
    'PHP >= 8.1'            => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO 扩展'              => extension_loaded('pdo'),
    'PDO SQLite'            => extension_loaded('pdo_sqlite'),
    'OpenSSL 扩展'          => extension_loaded('openssl'),
    'JSON 扩展'             => extension_loaded('json'),
    'uploads/config 可写'   => is_writable(Bootstrap::root() . '/uploads/config'),
    'uploads/install 可写'  => is_writable(Bootstrap::root() . '/uploads/install'),
    'uploads/nodes 可写'    => is_writable(Bootstrap::root() . '/uploads/nodes'),
    'uploads/logs 可写'     => is_writable(Bootstrap::root() . '/uploads/logs'),
];
$ready = !in_array(false, $checks, true);

$lockInfo = null;
if ($installed) {
    $raw = @file_get_contents(Config::lockPath());
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $lockInfo = is_array($decoded) ? $decoded : [];
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装向导 · RAT Bridge</title>
<style>
* { box-sizing: border-box; }
body {
  margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 32px 16px;
  background: radial-gradient(1200px 600px at 20% -10%, #1c2b4a 0%, #0b0f17 55%, #07090d 100%);
  color: #e6edf7; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
}
.card {
  width: 100%; max-width: 720px; background: rgba(18, 24, 36, .92); border: 1px solid #23304a;
  border-radius: 16px; padding: 30px 32px 34px; box-shadow: 0 24px 60px rgba(0,0,0,.45);
}
h1 { font-size: 22px; margin: 0 0 6px; letter-spacing: .3px; }
.sub { color: #8a97ad; font-size: 13px; margin-bottom: 22px; line-height: 1.7; }
.tag { display: inline-block; font-size: 11px; padding: 2px 8px; border-radius: 999px; border: 1px solid #2c3b58; color: #7aa2ff; margin-left: 8px; vertical-align: middle; }
.row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
@media (max-width: 620px) { .row { grid-template-columns: 1fr; } .card { padding: 22px; } }
label { display: block; font-size: 12px; color: #93a1b8; margin: 14px 0 6px; }
input[type=text], input[type=password], input[type=number], select {
  width: 100%; padding: 10px 12px; border-radius: 10px; border: 1px solid #2a3b58;
  background: #0d131f; color: #e6edf7; font-size: 14px; outline: none;
}
input:focus, select:focus { border-color: #3b82f6; }
code { background: #0d131f; border: 1px solid #22304a; border-radius: 6px; padding: 1px 6px; font-size: 12px; color: #9db4dd; }
.btn { display: inline-block; padding: 11px 20px; border-radius: 10px; background: #3b82f6; color: #fff; text-decoration: none; font-size: 14px; border: 0; cursor: pointer; }
.btn:disabled { background: #334155; cursor: not-allowed; }
</style>
</head>
<body>
<div class="card">
<?php if ($installed): ?>
  <h1>系统已安装 <span class="tag">LOCKED</span></h1>
  <p class="sub">检测到安装锁 <code>uploads/install/install.lock</code>，安装入口已锁定。</p>
  <table style="width:100%;border-collapse:collapse;font-size:13px;">
    <tr><td style="color:#8a97ad;padding:6px 0;width:120px;">安装时间</td><td><?= htmlspecialchars((string) ($lockInfo['installed_at'] ?? '-')) ?></td></tr>
    <tr><td style="color:#8a97ad;padding:6px 0;">版本</td><td><?= htmlspecialchars((string) ($lockInfo['version'] ?? '-')) ?></td></tr>
    <tr><td style="color:#8a97ad;padding:6px 0;">数据库类型</td><td><?= htmlspecialchars((string) ($lockInfo['db_type'] ?? '-')) ?></td></tr>
    <tr><td style="color:#8a97ad;padding:6px 0;">管理员</td><td><?= htmlspecialchars((string) ($lockInfo['admin'] ?? '-')) ?></td></tr>
  </table>
  <p class="sub" style="margin-top:18px;">
    如需重装，请先手动删除 <code>uploads/install/install.lock</code> 与 <code>uploads/config/config.php</code>，再刷新本页面。
  </p>
  <a class="btn" href="<?= htmlspecialchars($base) ?>/">进入控制台</a>
<?php else: ?>
  <h1>RAT Bridge 安装向导</h1>
  <p class="sub">中转服务器 · HTTPS 轮询协议 · 仅限授权设备与隔离实验环境使用</p>

  <div style="background:#0e1420;border:1px solid #22304a;border-radius:12px;padding:14px 16px;font-size:13px;margin-bottom:8px;">
    <?php foreach ($checks as $name => $ok): ?>
      <div style="display:flex;justify-content:space-between;padding:3px 0;">
        <span style="color:#a8b4c8;"><?= htmlspecialchars($name) ?></span>
        <span style="color:<?= $ok ? '#34d399' : '#f87171' ?>;"><?= $ok ? '通过' : '未通过' ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <form id="installForm" autocomplete="off">
    <div class="row">
      <div>
        <label>管理员用户名</label>
        <input type="text" name="username" value="admin" required minlength="3" maxlength="32">
      </div>
      <div>
        <label>管理员密码（至少 8 位）</label>
        <input type="password" name="password" required minlength="8" placeholder="请设置强密码">
      </div>
    </div>

    <div class="row">
      <div>
        <label>数据库类型</label>
        <select name="db_type" id="dbType">
          <option value="sqlite">SQLite（推荐，零配置）</option>
          <option value="mysql">MySQL</option>
        </select>
      </div>
      <div>
        <label>轮询间隔（秒）</label>
        <input type="number" name="poll_interval" value="5" min="1" max="60">
      </div>
    </div>

    <div id="mysqlBox" style="display:none;">
      <div class="row">
        <div><label>MySQL 主机</label><input type="text" name="db_host" value="127.0.0.1"></div>
        <div><label>端口</label><input type="number" name="db_port" value="3306"></div>
      </div>
      <div class="row">
        <div><label>数据库名</label><input type="text" name="db_name" value="ratbridge"></div>
        <div><label>用户名</label><input type="text" name="db_user" value="root"></div>
      </div>
      <label>密码</label>
      <input type="password" name="db_pass" value="">
    </div>

    <label style="display:flex;align-items:center;gap:8px;margin-top:18px;color:#a8b4c8;">
      <input type="checkbox" name="force_https" checked style="width:16px;height:16px;">
      强制 HTTPS（生产环境必须开启）
    </label>

    <div id="msg" style="margin-top:16px;font-size:13px;min-height:20px;"></div>

    <button type="submit" id="submitBtn" class="btn" style="margin-top:14px;width:100%;font-size:15px;" <?= $ready ? '' : 'disabled' ?>>
      开始安装
    </button>
  </form>
<?php endif; ?>
</div>

<script>
(function () {
  const base = <?= json_encode($base) ?>;
  const dbType = document.getElementById('dbType');
  if (dbType) {
    dbType.addEventListener('change', function () {
      document.getElementById('mysqlBox').style.display = this.value === 'mysql' ? '' : 'none';
    });
  }

  const form = document.getElementById('installForm');
  if (!form) return;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    const msg = document.getElementById('msg');
    const btn = document.getElementById('submitBtn');
    const fd = new FormData(form);

    const payload = {
      username: fd.get('username'),
      password: fd.get('password'),
      db_type: fd.get('db_type'),
      poll_interval: Number(fd.get('poll_interval') || 5),
      force_https: fd.get('force_https') ? true : false,
      db_host: fd.get('db_host'),
      db_port: Number(fd.get('db_port') || 3306),
      db_name: fd.get('db_name'),
      db_user: fd.get('db_user'),
      db_pass: fd.get('db_pass')
    };

    btn.disabled = true;
    btn.textContent = '安装中...';
    msg.style.color = '#93a1b8';
    msg.textContent = '正在写入配置并初始化数据库...';

    try {
      const res = await fetch(base + '/api/system/install', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ver: '1.0', type: 'system.install', ts: Math.floor(Date.now() / 1000), payload: payload })
      });
      const data = await res.json();
      if (data.ok) {
        msg.style.color = '#34d399';
        msg.textContent = '安装成功，正在跳转...';
        setTimeout(function () { location.href = base + '/'; }, 900);
      } else {
        msg.style.color = '#f87171';
        msg.textContent = '安装失败：' + (data.msg || '未知错误');
        btn.disabled = false;
        btn.textContent = '重试安装';
      }
    } catch (err) {
      msg.style.color = '#f87171';
      msg.textContent = '请求失败：' + err;
      btn.disabled = false;
      btn.textContent = '重试安装';
    }
  });
})();
</script>
</body>
</html>
