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
<meta name="description" content="在线富文本剪贴板：内容加密存储后分享，可选端到端加密，生成链接与二维码，24 小时后自动销毁。">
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
            <span class="hint">🔒 内容加密存储 · 链接有效期 <b><?= (int)EXPIRE_HOURS ?></b> 小时，到期自动删除</span>
        </div>

        <label class="e2e-toggle">
            <input type="checkbox" id="e2eToggle">
            <span><b>端到端加密</b>（密钥只在链接 # 后，服务器无法查看；部分手机浏览器可能无法解密）</span>
        </label>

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

        <p class="result-tip" id="resultTip">在手机上用相机 / 微信扫描下方二维码，或在浏览器打开链接即可查看内容。</p>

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
        <p class="history-tip">仅记录在本机浏览器中（不写入服务器），端到端加密的记录包含完整链接与解密密钥，请勿在公共电脑上保留；关闭页面后仍可查看各链接的访问次数。</p>
        <ul class="history-list" id="historyList"></ul>
    </section>

    <section class="card security-card">
        <div class="card-head">
            <h2 class="card-title">🔒 加密说明</h2>
        </div>
        <p class="security-caption"><b>默认（不勾选）：</b>服务器加密存储，兼容所有浏览器</p>
        <div class="security-flow" role="img" aria-label="默认加密流程：你的浏览器生成密钥，把内容和密钥一起发送到服务器；服务器用密钥 AES-256 加密存储，打开链接时在服务端解密，把明文返回给对方浏览器直接查看，链接不带密钥。">
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">📝</div>
                <div class="flow-title">你的浏览器</div>
                <div class="flow-desc">🔑 随机生成密钥<br>内容与密钥一起发送</div>
            </div>
            <div class="flow-arrow" aria-hidden="true">
                <span class="flow-arrow-label">内容 + 密钥</span>
                <span class="flow-arrow-icon">➜</span>
            </div>
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">🗄️</div>
                <div class="flow-title">服务器</div>
                <div class="flow-desc">AES-256 加密存储<br>打开时服务端解密</div>
            </div>
            <div class="flow-arrow" aria-hidden="true">
                <span class="flow-arrow-label">返回明文</span>
                <span class="flow-arrow-icon">➜</span>
            </div>
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">📱</div>
                <div class="flow-title">对方浏览器</div>
                <div class="flow-desc">直接查看<br>链接不带密钥</div>
            </div>
        </div>

        <p class="security-caption security-caption-gap"><b>勾选「端到端加密」后：</b>密钥不经过服务器，服务器看不到内容</p>
        <div class="security-flow" role="img" aria-label="端到端加密流程：你的浏览器生成密钥并加密内容，只把密文发送到服务器保存；对方浏览器拿到密文后，用链接井号后的密钥在本地解密查看，密钥不经过服务器。">
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">📝</div>
                <div class="flow-title">你的浏览器</div>
                <div class="flow-desc">🔑 随机生成密钥<br>AES-256 加密</div>
            </div>
            <div class="flow-arrow" aria-hidden="true">
                <span class="flow-arrow-label">只发送密文</span>
                <span class="flow-arrow-icon">➜</span>
            </div>
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">🗄️</div>
                <div class="flow-title">服务器</div>
                <div class="flow-desc">只保存密文<br>看不到内容</div>
            </div>
            <div class="flow-arrow" aria-hidden="true">
                <span class="flow-arrow-label">返回密文</span>
                <span class="flow-arrow-icon">➜</span>
            </div>
            <div class="flow-step">
                <div class="flow-icon" aria-hidden="true">📱</div>
                <div class="flow-title">对方浏览器</div>
                <div class="flow-desc">🔑 用 # 后密钥<br>本地解密查看</div>
            </div>
        </div>

        <div class="link-anatomy">
            <code><span class="link-server">view.php?id=a1b2c3d4e5</span><span class="link-key">#AbC123xYz9</span></code>
            <div class="link-legend">
                <span><i class="legend-dot legend-server"></i>服务器可见</span>
                <span><i class="legend-dot legend-key"></i>解密密钥 · 不发送到服务器</span>
            </div>
        </div>

        <p class="security-note">⚠️ 端到端加密时，完整链接就是钥匙：任何拿到它的人都能查看，请勿公开分享；链接丢失后内容无法找回。</p>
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
