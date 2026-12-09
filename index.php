<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/storage.php';

$storage = new ClipboardStorage();
$active  = $storage->count_active();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= APP_NAME ?> · 在线剪贴板</title>
<meta name="description" content="在线富文本剪贴板：内容在浏览器端端到端加密后分享，生成链接与二维码，24 小时后自动销毁。">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>

<header class="site-header">
    <div class="wrap header-inner">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="5" y="3" width="14" height="18" rx="2"></rect>
                    <path d="M9 3h6v3H9z"></path>
                    <path d="M9 11h6M9 15h4"></path>
                </svg>
            </span>
            <span class="brand-text"><?= APP_NAME ?></span>
        </a>
        <p class="slogan"><?= APP_SLOGAN ?></p>
    </div>
</header>

<main class="wrap">

    <section class="card editor-card">
        <div class="card-head">
            <h2 class="card-title">编辑内容</h2>
        </div>

        <div class="toolbar" id="toolbar" role="toolbar" aria-label="富文本工具栏">
            <button type="button" class="tb" data-cmd="undo" title="撤销">↶</button>
            <button type="button" class="tb" data-cmd="redo" title="重做">↷</button>
            <span class="tb-sep"></span>

            <button type="button" class="tb" data-cmd="bold" title="加粗"><b>B</b></button>
            <button type="button" class="tb" data-cmd="italic" title="斜体"><i>I</i></button>
            <button type="button" class="tb" data-cmd="underline" title="下划线"><u>U</u></button>
            <button type="button" class="tb" data-cmd="strikeThrough" title="删除线"><s>S</s></button>
            <span class="tb-sep"></span>

            <button type="button" class="tb" data-block="p" title="正文">正文</button>
            <button type="button" class="tb" data-block="h1" title="大标题">H1</button>
            <button type="button" class="tb" data-block="h2" title="中标题">H2</button>
            <button type="button" class="tb" data-block="h3" title="小标题">H3</button>
            <span class="tb-sep"></span>

            <button type="button" class="tb" data-cmd="insertUnorderedList" title="无序列表">• 列表</button>
            <button type="button" class="tb" data-cmd="insertOrderedList" title="有序列表">1. 列表</button>
            <button type="button" class="tb" data-cmd="quote" title="引用">❝ 引用</button>
            <span class="tb-sep"></span>

            <button type="button" class="tb" data-cmd="link" title="插入链接">🔗 链接</button>
            <label class="tb tb-color" title="文字颜色">
                字色
                <input type="color" id="colorText" value="#1f2937">
            </label>
            <label class="tb tb-color" title="背景高亮">
                <input type="color" id="colorBg" value="#ffec99">
                高亮
            </label>
            <span class="tb-sep"></span>

            <button type="button" class="tb" data-cmd="removeFormat" title="清除格式">清除格式</button>
        </div>

        <div class="editor" id="editor" contenteditable="true" spellcheck="true"
             data-placeholder="在这里输入或粘贴要分享的内容…&#10;支持加粗、颜色、标题、列表、链接等富文本格式。"></div>

        <div class="editor-foot">
            <span class="counter"><b id="charCount">0</b> 字符</span>
            <span class="hint">🔒 内容将在浏览器端加密后发布 · 链接有效期 <b><?= (int)EXPIRE_HOURS ?></b> 小时，到期自动删除</span>
        </div>

        <div class="actions">
            <button type="button" class="btn btn-primary" id="publishBtn">发布并生成链接</button>
            <button type="button" class="btn btn-ghost" id="clearBtn">清空</button>
        </div>
    </section>

    <section class="card result-card" id="resultCard" hidden>
        <div class="card-head">
            <h2 class="card-title">已生成分享链接</h2>
            <span class="pill pill-danger">剩余 <b id="countdown">--:--:--</b></span>
        </div>

        <p class="result-tip">在手机上用相机 / 微信扫描下方二维码，或在浏览器打开链接即可查看内容。链接 <b>#</b> 后面是解密密钥，分享时请发送完整链接，不要删掉它。</p>

        <div class="link-row">
            <input type="text" id="resultUrl" readonly>
            <button type="button" class="btn btn-small" id="copyBtn">复制</button>
            <a class="btn btn-small btn-ghost" id="openBtn" href="#" target="_blank" rel="noopener">打开</a>
        </div>

        <div class="stat-row" id="resultStats">
            <div class="stat-cell">
                <span class="stat-num" id="resultViews">0</span>
                <span class="stat-label">总访问次数</span>
            </div>
            <div class="stat-cell">
                <span class="stat-num" id="resultVisitors">0</span>
                <span class="stat-label">独立访客</span>
            </div>
            <button type="button" class="btn btn-ghost btn-small stat-refresh" id="refreshStatsBtn">刷新统计</button>
        </div>

        <div class="qr-block">
            <div class="qr-box" id="qrBox"></div>
            <div class="qr-side">
                <p class="qr-expire">该链接将在 <b id="expireAt">--</b> 到期，届时内容会被删除。</p>
                <button type="button" class="btn btn-ghost btn-small" id="downloadQrBtn">下载二维码</button>
                <button type="button" class="btn btn-ghost btn-small" id="newOneBtn">再发一条</button>
            </div>
        </div>
    </section>

    <section class="card history-card" id="historyCard" hidden>
        <div class="card-head">
            <h2 class="card-title">我发布的链接</h2>
            <button type="button" class="btn btn-ghost btn-small" id="clearHistoryBtn">清除记录</button>
        </div>
        <p class="history-tip">仅记录在本机浏览器中（不写入服务器），记录包含完整链接与解密密钥，请勿在公共电脑上保留；关闭页面后仍可查看各链接的访问次数。</p>
        <ul class="history-list" id="historyList"></ul>
    </section>

    <section class="card security-card">
        <div class="card-head">
            <h2 class="card-title">🔒 端到端加密说明</h2>
        </div>
        <ul class="security-list">
            <li><b>内容在你的浏览器里加密。</b>发布时，浏览器自动随机生成一个 10 位密钥（大小写字母与数字），用 SHA-256 派生出 AES-256 密钥，并以 AES-256-GCM 算法加密内容；发送到服务器的只有密文，服务器保存的也只有密文。</li>
            <li><b>密钥不经过服务器。</b>密钥只放在分享链接的 <b>#</b> 后面。浏览器向服务器请求页面时不会带上 # 后面的内容，因此服务器的日志和数据文件里既没有密钥，也没有明文，站长也无法查看你发布的内容。</li>
            <li><b>只有拿到完整链接的人能解密。</b>打开链接时，浏览器用 # 后的密钥在本地解密并显示。链接一旦丢失或 # 后的密钥被删掉，内容将无法找回，服务器也无法恢复。</li>
            <li><b>请保管好完整链接。</b>任何拿到完整链接的人都能查看内容，请勿把它发到公开场合。</li>
            <li><b>服务器仍能看到的只有元数据</b>，例如发布时间、过期时间、访问次数和密文大小，看不到内容本身。为确保页面代码不被篡改，请始终通过 HTTPS 访问本站。</li>
        </ul>
    </section>

</main>

<footer class="site-footer">
    <div class="wrap">
        <p><?= APP_NAME ?> · 内容仅保留 <?= (int)EXPIRE_HOURS ?> 小时</p>
    </div>
</footer>

<script src="assets/qrcode.min.js"></script>
<script src="assets/crypto.js"></script>
<script src="assets/editor.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
