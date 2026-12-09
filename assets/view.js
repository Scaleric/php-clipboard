/* 查看页逻辑：剩余有效期倒计时 + 用链接 # 后密钥本地解密 + 本页链接二维码 + 复制内容 */
(function () {
  'use strict';

  var countdownEl = document.getElementById('countdown');
  var expiresAt   = window.__EXPIRE_AT__;
  var serverNow   = window.__SERVER_NOW__ || Math.floor(Date.now() / 1000);

  function pad(n) { return (n < 10 ? '0' : '') + n; }

  function formatDuration(sec) {
    if (sec < 0) sec = 0;
    return pad(Math.floor(sec / 3600)) + ':' + pad(Math.floor(sec % 3600 / 60)) + ':' + pad(sec % 60);
  }

  if (countdownEl && typeof expiresAt === 'number') {
    var offset = serverNow - Math.floor(Date.now() / 1000);
    var tick = function () {
      var now  = Math.floor(Date.now() / 1000) + offset;
      var left = expiresAt - now;
      countdownEl.textContent = formatDuration(left);
      if (left <= 0) {
        clearInterval(timer);
        var pill = document.getElementById('expirePill');
        if (pill) pill.innerHTML = '已过期';
      }
    };
    var timer = setInterval(tick, 1000);
    tick();
  }

  /* 解密密钥在链接 # 之后：浏览器请求服务器时不会带上 # 后内容，密钥只在本机使用 */
  var keyString = window.location.hash ? window.location.hash.slice(1) : '';
  var fullUrl = window.__VIEW_URL__
    ? window.__VIEW_URL__ + (keyString ? '#' + keyString : '')
    : window.location.href;

  var linkText = document.getElementById('viewLinkText');
  if (linkText) linkText.textContent = fullUrl;

  var qrBox = document.getElementById('viewQrBox');
  if (qrBox && fullUrl) {
    if (typeof QRCode === 'undefined') {
      qrBox.textContent = fullUrl;
    } else {
      new QRCode(qrBox, {
        text: fullUrl,
        width: 200,
        height: 200,
        colorDark: '#0f172a',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
      });
    }
  }

  /* 加密内容：用 # 后密钥在浏览器本地解密，净化后再渲染 */
  var clipContent = document.getElementById('clipContent');
  if (clipContent && window.__ENCRYPTED__) {
    var showError = function (msg) {
      clipContent.innerHTML = '';
      var p = document.createElement('p');
      p.className = 'clip-error';
      p.textContent = msg;
      clipContent.appendChild(p);
    };

    if (!window.ClipboardCrypto || !window.ClipboardCrypto.isSupported()) {
      showError('当前浏览器环境不支持解密（需要通过 HTTPS 访问本站），无法查看加密内容。');
    } else if (!window.ClipboardCrypto.KEY_PATTERN.test(keyString)) {
      showError('此链接缺少解密密钥（# 后面的部分），无法查看内容。请使用发布者分享的完整链接，不要删掉 # 及其后面的密钥。');
    } else {
      window.ClipboardCrypto.decryptPayload(window.__ENCRYPTED__, keyString)
        .then(function (html) {
          clipContent.innerHTML = '';
          clipContent.appendChild(window.ClipboardCrypto.sanitizeToFragment(html));
        })
        .catch(function () {
          showError('解密失败：密钥不正确或内容已损坏，无法查看。请确认使用的是发布者分享的完整链接。');
        });
    }
  }

  var copyBtn = document.getElementById('copyTextBtn');
  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      var target = document.getElementById('clipContent');
      var text   = target ? (target.innerText || '').trim() : '';
      if (!text) return;

      var done = function () {
        copyBtn.textContent = '已复制 ✓';
        setTimeout(function () { copyBtn.textContent = '复制内容'; }, 1500);
      };

      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done).catch(function () { legacyCopy(text, done); });
      } else {
        legacyCopy(text, done);
      }
    });
  }

  function legacyCopy(text, done) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); done(); } catch (e) {}
    document.body.removeChild(ta);
  }
})();
