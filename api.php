<?php
/**
 * 接口入口
 *
 * POST api.php?action=publish
 *   参数：content（浏览器端加密后的密文信封 JSON，见 assets/crypto.js）
 *         服务器只保存密文，解密密钥在分享链接 # 之后，永不发送到服务器。
 *   返回：{ ok, id, url, expires_at, expire_hours }（url 不含密钥，由浏览器拼上 #密钥）
 */

require_once __DIR__ . '/config.php';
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
        // 密文经 Base64 编码后体积约为明文的 4/3，再加信封开销
        if (strlen($content) > (int)(MAX_CONTENT_BYTES * 1.4) + 1024) {
            json_response(['ok' => false, 'error' => '内容过大，请控制在 512KB 以内'], 413);
        }

        // 只接受浏览器端加密的密文信封，拒绝明文提交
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

        // 以规范形式保存密文信封（丢弃客户端附带的任何多余字段）
        $envelope = json_encode([
            'v'    => 1,
            'alg'  => 'A256GCM',
            'iv'   => base64_encode($iv),
            'data' => base64_encode($data),
        ]);

        $record = $storage->save($envelope);

        json_response([
            'ok'           => true,
            'id'           => $record['id'],
            'url'          => view_url($record['id']),
            'expires_at'   => $record['expires_at'],
            'server_time'  => time(),
            'expire_hours' => EXPIRE_HOURS,
        ]);
        break;

    case 'stats':
        // 查询某条内容的访问统计（支持 GET / POST，便于前端轮询）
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
