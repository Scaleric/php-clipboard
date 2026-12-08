<?php
/**
 * 过期内容批量清理脚本
 *
 * 用法一（推荐）：服务器计划任务（cron），每小时执行一次
 *     0 * * * * /usr/bin/php /path/to/cleanup.php
 *
 * 用法二：直接访问 http(s)://你的域名/cleanup.php
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/storage.php';

$storage = new ClipboardStorage();
$removed = $storage->cleanup();
$active  = $storage->count_active();
$now     = date('Y-m-d H:i:s');

$isCli = (PHP_SAPI === 'cli');

if ($isCli) {
    echo "[{$now}] 已清理过期内容 {$removed} 条，当前有效内容 {$active} 条。\n";
} else {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'ok'      => true,
        'removed' => $removed,
        'active'  => $active,
        'time'    => $now,
    ], JSON_UNESCAPED_UNICODE);
}
