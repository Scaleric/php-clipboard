<?php
/**
 * 剪贴板存储层：以「一条内容 = 一个 JSON 文件」的方式落地，
 * 读取时惰性清理过期内容，并可被 cleanup.php 批量清理。
 */

require_once __DIR__ . '/../config.php';

class ClipboardStorage
{
    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? DATA_DIR;
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0755, true);
        }
    }

    /** 生成一个短小、易读、且不重复的内容 ID */
    public function generate_id(): string
    {
        // 去掉 0/O/1/l 等易混淆字符，方便用户手动输入
        $chars = 'abcdefghijkmnpqrstuvwxyz23456789';
        $len   = strlen($chars);
        do {
            $id = '';
            for ($i = 0; $i < 10; $i++) {
                $id .= $chars[random_int(0, $len - 1)];
            }
        } while (is_file($this->path($id)));
        return $id;
    }

    /** 校验 ID 合法性，防止路径穿越 */
    public function is_valid_id(string $id): bool
    {
        return (bool)preg_match('/^[a-z0-9]{6,16}$/', $id);
    }

    private function path(string $id): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . $id . '.json';
    }

    /**
     * 保存加密内容，返回写入的记录。记录为扁平 JSON：
     * { id, v, alg, iv, data, key?, created_at, expires_at, views, ... }
     * 端到端加密时 $key 为 null（密钥只在链接 # 后，服务器没有）；
     * 默认模式 $key 为浏览器生成的密钥，服务器凭它解密后返回明文。
     */
    public function save(array $payload, ?string $key = null, ?int $expireHours = null): array
    {
        $expireHours = $expireHours ?? EXPIRE_HOURS;
        $id  = $this->generate_id();
        $now = time();

        $record = [
            'id'   => $id,
            'v'    => 1,
            'alg'  => 'A256GCM',
            'iv'   => $payload['iv'],
            'data' => $payload['data'],
        ];
        if ($key !== null) {
            $record['key'] = $key;
        }
        $record += [
            'created_at'      => $now,
            'expires_at'      => $now + $expireHours * 3600,
            'views'           => 0,     // 总访问次数（每次打开都累加）
            'visitors'        => 0,     // 独立访客数（按浏览器会话去重）
            'first_viewed_at' => null,  // 首次访问时间
            'last_viewed_at'  => null,  // 最近一次访问时间
        ];

        $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        file_put_contents($this->path($id), $json, LOCK_EX);

        return $record;
    }

    /**
     * 读取内容。若已过期则立即删除文件并返回 null。
     */
    public function get(string $id): ?array
    {
        if (!$this->is_valid_id($id)) {
            return null;
        }

        $path = $this->path($id);
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $record = json_decode($raw, true);
        if (!is_array($record) || !isset($record['data'], $record['iv'])) {
            @unlink($path);
            return null;
        }

        // 过期即销毁
        if (($record['expires_at'] ?? 0) <= time()) {
            @unlink($path);
            return null;
        }

        return $record;
    }

    /**
     * 记录一次访问：读取记录 → 累加计数 → 写回，全程持独占锁，避免并发丢计数。
     *
     * @param string $id          内容 ID
     * @param bool   $countUnique 是否计入独立访客（由调用方按会话去重后决定）
     * @return array|null         更新后的记录；内容不存在 / 已过期时返回 null
     */
    public function increment_view(string $id, bool $countUnique = true): ?array
    {
        if (!$this->is_valid_id($id)) {
            return null;
        }

        $path = $this->path($id);
        if (!is_file($path)) {
            return null;
        }

        $fh = @fopen($path, 'r+');
        if ($fh === false) {
            return null;
        }

        if (!flock($fh, LOCK_EX)) {
            fclose($fh);
            return null;
        }

        $raw    = stream_get_contents($fh);
        $record = json_decode((string)$raw, true);

        // 记录损坏或已过期：直接销毁
        if (!is_array($record) || !isset($record['data'], $record['iv']) || ($record['expires_at'] ?? 0) <= time()) {
            flock($fh, LOCK_UN);
            fclose($fh);
            @unlink($path);
            return null;
        }

        $now = time();

        $record['views']          = (int)($record['views'] ?? 0) + 1;
        $record['visitors']       = (int)($record['visitors'] ?? 0) + ($countUnique ? 1 : 0);
        $record['last_viewed_at'] = $now;
        if (empty($record['first_viewed_at'])) {
            $record['first_viewed_at'] = $now;
        }

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);

        return $record;
    }

    /**
     * 只读取访问统计，不增加计数。内容不存在 / 已过期时返回 null。
     */
    public function get_stats(string $id): ?array
    {
        $record = $this->get($id);
        if ($record === null) {
            return null;
        }
        return $this->stats_of($record);
    }

    /**
     * 从记录中提取统计字段，对旧数据缺失的字段做兼容。
     */
    public function stats_of(array $record): array
    {
        return [
            'id'              => $record['id'] ?? '',
            'views'           => (int)($record['views'] ?? 0),
            'visitors'        => (int)($record['visitors'] ?? 0),
            'created_at'      => (int)($record['created_at'] ?? 0),
            'expires_at'      => (int)($record['expires_at'] ?? 0),
            'first_viewed_at' => isset($record['first_viewed_at']) ? (int)$record['first_viewed_at'] : 0,
            'last_viewed_at'  => isset($record['last_viewed_at']) ? (int)$record['last_viewed_at'] : 0,
        ];
    }

    public function delete(string $id): bool
    {
        if (!$this->is_valid_id($id)) {
            return false;
        }
        $path = $this->path($id);
        return is_file($path) ? @unlink($path) : false;
    }

    /**
     * 扫描并删除所有已过期内容，返回清理条数。
     * 可通过计划任务（cron）定时调用 cleanup.php 触发。
     */
    public function cleanup(): int
    {
        $count = 0;
        $files = glob($this->dir . DIRECTORY_SEPARATOR . '*.json') ?: [];

        foreach ($files as $file) {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                continue;
            }
            $record = json_decode($raw, true);
            if (!is_array($record) || ($record['expires_at'] ?? 0) <= time()) {
                if (@unlink($file)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /** 统计当前有效内容数量（用于展示） */
    public function count_active(): int
    {
        $count = 0;
        $files = glob($this->dir . DIRECTORY_SEPARATOR . '*.json') ?: [];
        foreach ($files as $file) {
            $record = json_decode((string)@file_get_contents($file), true);
            if (is_array($record) && ($record['expires_at'] ?? 0) > time()) {
                $count++;
            }
        }
        return $count;
    }
}
