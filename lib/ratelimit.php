<?php
/**
 * 发布接口限流：按来源 IP 限制每小时发布次数，防止公开部署时被脚本刷满磁盘。
 *
 * 记录存放在 data/.ratelimit.dat（不是 .json，避免被 cleanup.php 当作过期内容删除），
 * 只保存 IP 的 SHA-256 哈希与时间戳，不保存原始 IP。
 * 文件不可写时放行（fail-open）：data/ 本就必须可写才能发布，限流不应成为故障点。
 */

/**
 * 取访客 IP：默认用 REMOTE_ADDR；开启 TRUST_PROXY（容器平台 / 反向代理后部署）时
 * 从 X-Forwarded-For 取第一个合法 IP，否则所有访客会共用代理 IP、限流变成全站共享额度。
 * 前提是代理会覆盖/清洗客户端自带的 X-Forwarded-For，主流容器平台均如此。
 */
function client_ip(): string
{
    if (defined('TRUST_PROXY') && TRUST_PROXY && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $first = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
            return $first;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

/**
 * 检查并记录一次发布尝试。
 *
 * @return bool true = 允许发布；false = 已超过限额
 */
function publish_rate_limit_allow(): bool
{
    $limit  = defined('PUBLISH_RATE_LIMIT') ? (int)PUBLISH_RATE_LIMIT : 30;
    $window = defined('PUBLISH_RATE_WINDOW') ? (int)PUBLISH_RATE_WINDOW : 3600;
    if ($limit <= 0) {
        return true; // 配置为 0 表示关闭限流
    }

    $ip   = client_ip();
    $key  = hash('sha256', $ip);
    $now  = time();
    $file = DATA_DIR . DIRECTORY_SEPARATOR . '.ratelimit.dat';

    $fh = @fopen($file, 'c+');
    if ($fh === false) {
        return true;
    }
    if (!flock($fh, LOCK_EX)) {
        fclose($fh);
        return true;
    }

    $raw  = stream_get_contents($fh);
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) {
        $data = [];
    }

    // 清理窗口外的记录，避免文件无限增长
    foreach ($data as $k => $times) {
        $times = array_values(array_filter(
            is_array($times) ? $times : [],
            static fn($t) => is_int($t) && $t > $now - $window
        ));
        if ($times === []) {
            unset($data[$k]);
        } else {
            $data[$k] = $times;
        }
    }

    $mine = $data[$key] ?? [];
    if (count($mine) >= $limit) {
        // 超限：只写回清理后的数据，不记录本次尝试
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return false;
    }

    $mine[]     = $now;
    $data[$key] = $mine;

    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($data));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    return true;
}
