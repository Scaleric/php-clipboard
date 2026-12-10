<?php
/**
 * 云剪贴板 —— 全局配置
 *
 * 说明：本项目为纯 PHP + 文件存储实现，无需数据库，
 * 可直接上传到任意支持 PHP 的虚拟主机 / 云空间运行。
 */

// 剪贴板有效期（小时）。到期后内容会被自动删除，链接失效。
define('EXPIRE_HOURS', 24);

// 独立访客判定的去重窗口（秒）：同一浏览器对同一条链接，
// 在此时间内重复打开只记 1 个独立访客；总访问次数仍按每次打开累计。
// 默认 1800 秒 = 30 分钟。
define('VIEW_DEDUP_SECONDS', 1800);

// 单条内容体积上限（字节），默认 512KB
define('MAX_CONTENT_BYTES', 512 * 1024);

// 发布限流：同一 IP 在窗口内最多发布的条数（防脚本刷满磁盘）。设为 0 关闭限流。
define('PUBLISH_RATE_LIMIT', 30);
define('PUBLISH_RATE_WINDOW', 3600); // 秒

// 是否信任反向代理转发的 X-Forwarded-For（发布限流取真实访客 IP 用）。
// 部署在容器平台 / 反向代理之后时必须开启，否则所有访客共用代理 IP，
// 限流会变成全站共享额度。开启方式：设置环境变量 CLIPBOARD_TRUST_PROXY=1，
// 或直接把下面改成 true。直连部署（无代理）务必保持关闭，
// 否则任何人都能伪造 X-Forwarded-For 绕过限流。
define('TRUST_PROXY', getenv('CLIPBOARD_TRUST_PROXY') === '1');

// 数据存储目录（需具备写权限，脚本会自动创建）
define('DATA_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'data');

// 站点名称与标语
define('APP_NAME', '云剪贴板');
define('APP_SLOGAN', '粘贴即分享 · 24 小时后自动销毁');

date_default_timezone_set('Asia/Shanghai');

/**
 * 计算站点根地址，自动适配 http / https、域名与子目录部署。
 */
function app_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    $scheme = $https ? 'https' : 'http';

    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';

    $dir = str_replace('\\', '/', dirname($script));
    $dir = ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');

    return $scheme . '://' . $host . $dir;
}

/**
 * 生成某条内容的访问链接。
 */
function view_url(string $id): string
{
    return app_base_url() . '/view.php?id=' . rawurlencode($id);
}

/**
 * 输出 JSON 并结束请求。
 */
function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * 启动浏览器会话（仅查看页 / 统计接口需要）。
 * 用于按「浏览器会话」维度判定独立访客，数据只存在服务端会话中，
 * 不写入内容文件，也不与他人共享。
 */
function ensure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}
