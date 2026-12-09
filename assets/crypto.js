/* 端到端加密模块：浏览器本地生成密钥并加密内容，服务器只保存密文。
 *
 * 原理：
 * 1. 发布时用 crypto.getRandomValues 随机生成 10 位密钥字符串（大小写字母+数字）；
 * 2. 用 SHA-256 对该字符串做摘要，得到 32 字节，作为 AES-256-GCM 的真实密钥；
 * 3. 内容在浏览器内加密后才发送到服务器，密钥本身从不发送；
 * 4. 密钥放在分享链接的 #（Fragment）之后，浏览器请求服务器时不会带上 # 后的内容；
 * 5. 查看页拿到密文后，用链接 # 后的密钥在本地解密并渲染。
 */
(function (global) {
  'use strict';

  var KEY_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
  var KEY_LENGTH = 10;
  var KEY_PATTERN = /^[A-Za-z0-9]{10}$/;

  function isSupported() {
    return !!(global.isSecureContext !== false
      && global.crypto
      && global.crypto.subtle
      && global.crypto.getRandomValues
      && global.TextEncoder
      && global.TextDecoder);
  }

  /* 随机生成 10 位密钥字符串（拒绝采样，避免取模偏差） */
  function generateKeyString() {
    var out = '';
    var buf = new Uint8Array(KEY_LENGTH * 2);
    while (out.length < KEY_LENGTH) {
      global.crypto.getRandomValues(buf);
      for (var i = 0; i < buf.length && out.length < KEY_LENGTH; i++) {
        // 248 = 62 * 4，丢弃 >= 248 的字节，保证每个字符等概率
        if (buf[i] < 248) out += KEY_CHARS.charAt(buf[i] % KEY_CHARS.length);
      }
    }
    return out;
  }

  /* SHA-256(密钥字符串) -> AES-256-GCM 密钥 */
  function deriveKey(keyString) {
    var encoded = new global.TextEncoder().encode(keyString);
    return global.crypto.subtle.digest('SHA-256', encoded).then(function (hash) {
      return global.crypto.subtle.importKey(
        'raw', hash, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']
      );
    });
  }

  function bytesToBase64(bytes) {
    var binary = '';
    var chunk = 0x8000;
    for (var i = 0; i < bytes.length; i += chunk) {
      binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
    }
    return global.btoa(binary);
  }

  function base64ToBytes(base64) {
    var binary = global.atob(base64);
    var bytes = new Uint8Array(binary.length);
    for (var i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
    return bytes;
  }

  /**
   * 加密一段 HTML。
   * 返回 { key: 10 位密钥字符串, payload: 可发送到服务器的密文信封 }
   */
  function encryptHtml(html) {
    var keyString = generateKeyString();
    var iv = global.crypto.getRandomValues(new Uint8Array(12));
    return deriveKey(keyString).then(function (key) {
      return global.crypto.subtle.encrypt(
        { name: 'AES-GCM', iv: iv },
        key,
        new global.TextEncoder().encode(html)
      );
    }).then(function (cipherBuffer) {
      return {
        key: keyString,
        payload: {
          v: 1,
          alg: 'A256GCM',
          iv: bytesToBase64(iv),
          data: bytesToBase64(new Uint8Array(cipherBuffer))
        }
      };
    });
  }

  /* 用链接 # 后的密钥字符串解密密文信封，返回原始 HTML；密钥错误时抛错 */
  function decryptPayload(payload, keyString) {
    if (!payload || payload.v !== 1 || payload.alg !== 'A256GCM'
        || typeof payload.iv !== 'string' || typeof payload.data !== 'string') {
      return Promise.reject(new Error('密文格式不正确'));
    }
    var iv;
    var data;
    try {
      iv = base64ToBytes(payload.iv);
      data = base64ToBytes(payload.data);
    } catch (e) {
      return Promise.reject(new Error('密文格式不正确'));
    }
    return deriveKey(keyString).then(function (key) {
      return global.crypto.subtle.decrypt({ name: 'AES-GCM', iv: iv }, key, data);
    }).then(function (plainBuffer) {
      return new global.TextDecoder().decode(plainBuffer);
    });
  }

  /* ---------------- 客户端富文本净化（与 lib/sanitize.php 同一白名单） ----------------
   * 内容加密后服务器无法再做净化，因此发布前和解密渲染前都在浏览器里净化一遍，
   * 防止发布者构造恶意 HTML 攻击打开链接的人（XSS）。
   */

  var ALLOWED = {
    p: ['style'], br: [], div: ['style'], span: ['style'],
    b: [], strong: [], i: [], em: [], u: [], s: [], strike: [], del: [], ins: [],
    mark: ['style'], sub: [], sup: [],
    h1: ['style'], h2: ['style'], h3: ['style'], h4: ['style'], h5: ['style'], h6: ['style'],
    ul: ['style'], ol: ['style'], li: ['style'], blockquote: ['style'],
    pre: [], code: [], hr: [],
    a: ['href', 'title', 'target', 'rel'], font: ['color'],
    table: [], thead: [], tbody: [], tr: [], td: [], th: []
  };

  // 整体丢弃（含内容）的标签
  var DROP = {
    script: 1, style: 1, iframe: 1, object: 1, embed: 1, template: 1,
    noscript: 1, svg: 1, math: 1, form: 1, input: 1, button: 1,
    textarea: 1, select: 1, link: 1, meta: 1, title: 1, base: 1,
    frame: 1, frameset: 1, applet: 1, audio: 1, video: 1, source: 1, track: 1
  };

  function safeHref(url) {
    var u = String(url || '').trim();
    if (!u) return null;
    var probe = u.replace(/[\x00-\x20\x7f]+/g, '').toLowerCase();
    if (/^(https?|mailto|tel):/.test(probe)) return u;
    if (u.charAt(0) === '/' && probe.substr(0, 2) !== '//') return u;
    return null;
  }

  function sanitizeStyle(style) {
    var allowedProps = [
      'color', 'background-color', 'text-align', 'font-weight',
      'font-style', 'font-size', 'text-decoration', 'text-decoration-line',
      'line-height', 'letter-spacing'
    ];
    var out = [];
    String(style || '').split(';').forEach(function (piece) {
      var idx = piece.indexOf(':');
      if (idx < 0) return;
      var prop = piece.slice(0, idx).trim().toLowerCase();
      var value = piece.slice(idx + 1).trim();
      if (allowedProps.indexOf(prop) < 0) return;
      if (/expression|javascript|vbscript|url\s*\(|@import|behavior|\\/i.test(value)) return;
      if (!/^[#a-z0-9\s,.()%'"-]+$/i.test(value)) return;
      out.push(prop + ': ' + value);
    });
    return out.join('; ');
  }

  function sanitizeColor(value) {
    var v = String(value || '').trim();
    if (/^#[0-9a-fA-F]{3,8}$/.test(v)) return v;
    if (/^rgba?\(\s*[0-9,\s.%]+\)$/i.test(v)) return v;
    if (/^[a-zA-Z]{3,20}$/.test(v)) return v;
    return null;
  }

  function cleanAttributes(el, allowedAttrs) {
    var attrs = Array.prototype.slice.call(el.attributes || []);
    attrs.forEach(function (attr) {
      var name = attr.name.toLowerCase();
      if (allowedAttrs.indexOf(name) < 0) {
        el.removeAttribute(attr.name);
        return;
      }
      if (name === 'href') {
        var safe = safeHref(attr.value);
        if (safe === null) {
          el.removeAttribute(attr.name);
        } else {
          el.setAttribute('href', safe);
          el.setAttribute('target', '_blank');
          el.setAttribute('rel', 'noopener noreferrer nofollow');
        }
      } else if (name === 'target') {
        el.setAttribute('target', '_blank');
      } else if (name === 'rel') {
        el.setAttribute('rel', 'noopener noreferrer nofollow');
      } else if (name === 'style') {
        var clean = sanitizeStyle(attr.value);
        if (clean === '') el.removeAttribute(attr.name);
        else el.setAttribute('style', clean);
      } else if (name === 'color') {
        var color = sanitizeColor(attr.value);
        if (color === null) el.removeAttribute(attr.name);
        else el.setAttribute('color', color);
      }
    });
  }

  function cleanChildren(parent) {
    var child = parent.firstChild;
    while (child) {
      var next = child.nextSibling;
      if (child.nodeType === 8) { // 注释
        parent.removeChild(child);
      } else if (child.nodeType === 1) { // 元素
        var tag = child.tagName.toLowerCase();
        if (DROP[tag]) {
          parent.removeChild(child);
        } else if (!Object.prototype.hasOwnProperty.call(ALLOWED, tag)) {
          cleanChildren(child);
          while (child.firstChild) parent.insertBefore(child.firstChild, child);
          parent.removeChild(child);
        } else {
          cleanAttributes(child, ALLOWED[tag]);
          cleanChildren(child);
        }
      }
      child = next;
    }
  }

  /**
   * 净化 HTML 并返回一个 DocumentFragment（可直接 append 到页面，避免二次解析）。
   * 浏览器环境专用（依赖 DOMParser）。
   */
  function sanitizeToFragment(html) {
    var doc = new global.DOMParser().parseFromString(String(html || ''), 'text/html');
    cleanChildren(doc.body);
    var fragment = global.document.createDocumentFragment();
    Array.prototype.slice.call(doc.body.childNodes).forEach(function (node) {
      fragment.appendChild(global.document.importNode(node, true));
    });
    return fragment;
  }

  /* 净化后返回 HTML 字符串（发布前加密用） */
  function sanitizeHtml(html) {
    var doc = new global.DOMParser().parseFromString(String(html || ''), 'text/html');
    cleanChildren(doc.body);
    return doc.body.innerHTML.trim();
  }

  global.ClipboardCrypto = {
    KEY_PATTERN: KEY_PATTERN,
    isSupported: isSupported,
    generateKeyString: generateKeyString,
    encryptHtml: encryptHtml,
    decryptPayload: decryptPayload,
    sanitizeHtml: sanitizeHtml,
    sanitizeToFragment: sanitizeToFragment
  };
})(typeof window !== 'undefined' ? window : globalThis);
