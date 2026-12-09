/* 发布页逻辑：默认把内容和密钥发给服务器加密存储；勾选端到端加密时浏览器加密、只提交密文，密钥拼在链接 # 后 */
(function () {
  'use strict';

  var publishBtn      = document.getElementById('publishBtn');
  var e2eToggle       = document.getElementById('e2eToggle');
  var resultCard      = document.getElementById('resultCard');
  var resultTip       = document.getElementById('resultTip');
  var resultUrl       = document.getElementById('resultUrl');
  var qrBox           = document.getElementById('qrBox');
  var countdownEl     = document.getElementById('countdown');
  var expireAtEl      = document.getElementById('expireAt');
  var copyBtn         = document.getElementById('copyBtn');
  var openBtn         = document.getElementById('openBtn');
  var downloadBtn     = document.getElementById('downloadQrBtn');
  var newOneBtn       = document.getElementById('newOneBtn');
  var resultViews     = document.getElementById('resultViews');
  var resultVisitors  = document.getElementById('resultVisitors');
  var refreshStatsBtn = document.getElementById('refreshStatsBtn');

  var historyCard     = document.getElementById('historyCard');
  var historyList     = document.getElementById('historyList');
  var clearHistoryBtn = document.getElementById('clearHistoryBtn');

  var RECENT_KEY = 'cb_recent';
  var RECENT_MAX = 20;

  var timer  = null;
  var lastId = '';

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  function formatDuration(sec) {
    if (sec < 0) sec = 0;
    return pad(Math.floor(sec / 3600)) + ':' + pad(Math.floor(sec % 3600 / 60)) + ':' + pad(sec % 60);
  }

  function formatDateTime(ts) {
    var d = new Date(ts * 1000);
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
         + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
  }

  function toast(msg) {
    var el = document.getElementById('__toast__');
    if (!el) {
      el = document.createElement('div');
      el.id = '__toast__';
      el.className = 'toast';
      document.body.appendChild(el);
    }
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(el.__t);
    el.__t = setTimeout(function () { el.classList.remove('show'); }, 2000);
  }

  function copyText(text, okMsg) {
    if (!text) return;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () {
        toast(okMsg || '已复制到剪贴板');
      }).catch(function () {
        fallbackCopy(text, okMsg);
      });
    } else {
      fallbackCopy(text, okMsg);
    }
  }

  function fallbackCopy(text, okMsg) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      toast(okMsg || '已复制到剪贴板');
    } catch (e) {
      toast('复制失败，请手动选择复制');
    }
    document.body.removeChild(ta);
  }

  function startCountdown(expiresAt, serverTime) {
    if (timer) clearInterval(timer);
    var offset = serverTime - Math.floor(Date.now() / 1000);

    function tick() {
      var now  = Math.floor(Date.now() / 1000) + offset;
      var left = expiresAt - now;
      countdownEl.textContent = formatDuration(left);
      if (left <= 0) {
        clearInterval(timer);
        toast('该链接已过期，内容已被删除');
      }
    }
    tick();
    timer = setInterval(tick, 1000);
  }

  function renderQr(url) {
    qrBox.innerHTML = '';
    if (typeof QRCode === 'undefined') {
      qrBox.textContent = url;
      return;
    }
    new QRCode(qrBox, {
      text: url,
      width: 200,
      height: 200,
      colorDark: '#0f172a',
      colorLight: '#ffffff',
      correctLevel: QRCode.CorrectLevel.M
    });
  }

  /* ---------------- 访问统计 ---------------- */

  function fetchStats(id) {
    return fetch('api.php?action=stats&id=' + encodeURIComponent(id), {
      headers: { 'Accept': 'application/json' }
    }).then(function (r) {
      return r.json().catch(function () { return null; });
    });
  }

  /* 批量查询统计：一次 POST 带上全部 id，减少请求次数 */
  function fetchStatsBatch(ids) {
    return fetch('api.php?action=stats', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'Accept': 'application/json'
      },
      body: 'ids=' + encodeURIComponent(ids.join(','))
    }).then(function (r) {
      return r.json().catch(function () { return null; });
    });
  }

  /* 统计只在点击「刷新统计」时手动拉取，不自动轮询，减轻服务器压力 */
  function applyStatsToResult(id) {
    if (!id) return;
    fetchStats(id).then(function (res) {
      if (!res || !res.ok) return;
      if (resultViews) resultViews.textContent = String(res.views);
      if (resultVisitors) resultVisitors.textContent = String(res.visitors);
    }).catch(function () {});
  }

  /* -------- 本机发布记录（仅存 localStorage，便于离开页面后回看统计） -------- */

  function loadRecent() {
    try {
      var raw = localStorage.getItem(RECENT_KEY);
      var arr = raw ? JSON.parse(raw) : [];
      return Array.isArray(arr) ? arr : [];
    } catch (e) {
      return [];
    }
  }

  function saveRecent(list) {
    try {
      localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
    } catch (e) {}
  }

  function addRecent(item) {
    var list = loadRecent().filter(function (x) { return x && x.id !== item.id; });
    list.unshift(item);
    saveRecent(list);
  }

  function removeRecent(id) {
    var list = loadRecent().filter(function (x) { return x && x.id !== id; });
    saveRecent(list);
  }

  function renderHistory() {
    if (!historyCard || !historyList) return;

    var list = loadRecent();
    if (!list.length) {
      historyCard.hidden = true;
      historyList.innerHTML = '';
      return;
    }

    historyCard.hidden = false;
    historyList.innerHTML = '';

    list.forEach(function (item) {
      var url = item.url || ('view.php?id=' + item.id);

      var li = document.createElement('li');
      li.className = 'history-item';
      li.dataset.id  = item.id;
      li.dataset.url = url;

      var main = document.createElement('div');
      main.className = 'history-main';

      var title = document.createElement('div');
      title.className = 'history-url';
      title.textContent = url;
      main.appendChild(title);

      if (item.created_at) {
        var meta = document.createElement('div');
        meta.className = 'history-meta';
        meta.textContent = '发布于 ' + formatDateTime(item.created_at);
        main.appendChild(meta);
      }

      var stat = document.createElement('div');
      stat.className = 'history-stat';
      stat.innerHTML = '访问 <b data-role="views">–</b> 次'
                     + ' · 独立访客 <b data-role="visitors">–</b> 位';
      main.appendChild(stat);

      li.appendChild(main);

      var acts = document.createElement('div');
      acts.className = 'history-actions';

      var copyB = document.createElement('button');
      copyB.type = 'button';
      copyB.className = 'btn btn-ghost btn-small';
      copyB.dataset.act = 'copy';
      copyB.textContent = '复制';
      acts.appendChild(copyB);

      var openA = document.createElement('a');
      openA.className = 'btn btn-ghost btn-small';
      openA.href = url;
      openA.target = '_blank';
      openA.rel = 'noopener';
      openA.textContent = '打开';
      acts.appendChild(openA);

      var delB = document.createElement('button');
      delB.type = 'button';
      delB.className = 'btn btn-ghost btn-small';
      delB.dataset.act = 'remove';
      delB.textContent = '移除';
      acts.appendChild(delB);

      li.appendChild(acts);
      historyList.appendChild(li);
    });

    // 全部历史链接的统计一次批量拉取（只发一个请求）
    fetchStatsBatch(list.map(function (item) { return item.id; }))
      .then(function (res) {
        if (!res || !res.ok || !res.stats) return;
        list.forEach(function (item) {
          var li = historyList.querySelector('[data-id="' + item.id + '"]');
          if (!li) return;
          var one = res.stats[item.id];
          if (one && one.ok) {
            var vEl = li.querySelector('[data-role="views"]');
            var uEl = li.querySelector('[data-role="visitors"]');
            if (vEl) vEl.textContent = String(one.views);
            if (uEl) uEl.textContent = String(one.visitors);
          } else {
            var sm = li.querySelector('.history-stat');
            if (sm) sm.innerHTML = '<span class="history-expire">链接已失效</span>';
          }
        });
      })
      .catch(function () {});
  }

  /* ---------------- 发布 ---------------- */

  function publish() {
    var editor = window.ClipboardEditor;
    var html = editor ? editor.getHTML().trim() : '';
    var text = editor ? editor.getText().trim() : '';

    if (!text) {
      toast('请先输入要分享的内容');
      return;
    }

    var e2e = !!(e2eToggle && e2eToggle.checked);

    if (!window.ClipboardCrypto) {
      toast('加密模块加载失败，请刷新页面后重试');
      return;
    }
    // 端到端加密依赖 Web Crypto，仅在 HTTPS（或 localhost）等安全上下文可用
    if (e2e && !window.ClipboardCrypto.isSupported()) {
      toast('当前浏览器不支持端到端加密，请取消勾选后发布，或通过 HTTPS 访问本站');
      return;
    }
    if (new TextEncoder().encode(html).length > 512 * 1024) {
      toast('内容过大，请控制在 512KB 以内');
      return;
    }

    publishBtn.disabled = true;
    publishBtn.textContent = '加密发布中…';

    var request;
    if (e2e) {
      // 端到端：先在浏览器里净化并加密，只把密文发给服务器，密钥不离开本机
      var clean = window.ClipboardCrypto.sanitizeHtml(html);
      if (!clean) {
        publishBtn.disabled = false;
        publishBtn.textContent = '发布并生成链接';
        toast('请先输入要分享的内容');
        return;
      }
      request = window.ClipboardCrypto.encryptHtml(clean).then(function (encrypted) {
        return {
          body: 'action=publish&e2e=1&content=' + encodeURIComponent(JSON.stringify(encrypted.payload)),
          key: encrypted.key
        };
      });
    } else {
      // 默认：把内容和浏览器生成的密钥发给服务器，由服务器加密存储、查看时服务端解密
      request = Promise.resolve({
        body: 'action=publish&e2e=0'
          + '&content=' + encodeURIComponent(html)
          + '&key=' + encodeURIComponent(window.ClipboardCrypto.generateKeyString()),
        key: null
      });
    }

    request
      .then(function (req) {
        return fetch('api.php?action=publish', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: req.body
        })
          .then(function (r) { return r.json(); })
          .then(function (res) { return { res: res, key: req.key }; });
      })
      .then(function (result) {
        var res = result.res;
        if (!res || !res.ok) throw new Error((res && res.error) || '发布失败，请稍后重试');

        // 端到端模式完整链接 = 服务器链接 + # + 密钥（# 后内容不会发送到服务器）；默认模式链接不带密钥
        var fullUrl = result.key ? res.url + '#' + result.key : res.url;
        if (resultTip) {
          resultTip.innerHTML = result.key
            ? '在手机上用相机 / 微信扫描下方二维码，或在浏览器打开链接即可查看内容。链接 <b>#</b> 后面是解密密钥，分享时请发送完整链接，不要删掉它。'
            : '在手机上用相机 / 微信扫描下方二维码，或在浏览器打开链接即可查看内容。';
        }

        lastId = res.id;
        resultUrl.value = fullUrl;
        openBtn.href = fullUrl;
        resultCard.hidden = false;
        expireAtEl.textContent = formatDateTime(res.expires_at);

        if (resultViews) resultViews.textContent = '0';
        if (resultVisitors) resultVisitors.textContent = '0';

        renderQr(fullUrl);
        startCountdown(res.expires_at, res.server_time || Math.floor(Date.now() / 1000));

        addRecent({
          id: res.id,
          url: fullUrl,
          created_at: res.server_time || Math.floor(Date.now() / 1000),
          expires_at: res.expires_at
        });
        renderHistory();

        resultCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        toast('发布成功，已生成加密分享链接');
      })
      .catch(function (err) {
        toast(err.message || '发布失败');
      })
      .finally(function () {
        publishBtn.disabled = false;
        publishBtn.textContent = '发布并生成链接';
      });
  }

  if (publishBtn) publishBtn.addEventListener('click', publish);

  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      if (resultUrl.value) copyText(resultUrl.value, '链接已复制');
    });
  }

  if (refreshStatsBtn) {
    refreshStatsBtn.addEventListener('click', function () {
      if (!lastId) { toast('请先发布一条内容'); return; }
      applyStatsToResult(lastId);
      toast('已刷新访问统计');
    });
  }

  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
      e.preventDefault();
      publish();
    }
  });

  if (downloadBtn) {
    downloadBtn.addEventListener('click', function () {
      var canvas = qrBox.querySelector('canvas');
      var img    = qrBox.querySelector('img');
      var data   = canvas ? canvas.toDataURL('image/png') : (img ? img.src : '');
      if (!data) { toast('二维码尚未生成'); return; }
      var a = document.createElement('a');
      a.href = data;
      a.download = 'clipboard-' + (lastId || 'qr') + '.png';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
    });
  }

  if (newOneBtn) {
    newOneBtn.addEventListener('click', function () {
      if (window.ClipboardEditor) {
        document.getElementById('editor').innerHTML = '';
        window.ClipboardEditor.update();
      }
      resultCard.hidden = true;
      if (timer) clearInterval(timer);
      qrBox.innerHTML = '';
      document.getElementById('editor').scrollIntoView({ behavior: 'smooth', block: 'center' });
      document.getElementById('editor').focus();
    });
  }

  // 历史记录操作（事件委托）
  if (historyList) {
    historyList.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-act]');
      if (!btn) return;
      var li = e.target.closest('.history-item');
      if (!li) return;

      var act = btn.dataset.act;
      if (act === 'copy') {
        copyText(li.dataset.url, '链接已复制');
      } else if (act === 'remove') {
        removeRecent(li.dataset.id);
        renderHistory();
        toast('已从本机记录中移除');
      }
    });
  }

  if (clearHistoryBtn) {
    clearHistoryBtn.addEventListener('click', function () {
      if (window.confirm('确定清除本机保存的发布记录吗？（不会删除服务器上的内容）')) {
        saveRecent([]);
        renderHistory();
      }
    });
  }

  // 初始化：渲染历史记录
  renderHistory();
})();
