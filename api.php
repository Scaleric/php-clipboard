<?php
/**
 * 接口入口
 *
 * POST api.php?action=publish
 *   默认模式（e2e=0）：content=富文本 HTML，key=浏览器生成的 10 位密钥；
 *                     服务器净化后用该密钥 AES-256-GCM 加密存储，查看时服务端解密。
 *   端到端模式（e2e=1）：content=浏览器端加密的密文信封 JSON（见 assets/crypto.js），
 *                     不发送密钥，密钥只在分享链接 # 之后，服务器无法解密。
 *   返回：{ ok, id, url, e2e, expires_at, expire_hours }
 *         url 不含密钥；端到端模式由浏览器在本地拼上 #密钥。
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/sanitize.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/ratelimit.php';

header('X-Content-Type-Options: nosniff');

$method  = $_SERVER['REQUEST_METHOD'] ?? '';
$action  = (string)($_GET['action'] ?? $_POST['action'] ?? '');
$storage = new ClipboardStorage();

// 顺手清理一次过期内容，避免长期无人触发清理
if (random_int(1, 30) === 7) {
    $storage->cleanup();
}

switch ($action) {
    case 'publish':
        if ($method !== 'POST') {
            json_response(['ok' => false, 'error' => '发布接口仅支持 POST 请求'], 405);
        }

        if (!publish_rate_limit_allow()) {
            header('Retry-After: ' . PUBLISH_RATE_WINDOW);
            json_response(['ok' => false, 'error' => '发布太频繁，请稍后再试'], 429);
        }

        $content = $_POST['content'] ?? '';
        if (!is_string($content)) {
            json_response(['ok' => false, 'error' => '内容格式不正确'], 400);
        }
        $e2e = ($_POST['e2e'] ?? '') === '1';

        if ($e2e) {
            // 端到端模式：只接受浏览器端加密的密文信封，密钥不发送到服务器
            // 密文经 Base64 编码后体积约为明文的 4/3，再加信封开销
            if (strlen($content) > (int)(MAX_CONTENT_BYTES * 1.4) + 1024) {
                json_response(['ok' => false, 'error' => '内容过大，请控制在 512KB 以内'], 413);
            }
            $payload = json_decode($content, true);
            $iv      = is_array($payload) && is_string($payload['iv'] ?? null)
                ? base64_decode($payload['iv'], true) : false;
            $data    = is_array($payload) && is_string($payload['data'] ?? null)
                ? base64_decode($payload['data'], true) : false;
            if (!is_array($payload)
                || ($payload['v'] ?? null) !== 1
                || ($payload['alg'] ?? null) !== 'A256GCM'
                || $iv === false || strlen($iv) !== 12
                || $data === false || strlen($data) < 17
                || strlen($data) > MAX_CONTENT_BYTES + 16) {
                json_response(['ok' => false, 'error' => '内容格式不正确，请刷新页面后重新发布'], 400);
            }
            $record = $storage->save([
                'iv'   => base64_encode($iv),
                'data' => base64_encode($data),
            ]);
        } else {
            // 默认模式：浏览器把内容和密钥发到服务器，服务器净化后加密存储
            if (strlen($content) > MAX_CONTENT_BYTES) {
                json_response(['ok' => false, 'error' => '内容过大，请控制在 512KB 以内'], 413);
            }
            $key = $_POST['key'] ?? '';
            if (!is_string($key) || !preg_match('/^[A-Za-z0-9]{10}$/', $key)) {
                json_response(['ok' => false, 'error' => '内容格式不正确，请刷新页面后重新发布'], 400);
            }
            $clean = sanitize_html($content);
            if (html_to_text($clean) === '') {
                json_response(['ok' => false, 'error' => '内容为空，请先输入要分享的内容'], 400);
            }
            if (!function_exists('openssl_encrypt')) {
                json_response(['ok' => false, 'error' => '服务器未启用 OpenSSL 扩展，无法加密存储'], 500);
            }
            $iv     = random_bytes(12);
            $tag    = '';
            $cipher = openssl_encrypt(
                $clean,
                'aes-256-gcm',
                hash('sha256', $key, true),
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                '',
                16
            );
            if ($cipher === false) {
                json_response(['ok' => false, 'error' => '加密失败，请稍后重试'], 500);
            }
            $record = $storage->save([
                'iv'   => base64_encode($iv),
                'data' => base64_encode($cipher . $tag),
            ], $key);
        }

        json_response([
            'ok'           => true,
            'id'           => $record['id'],
            'url'          => view_url($record['id']),
            'e2e'          => $e2e,
            'expires_at'   => $record['expires_at'],
            'server_time'  => time(),
            'expire_hours' => EXPIRE_HOURS,
        ]);
        break;

    case 'stats':
        // 批量查询：POST ids=id1,id2,...（或 ids[]=id1&ids[]=id2），一次返回全部统计，
        // 减少请求次数（部分 PHP 空间对访问次数有限制）。单条查询见下方 id 参数。
        if (isset($_POST['ids'])) {
            $raw = $_POST['ids'];
            $ids = is_array($raw) ? $raw : explode(',', (string)$raw);
            $ids = array_values(array_unique(array_filter(array_map(
                function ($v) { return is_string($v) ? trim($v) : ''; },
                $ids
            ))));
            if (!$ids) {
                json_response(['ok' => false, 'error' => '缺少有效的内容 ID'], 400);
            }
            $ids = array_slice($ids, 0, 50);

            $statsMap = [];
            foreach ($ids as $oneId) {
                $one = $storage->is_valid_id($oneId) ? $storage->get_stats($oneId) : null;
                $statsMap[$oneId] = $one === null
                    ? ['ok' => false, 'active' => false]
                    : [
                        'ok'         => true,
                        'active'     => true,
                        'views'      => $one['views'],
                        'visitors'   => $one['visitors'],
                        'created_at' => $one['created_at'],
                        'expires_at' => $one['expires_at'],
                    ];
            }
            json_response([
                'ok'          => true,
                'stats'       => $statsMap,
                'server_time' => time(),
            ]);
        }

        // 单条查询：GET / POST id=<内容ID>
        $id = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));
        if ($id === '' || !$storage->is_valid_id($id)) {
            json_response(['ok' => false, 'error' => '缺少有效的内容 ID'], 400);
        }

        $stats = $storage->get_stats($id);
        if ($stats === null) {
            json_response(['ok' => false, 'active' => false, 'error' => '链接不存在或已过期'], 404);
        }

        json_response([
            'ok'          => true,
            'active'      => true,
            'id'          => $stats['id'],
            'views'       => $stats['views'],
            'visitors'    => $stats['visitors'],
            'created_at'  => $stats['created_at'],
            'expires_at'  => $stats['expires_at'],
            'server_time' => time(),
        ]);
        break;

    default:
        json_response(['ok' => false, 'error' => '未知操作'], 400);
}
