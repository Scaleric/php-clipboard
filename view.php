<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/sanitize.php';
require_once __DIR__ . '/lib/storage.php';

$id      = trim((string)($_GET['id'] ?? ''));
$storage = new ClipboardStorage();

// 统计访问：每次打开累加「总访问次数」，并按浏览器会话去重判定「独立访客」
ensure_session();
$record = null;
if ($id !== '') {
    $seen     = isset($_SESSION['cb_seen'][$id]) ? (int)$_SESSION['cb_seen'][$id] : 0;
    $isUnique = (time() - $seen) > VIEW_DEDUP_SECONDS;
    $record   = $storage->increment_view($id, $isUnique);
    if ($record !== null && $isUnique) {
        $_SESSION['cb_seen'][$id] = time();
    }
}

// 记录为扁平 JSON：{ id, v, alg, iv, data, key?, ... }
// 有 key = 默认模式，服务器用 key 解密后返回明文；
// 无 key = 端到端加密，密钥只在链接 # 后，由浏览器本地解密。
$payload       = null;
$isE2e         = false;
$contentHtml   = null;
$decryptFailed = false;
if ($record) {
    $payload = [
        'v'    => 1,
        'alg'  => 'A256GCM',
        'iv'   => (string)$record['iv'],
        'data' => (string)$record['data'],
    ];
    if (empty($record['key'])) {
        $isE2e = true;
    } else {
        $raw    = base64_decode((string)$record['data'], true);
        $iv     = base64_decode((string)$record['iv'], true);
        $plain  = false;
        if ($raw !== false && $iv !== false && strlen($raw) > 16
            && function_exists('openssl_decrypt')) {
            $plain = openssl_decrypt(
                substr($raw, 0, -16),
                'aes-256-gcm',
                hash('sha256', (string)$record['key'], true),
                OPENSSL_RAW_DATA,
                $iv,
                substr($raw, -16)
            );
        }
        if ($plain === false) {
            $decryptFailed = true;
        } else {
            $contentHtml = sanitize_html($plain);
        }
    }
}

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $record ? '分享内容 · ' : '链接失效 · ' ?><?= APP_NAME ?></title>
<meta name="robots" content="noindex,nofollow">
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

<?php if ($record): ?>
    <section class="card view-card">
        <div class="card-head">
            <h2 class="card-title">分享内容</h2>
            <span class="pill" id="expirePill">剩余 <b id="countdown">--:--:--</b></span>
        </div>

<?php if ($isE2e): ?>
        <article class="clip-content" id="clipContent">正在浏览器本地解密…</article>
<?php elseif ($decryptFailed): ?>
        <article class="clip-content" id="clipContent"><p class="clip-error">内容解密失败，数据可能已损坏。</p></article>
<?php else: ?>
        <article class="clip-content" id="clipContent"><?= $contentHtml ?></article>
<?php endif; ?>

        <div class="stat-row" id="statRow">
            <div class="stat-cell">
                <span class="stat-num" id="statViews"><?= (int)($record['views'] ?? 0) ?></span>
                <span class="stat-label">总访问次数</span>
            </div>
            <div class="stat-cell">
                <span class="stat-num" id="statVisitors"><?= (int)($record['visitors'] ?? 0) ?></span>
                <span class="stat-label">独立访客</span>
            </div>
        </div>

        <div class="qr-block">
            <div class="qr-box" id="viewQrBox"></div>
            <div class="qr-side">
                <p class="qr-expire">用手机相机 / 微信扫描二维码，即可打开本页链接，方便查看或转发分享。</p>
                <p class="qr-link" id="viewLinkText"><?= htmlspecialchars(view_url($record['id']), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <div class="view-foot">
            <button type="button" class="btn btn-small" id="copyTextBtn">复制内容</button>
            <a class="btn btn-small btn-primary" href="index.php">我也要发布</a>
        </div>

        <p class="meta-line">
            发布于 <?= date('Y-m-d H:i', (int)$record['created_at']) ?>
             · 有效期至 <?= date('Y-m-d H:i', (int)$record['expires_at']) ?>
             · 到期后自动删除
            <?php if (!empty($record['first_viewed_at'])): ?>
             · 首次访问 <?= date('Y-m-d H:i', (int)$record['first_viewed_at']) ?>
            <?php endif; ?>
<?php if ($isE2e): ?>
            <br>🔒 本内容已端到端加密，服务器只保存密文；解密密钥在链接 # 之后，不会发送到服务器。
<?php else: ?>
            <br>🔒 本内容由服务器加密存储。
<?php endif; ?>
        </p>
    </section>

    <script>
        window.__EXPIRE_AT__  = <?= (int)$record['expires_at'] ?>;
        window.__SERVER_NOW__ = <?= time() ?>;
        window.__VIEW_URL__   = <?= json_encode(view_url($record['id']), JSON_UNESCAPED_SLASHES) ?>;
        window.__ENCRYPTED__  = <?= $isE2e ? json_encode($payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null' ?>;
    </script>
<?php else: ?>

    <section class="card empty-card">
        <div class="empty-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="52" height="52" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="M12 7v5l3 2"></path>
            </svg>
        </div>
        <h2 class="empty-title">链接已失效</h2>
        <p class="empty-desc">
            该内容不存在，或已超过 <?= (int)EXPIRE_HOURS ?> 小时有效期被自动删除。<br>
            出于隐私与安全考虑，过期内容无法找回。
        </p>
        <a class="btn btn-primary" href="index.php">返回首页，新建一条</a>
    </section>

<?php endif; ?>

</main>

<footer class="site-footer">
    <div class="wrap">
        <p><?= APP_NAME ?> · 内容仅保留 <?= (int)EXPIRE_HOURS ?> 小时</p>
    </div>
</footer>

<?php if ($record): ?>
<script src="assets/qrcode.min.js"></script>
<script src="assets/crypto.js"></script>
<?php endif; ?>
<script src="assets/view.js"></script>
</body>
</html>
