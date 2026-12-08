/* 富文本编辑器：基于 contenteditable + execCommand，零外部依赖 */
(function () {
  'use strict';

  var editor  = document.getElementById('editor');
  var toolbar = document.getElementById('toolbar');
  var counter = document.getElementById('charCount');
  if (!editor || !toolbar) return;

  // 颜色用 CSS span 输出，而非已废弃的 <font>
  try { document.execCommand('styleWithCSS', false, true); } catch (e) {}

  var savedRange = null;

  function saveSelection() {
    var sel = window.getSelection();
    if (sel && sel.rangeCount) {
      var range = sel.getRangeAt(0);
      if (editor.contains(range.commonAncestorContainer)) {
        savedRange = range.cloneRange();
      }
    }
  }

  function restoreSelection() {
    if (!savedRange) return;
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }

  function plainText() {
    return (editor.innerText || '').replace(/\u00a0/g, ' ').replace(/\n$/, '');
  }

  function normalizeEmpty() {
    if (/^(<br\s*\/?>|<div><br\s*\/?><\/div>|<p><br\s*\/?><\/p>)+$/i.test(editor.innerHTML)) {
      editor.innerHTML = '';
    }
  }

  function updateCount() {
    if (counter) counter.textContent = String(plainText().length);
  }

  function updateToolbarState() {
    toolbar.querySelectorAll('[data-cmd]').forEach(function (btn) {
      var cmd = btn.dataset.cmd;
      if (!cmd || btn.tagName === 'LABEL') return;
      var on = false;
      try { on = document.queryCommandState(cmd); } catch (e) {}
      btn.classList.toggle('is-active', !!on);
    });
  }

  function normalizeUrl(raw) {
    var url = (raw || '').trim();
    if (!url) return '';
    if (/^(https?:|mailto:|tel:|\/)/i.test(url)) return url;
    return 'https://' + url;
  }

  toolbar.addEventListener('mousedown', function (e) {
    var t = e.target;
    if (!t.closest('.tb')) return;
    // 颜色选择器需要保留原生行为（打开取色面板），仅记录选区
    if (t.closest('label.tb-color')) { saveSelection(); return; }
    // 其余按钮：阻止默认，避免编辑器失焦丢失选区
    e.preventDefault();
  });

  toolbar.addEventListener('click', function (e) {
    var btn = e.target.closest('.tb');
    if (!btn || btn.tagName === 'LABEL') return;

    var cmd   = btn.dataset.cmd;
    var block = btn.dataset.block;

    editor.focus();

    if (block) {
      document.execCommand('formatBlock', false, block === 'p' ? 'p' : block);
    } else if (cmd === 'quote') {
      document.execCommand('formatBlock', false, 'blockquote');
    } else if (cmd === 'link') {
      saveSelection();
      var url = normalizeUrl(window.prompt('请输入链接地址：', 'https://'));
      if (url) {
        editor.focus();
        restoreSelection();
        document.execCommand('createLink', false, url);
      }
    } else if (cmd) {
      document.execCommand(cmd, false, null);
    }

    updateCount();
    updateToolbarState();
  });

  var colorText = document.getElementById('colorText');
  if (colorText) {
    colorText.addEventListener('change', function () {
      editor.focus();
      restoreSelection();
      document.execCommand('foreColor', false, this.value);
      updateToolbarState();
    });
  }

  var colorBg = document.getElementById('colorBg');
  if (colorBg) {
    colorBg.addEventListener('change', function () {
      editor.focus();
      restoreSelection();
      try {
        document.execCommand('hiliteColor', false, this.value);
      } catch (e) {
        document.execCommand('backColor', false, this.value);
      }
      updateToolbarState();
    });
  }

  var clearBtn = document.getElementById('clearBtn');
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      if (!plainText().trim() || window.confirm('确定要清空当前内容吗？')) {
        editor.innerHTML = '';
        updateCount();
        editor.focus();
      }
    });
  }

  editor.addEventListener('input', function () {
    normalizeEmpty();
    updateCount();
  });
  editor.addEventListener('blur', saveSelection);
  editor.addEventListener('keyup', updateToolbarState);
  editor.addEventListener('mouseup', function () {
    saveSelection();
    updateToolbarState();
  });
  editor.addEventListener('focus', updateToolbarState);

  // 粘贴时过滤掉图片等不安全节点，仅保留可安全渲染的 HTML
  editor.addEventListener('paste', function (e) {
    var html = e.clipboardData ? e.clipboardData.getData('text/html') : '';
    if (!html) return;
    e.preventDefault();
    var tmp = document.createElement('div');
    tmp.innerHTML = html;
    tmp.querySelectorAll('script,style,iframe,img,object,embed,link,meta,input,button,form').forEach(function (n) {
      n.parentNode.removeChild(n);
    });
    document.execCommand('insertHTML', false, tmp.innerHTML);
    updateCount();
  });

  // 暴露给发布脚本
  window.ClipboardEditor = {
    getHTML: function () { return editor.innerHTML; },
    getText: plainText,
    update: updateCount,
    updateToolbarState: updateToolbarState
  };

  updateCount();
})();
