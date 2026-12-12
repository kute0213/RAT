(function () {
  'use strict';

  // ------------------------------------------------------------------
  // 基础工具
  // ------------------------------------------------------------------
  const $ = (sel) => document.querySelector(sel);

  const BASE = (function () {
    let p = location.pathname;
    if (p.endsWith('/index.html')) p = p.slice(0, -'/index.html'.length);
    return p.replace(/\/+$/, '');
  })();

  const state = {
    token: localStorage.getItem('rb_token') || '',
    user: localStorage.getItem('rb_user') || '',
    tab: 'nodes',
    timer: null,
    busy: false
  };

  function esc(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function fmtTime(utc) {
    if (!utc) return '-';
    const iso = String(utc).replace(' ', 'T') + 'Z';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return String(utc);
    const pad = (n) => String(n).padStart(2, '0');
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
      ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  function toast(msg, type) {
    const wrap = $('#toastWrap');
    const node = document.createElement('div');
    node.className = 'toast ' + (type || '');
    node.textContent = msg;
    wrap.appendChild(node);
    setTimeout(() => node.remove(), 3200);
  }

  function badge(status) {
    const map = {
      online: '在线', offline: '离线', banned: '已封禁',
      pending: '待领取', acked: '已领取', running: '执行中',
      done: '完成', failed: '失败'
    };
    return '<span class="badge ' + esc(status) + '">' + esc(map[status] || status) + '</span>';
  }

  // ------------------------------------------------------------------
  // API
  // ------------------------------------------------------------------
  function buildEnvelope(type, payload) {
    return {
      ver: '1.0',
      type: type,
      uuid: 'admin',
      token: state.token,
      ts: Math.floor(Date.now() / 1000),
      payload: payload == null ? {} : payload
    };
  }

  async function api(path, method, payload) {
    method = method || 'GET';
    const type = method.toLowerCase() + '.' + path.replace(/[^a-zA-Z0-9]+/g, '.').replace(/^\.|\.$/g, '');
    const headers = {};
    if (state.token) headers['Authorization'] = 'Bearer ' + state.token;

    let res;
    if (method === 'GET') {
      const env = buildEnvelope(type, null);
      const qs = new URLSearchParams({ ver: env.ver, type: env.type, ts: String(env.ts) });
      const sep = path.indexOf('?') === -1 ? '?' : '&';
      res = await fetch(BASE + path + sep + qs.toString(), { method: 'GET', headers, cache: 'no-store' });
    } else {
      headers['Content-Type'] = 'application/json';
      res = await fetch(BASE + path, {
        method,
        headers,
        cache: 'no-store',
        body: JSON.stringify(buildEnvelope(type, payload))
      });
    }

    let body;
    try {
      body = await res.json();
    } catch (e) {
      throw new Error('服务器返回非 JSON（HTTP ' + res.status + '）');
    }
    if (!body || body.ok !== true) {
      const code = body ? body.code : 0;
      if (code === 4002) {
        logoutLocal();
        throw new Error(body.msg || '登录已过期');
      }
      throw new Error((body && body.msg) || ('请求失败 HTTP ' + res.status));
    }
    return body.data;
  }

  // ------------------------------------------------------------------
  // 登录 / 登出
  // ------------------------------------------------------------------
  function showLogin() {
    $('#appView').classList.add('hidden');
    $('#loginView').classList.remove('hidden');
    $('#loginPass').value = '';
    setTimeout(() => $('#loginUser').focus(), 50);
  }

  function showApp() {
    $('#loginView').classList.add('hidden');
    $('#appView').classList.remove('hidden');
    $('#userName').textContent = state.user || '';
    startTimers();
    switchTab('nodes');
    loadStats();
  }

  function logoutLocal() {
    state.token = '';
    state.user = '';
    localStorage.removeItem('rb_token');
    localStorage.removeItem('rb_user');
    if (state.timer) clearInterval(state.timer);
    showLogin();
  }

  $('#loginForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = $('#loginBtn');
    const msg = $('#loginMsg');
    msg.textContent = '';
    btn.disabled = true;
    btn.textContent = '登录中...';
    try {
      const data = await api('/api/auth/login', 'POST', {
        username: $('#loginUser').value.trim(),
        password: $('#loginPass').value
      });
      state.token = data.token;
      state.user = (data.user && data.user.username) || '';
      localStorage.setItem('rb_token', state.token);
      localStorage.setItem('rb_user', state.user);
      showApp();
      toast('登录成功', 'ok');
    } catch (err) {
      msg.textContent = err.message;
      state.token = '';
    } finally {
      btn.disabled = false;
      btn.textContent = '登录';
    }
  });

  $('#logoutBtn').addEventListener('click', async function () {
    try { await api('/api/auth/logout', 'POST', {}); } catch (e) { /* ignore */ }
    logoutLocal();
    toast('已退出登录');
  });

  // ------------------------------------------------------------------
  // Tab 切换
  // ------------------------------------------------------------------
  const panels = { nodes: '#panel-nodes', tasks: '#panel-tasks', results: '#panel-results', settings: '#panel-settings' };

  function switchTab(tab) {
    state.tab = tab;
    document.querySelectorAll('#tabs .tab').forEach((b) => {
      b.classList.toggle('active', b.dataset.tab === tab);
    });
    Object.keys(panels).forEach((key) => {
      $(panels[key]).classList.toggle('hidden', key !== tab);
    });
    if (tab === 'nodes') loadNodes();
    if (tab === 'tasks') loadTasks();
    if (tab === 'results') loadResults();
    if (tab === 'settings') loadServerInfo();
  }

  $('#tabs').addEventListener('click', function (e) {
    const btn = e.target.closest('.tab');
    if (btn) switchTab(btn.dataset.tab);
  });

  // ------------------------------------------------------------------
  // 统计
  // ------------------------------------------------------------------
  async function loadStats() {
    try {
      const data = await api('/api/system/stats');
      $('#statsBar').innerHTML =
        '<span class="stat">节点 <b>' + data.nodes_online + '</b>/' + data.nodes_total + '</span>' +
        '<span class="stat">待处理 <b>' + data.tasks_pending + '</b></span>' +
        '<span class="stat">已完成 <b>' + data.tasks_finished + '</b></span>';
    } catch (e) { /* 静默 */ }
  }

  // ------------------------------------------------------------------
  // 节点
  // ------------------------------------------------------------------
  async function loadNodes() {
    const body = $('#nodesBody');
    try {
      const status = $('#nodeStatusFilter').value;
      const data = await api('/api/nodes?page=1&size=50' + (status ? '&status=' + encodeURIComponent(status) : ''));
      if (!data.items.length) {
        body.innerHTML = '<tr><td colspan="8" class="empty">暂无节点，等待 Agent 注册</td></tr>';
      } else {
        body.innerHTML = data.items.map((n) => (
          '<tr>' +
          '<td>' + badge(n.status) + '</td>' +
          '<td class="uuid">' + esc(n.uuid) + '</td>' +
          '<td>' + esc(n.hostname || '-') + '</td>' +
          '<td>' + esc(n.ip || '-') + '</td>' +
          '<td>' + esc((n.os || '-') + (n.arch ? ' / ' + n.arch : '')) + '</td>' +
          '<td>' + esc(n.version || '-') + '</td>' +
          '<td>' + esc(fmtTime(n.last_seen)) + '</td>' +
          '<td><div class="actions">' +
          '<button class="btn sm" data-act="task" data-uuid="' + esc(n.uuid) + '">下发</button>' +
          '<button class="btn sm ghost" data-act="detail" data-uuid="' + esc(n.uuid) + '">详情</button>' +
          '<button class="btn sm ghost" data-act="token" data-uuid="' + esc(n.uuid) + '">重置令牌</button>' +
          '<button class="btn sm danger" data-act="ban" data-uuid="' + esc(n.uuid) + '" data-status="' + esc(n.status) + '">' +
          (n.status === 'banned' ? '解封' : '封禁') + '</button>' +
          '</div></td>' +
          '</tr>'
        )).join('');
      }
      $('#nodesFoot').textContent = '共 ' + data.total + ' 个节点';
      window.__nodes = data.items;
    } catch (err) {
      body.innerHTML = '<tr><td colspan="8" class="empty">' + esc(err.message) + '</td></tr>';
    }
  }

  $('#nodesBody').addEventListener('click', async function (e) {
    const btn = e.target.closest('button[data-act]');
    if (!btn) return;
    const uuid = btn.dataset.uuid;
    const act = btn.dataset.act;

    if (act === 'task') {
      openTaskModal(uuid).catch((err) => toast(err.message, 'err'));
      return;
    }
    if (act === 'detail') return openNodeDetail(uuid);

    try {
      if (act === 'token') {
        if (!confirm('重置后旧令牌立即失效，Agent 需重新注册或更新令牌。继续？')) return;
        const data = await api('/api/nodes/' + encodeURIComponent(uuid) + '/token', 'POST', {});
        openModal('节点令牌已重置', '<p>请把新令牌写入 Agent：</p><pre class="pre">' + esc(data.token) + '</pre>');
        loadNodes();
      }
      if (act === 'ban') {
        const banned = btn.dataset.status === 'banned';
        if (!confirm(banned ? '确认解封该节点？' : '确认封禁该节点？')) return;
        await api('/api/nodes/' + encodeURIComponent(uuid) + '/ban', 'POST', { action: banned ? 'unban' : 'ban' });
        toast(banned ? '已解封' : '已封禁', 'ok');
        loadNodes();
      }
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  async function openNodeDetail(uuid) {
    try {
      const n = await api('/api/nodes/' + encodeURIComponent(uuid));
      openModal('节点详情',
        '<ul class="kv">' +
        '<li><span>UUID</span><span class="mono">' + esc(n.uuid) + '</span></li>' +
        '<li><span>状态</span><span>' + badge(n.status) + '</span></li>' +
        '<li><span>主机名</span><span>' + esc(n.hostname || '-') + '</span></li>' +
        '<li><span>IP</span><span>' + esc(n.ip || '-') + '</span></li>' +
        '<li><span>系统</span><span>' + esc(n.os || '-') + '</span></li>' +
        '<li><span>架构</span><span>' + esc(n.arch || '-') + '</span></li>' +
        '<li><span>版本</span><span>' + esc(n.version || '-') + '</span></li>' +
        '<li><span>注册时间</span><span>' + esc(fmtTime(n.created_at)) + '</span></li>' +
        '<li><span>最后在线</span><span>' + esc(fmtTime(n.last_seen)) + '</span></li>' +
        '<li><span>指令总数</span><span>' + esc(n.task_count) + '</span></li>' +
        '</ul>'
      );
    } catch (err) {
      toast(err.message, 'err');
    }
  }

  // ------------------------------------------------------------------
  // 指令
  // ------------------------------------------------------------------
  async function loadTasks() {
    const body = $('#tasksBody');
    try {
      const status = $('#taskStatusFilter').value;
      const uuid = $('#taskUuidFilter').value.trim();
      let q = '/api/tasks?page=1&size=50';
      if (status) q += '&status=' + encodeURIComponent(status);
      if (uuid) q += '&uuid=' + encodeURIComponent(uuid);

      const data = await api(q);
      if (!data.items.length) {
        body.innerHTML = '<tr><td colspan="6" class="empty">暂无指令</td></tr>';
      } else {
        body.innerHTML = data.items.map((t) => (
          '<tr>' +
          '<td>' + esc(t.id) + '</td>' +
          '<td class="uuid">' + esc(t.uuid) + '</td>' +
          '<td class="mono">' + esc(t.type) + '</td>' +
          '<td>' + badge(t.status) + '</td>' +
          '<td>' + esc(fmtTime(t.created_at)) + '</td>' +
          '<td><div class="actions">' +
          '<button class="btn sm ghost" data-act="detail" data-id="' + esc(t.id) + '">详情</button>' +
          (t.status === 'pending'
            ? '<button class="btn sm danger" data-act="del" data-id="' + esc(t.id) + '">删除</button>'
            : '') +
          '</div></td>' +
          '</tr>'
        )).join('');
      }
      $('#tasksFoot').textContent = '共 ' + data.total + ' 条指令';
    } catch (err) {
      body.innerHTML = '<tr><td colspan="6" class="empty">' + esc(err.message) + '</td></tr>';
    }
  }

  $('#tasksBody').addEventListener('click', async function (e) {
    const btn = e.target.closest('button[data-act]');
    if (!btn) return;
    const id = btn.dataset.id;
    try {
      if (btn.dataset.act === 'del') {
        if (!confirm('确认删除该待领取指令？')) return;
        await api('/api/tasks/' + id, 'DELETE', {});
        toast('已删除', 'ok');
        loadTasks();
      }
      if (btn.dataset.act === 'detail') {
        await openTaskDetail(id);
      }
    } catch (err) {
      toast(err.message, 'err');
    }
  });

  async function openTaskDetail(id) {
    const data = await api('/api/tasks/' + encodeURIComponent(id));
    const t = data.task;
    const r = data.result;

    let html = '<ul class="kv">' +
      '<li><span>任务 ID</span><span>' + esc(t.id) + '</span></li>' +
      '<li><span>目标节点</span><span class="mono">' + esc(t.uuid) + '</span></li>' +
      '<li><span>类型</span><span class="mono">' + esc(t.type) + '</span></li>' +
      '<li><span>状态</span><span>' + badge(t.status) + '</span></li>' +
      '<li><span>创建</span><span>' + esc(fmtTime(t.created_at)) + '</span></li>' +
      '<li><span>领取</span><span>' + esc(fmtTime(t.acked_at)) + '</span></li>' +
      '<li><span>完成</span><span>' + esc(fmtTime(t.done_at)) + '</span></li>' +
      '</ul>';

    html += '<h4 style="margin:18px 0 8px;font-size:13px;color:#8a97ad;">指令载荷</h4>' +
      '<pre class="pre">' + esc(JSON.stringify(t.payload, null, 2)) + '</pre>';

    if (r) {
      html += '<h4 style="margin:18px 0 8px;font-size:13px;color:#8a97ad;">执行结果（退出码 ' + esc(r.code) + '）</h4>' +
        '<pre class="pre">' + esc(r.stdout || '(空)') + '</pre>';
      if (r.stderr) {
        html += '<h4 style="margin:14px 0 8px;font-size:13px;color:#f87171;">stderr</h4><pre class="pre">' + esc(r.stderr) + '</pre>';
      }
      if (r.file_path) {
        html += '<h4 style="margin:14px 0 8px;font-size:13px;color:#8a97ad;">关联文件</h4>' +
          '<p class="mono" style="font-size:12px;color:#9db4dd;">' + esc(r.file_path) + '</p>' +
          '<button class="btn sm" data-dl="' + esc(r.id) + '">下载文件</button>';
      }
    } else {
      html += '<p style="color:#8a97ad;font-size:13px;margin-top:16px;">暂无结果回传</p>';
    }

    openModal('指令 #' + t.id, html);

    const dl = $('#modalBody button[data-dl]');
    if (dl) {
      dl.addEventListener('click', () => downloadResult(dl.dataset.dl));
    }
  }

  async function openTaskModal(presetUuid) {
    let nodesCache = window.__nodes;
    if (!nodesCache) {
      try {
        const d = await api('/api/nodes?page=1&size=100');
        nodesCache = d.items;
        window.__nodes = nodesCache;
      } catch (e) {
        nodesCache = [];
      }
    }

    const options = ['<option value="*">* 广播全部节点</option>'].concat(
      nodesCache.map((n) => '<option value="' + esc(n.uuid) + '">' +
        esc((n.hostname || 'unknown') + ' · ' + n.uuid + (n.status === 'online' ? ' · 在线' : '')) +
        '</option>')
    ).join('');

    const html =
      '<div class="field"><label>目标节点</label><select id="taskTarget">' + options + '</select></div>' +
      '<div class="field"><label>指令类型</label>' +
      '<input type="text" id="taskType" list="taskTypes" value="cmd.exec" placeholder="如 cmd.exec">' +
      '<datalist id="taskTypes">' +
      '<option value="cmd.exec"><option value="sys.info"><option value="file.download">' +
      '<option value="file.upload"><option value="script.run"><option value="ping">' +
      '</datalist></div>' +
      '<div class="field"><label>载荷 payload（JSON 对象）</label>' +
      '<textarea id="taskPayload" spellcheck="false">{&#10;  "command": "echo hello"&#10;}</textarea></div>' +
      '<div class="form-msg" id="taskMsg"></div>';

    openModal('下发指令', html, [
      { text: '取消', cls: 'ghost', action: closeModal },
      { text: '下发', cls: 'primary', action: submitTask }
    ]);

    if (presetUuid) {
      const sel = $('#taskTarget');
      if (sel) sel.value = presetUuid;
    }

    async function submitTask() {
      const uuid = $('#taskTarget').value;
      const type = $('#taskType').value.trim();
      const raw = $('#taskPayload').value.trim();
      const msg = $('#taskMsg');
      msg.textContent = '';

      let payload;
      try {
        payload = raw === '' ? {} : JSON.parse(raw);
      } catch (e) {
        msg.textContent = 'payload 不是合法 JSON';
        return;
      }
      if (typeof payload !== 'object' || payload === null || Array.isArray(payload)) {
        msg.textContent = 'payload 必须是 JSON 对象';
        return;
      }

      try {
        const data = await api('/api/tasks', 'POST', { uuid, type, payload });
        closeModal();
        toast('已下发 ' + data.count + ' 条指令', 'ok');
        switchTab('tasks');
      } catch (err) {
        msg.textContent = err.message;
      }
    }
  }

  $('#newTaskBtn').addEventListener('click', function () {
    window.__nodes = null;
    openTaskModal('').catch((err) => toast(err.message, 'err'));
  });

  // ------------------------------------------------------------------
  // 结果
  // ------------------------------------------------------------------
  async function loadResults() {
    const body = $('#resultsBody');
    try {
      const uuid = $('#resultUuidFilter').value.trim();
      const data = await api('/api/results?limit=50' + (uuid ? '&uuid=' + encodeURIComponent(uuid) : ''));
      if (!data.items.length) {
        body.innerHTML = '<tr><td colspan="6" class="empty">暂无结果</td></tr>';
      } else {
        body.innerHTML = data.items.map((r) => (
          '<tr>' +
          '<td>' + esc(r.id) + '</td>' +
          '<td>' + esc(r.task_id) + '</td>' +
          '<td class="uuid">' + esc(r.uuid) + '</td>' +
          '<td>' + esc(r.code) + '</td>' +
          '<td>' + esc(fmtTime(r.uploaded_at)) + '</td>' +
          '<td><div class="actions">' +
          '<button class="btn sm ghost" data-act="view" data-id="' + esc(r.id) + '" data-task="' + esc(r.task_id) + '">查看</button>' +
          (r.file_path ? '<button class="btn sm" data-act="file" data-id="' + esc(r.id) + '">文件</button>' : '') +
          '</div></td>' +
          '</tr>'
        )).join('');
      }
    } catch (err) {
      body.innerHTML = '<tr><td colspan="6" class="empty">' + esc(err.message) + '</td></tr>';
    }
  }

  $('#resultsBody').addEventListener('click', function (e) {
    const btn = e.target.closest('button[data-act]');
    if (!btn) return;
    if (btn.dataset.act === 'view') openTaskDetail(btn.dataset.task).catch((err) => toast(err.message, 'err'));
    if (btn.dataset.act === 'file') downloadResult(btn.dataset.id);
  });

  async function downloadResult(id) {
    try {
      const res = await fetch(BASE + '/api/results/' + encodeURIComponent(id) + '/file?ver=1.0&type=result.file&ts=' +
        Math.floor(Date.now() / 1000), {
        headers: state.token ? { Authorization: 'Bearer ' + state.token } : {}
      });
      if (!res.ok) {
        let msg = '下载失败 HTTP ' + res.status;
        try { const b = await res.json(); msg = b.msg || msg; } catch (e) { /* ignore */ }
        throw new Error(msg);
      }
      const blob = await res.blob();
      const dispo = res.headers.get('Content-Disposition') || '';
      const match = /filename="?([^"]+)"?/.exec(dispo);
      const name = match ? match[1] : ('result-' + id + '.bin');
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = name;
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (err) {
      toast(err.message, 'err');
    }
  }

  // ------------------------------------------------------------------
  // 设置
  // ------------------------------------------------------------------
  async function loadServerInfo() {
    const list = $('#serverInfo');
    try {
      const h = await api('/api/system/health');
      const s = await api('/api/system/stats');
      list.innerHTML =
        '<li><span>服务状态</span><span>' + esc(h.status) + '</span></li>' +
        '<li><span>版本</span><span>' + esc(h.version) + '</span></li>' +
        '<li><span>PHP</span><span>' + esc(h.php) + '</span></li>' +
        '<li><span>数据库</span><span>' + (h.db ? '正常' : '异常') + '</span></li>' +
        '<li><span>节点总数</span><span>' + esc(s.nodes_total) + '</span></li>' +
        '<li><span>在线节点</span><span>' + esc(s.nodes_online) + '</span></li>' +
        '<li><span>服务器时间(UTC)</span><span>' + esc(s.server_time) + '</span></li>';
    } catch (err) {
      list.innerHTML = '<li><span>读取失败</span><span>' + esc(err.message) + '</span></li>';
    }
  }

  $('#pwdForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const msg = $('#pwdMsg');
    msg.style.color = '#f87171';
    const oldPwd = $('#pwdOld').value;
    const newPwd = $('#pwdNew').value;
    const newPwd2 = $('#pwdNew2').value;

    if (newPwd !== newPwd2) {
      msg.textContent = '两次输入的新密码不一致';
      return;
    }
    try {
      await api('/api/auth/password', 'PUT', { old_password: oldPwd, new_password: newPwd });
      msg.style.color = '#34d399';
      msg.textContent = '密码已修改，请重新登录';
      $('#pwdForm').reset();
      setTimeout(logoutLocal, 1200);
    } catch (err) {
      msg.textContent = err.message;
    }
  });

  // ------------------------------------------------------------------
  // 弹窗
  // ------------------------------------------------------------------
  let modalActions = [];

  function openModal(title, bodyHtml, actions) {
    $('#modalTitle').textContent = title;
    $('#modalBody').innerHTML = bodyHtml;
    const foot = $('#modalFoot');
    foot.innerHTML = '';
    modalActions = actions || [];
    if (!actions) {
      const btn = document.createElement('button');
      btn.className = 'btn ghost';
      btn.textContent = '关闭';
      btn.addEventListener('click', closeModal);
      foot.appendChild(btn);
    } else {
      actions.forEach((a) => {
        const btn = document.createElement('button');
        btn.className = 'btn ' + (a.cls || '');
        btn.textContent = a.text;
        btn.addEventListener('click', a.action);
        foot.appendChild(btn);
      });
    }
    $('#modalMask').classList.remove('hidden');
  }

  function closeModal() {
    $('#modalMask').classList.add('hidden');
    $('#modalBody').innerHTML = '';
  }

  $('#modalClose').addEventListener('click', closeModal);
  $('#modalMask').addEventListener('click', function (e) {
    if (e.target === $('#modalMask')) closeModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModal();
  });

  // ------------------------------------------------------------------
  // 刷新与启动
  // ------------------------------------------------------------------
  $('#refreshNodes').addEventListener('click', loadNodes);
  $('#refreshTasks').addEventListener('click', loadTasks);
  $('#refreshResults').addEventListener('click', loadResults);
  $('#nodeStatusFilter').addEventListener('change', loadNodes);
  $('#taskStatusFilter').addEventListener('change', loadTasks);
  $('#taskUuidFilter').addEventListener('keydown', (e) => { if (e.key === 'Enter') loadTasks(); });
  $('#resultUuidFilter').addEventListener('keydown', (e) => { if (e.key === 'Enter') loadResults(); });

  function startTimers() {
    if (state.timer) clearInterval(state.timer);
    state.timer = setInterval(() => {
      if (document.hidden) return;
      if (!$('#modalMask').classList.contains('hidden')) return;
      loadStats();
      if (state.tab === 'nodes') loadNodes();
      if (state.tab === 'tasks') loadTasks();
      if (state.tab === 'results') loadResults();
    }, 6000);
  }

  (async function boot() {
    if (!state.token) {
      showLogin();
      return;
    }
    try {
      const me = await api('/api/auth/me');
      state.user = me.username;
      localStorage.setItem('rb_user', me.username);
      showApp();
    } catch (e) {
      showLogin();
    }
  })();
})();
