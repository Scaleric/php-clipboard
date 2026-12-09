/* 查看页逻辑：剩余有效期倒计时 + 本页链接二维码 + 复制内容 */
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

  var qrBox = document.getElementById('viewQrBox');
  if (qrBox && window.__VIEW_URL__) {
    if (typeof QRCode === 'undefined') {
      qrBox.textContent = window.__VIEW_URL__;
    } else {
      new QRCode(qrBox, {
        text: window.__VIEW_URL__,
        width: 200,
        height: 200,
        colorDark: '#0f172a',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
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
