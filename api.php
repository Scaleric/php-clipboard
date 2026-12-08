<?php
/**
 * 接口入口
 *
 * POST api.php?action=publish
 *   参数：content（富文本 HTML）
 *   返回：{ ok, id, url, expires_at, expire_hours }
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
        if (strlen($content) > MAX_CONTENT_BYTES) {
            json_response(['ok' => false, 'error' => '内容过大，请控制在 512KB 以内'], 413);
        }

        $clean = sanitize_html($content);
        if (html_to_text($clean) === '') {
            json_response(['ok' => false, 'error' => '内容为空，请先输入要分享的内容'], 400);
        }

        $record = $storage->save($clean);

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
