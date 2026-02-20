<?php
/**
 * ShareaPattern Favorites - Redis 极速层
 * 核心逻辑：利用 Redis Sets 实现 O(1) 级别的查询响应
 */

if (!defined('ABSPATH')) exit;

class SP_Fav_Redis {

    private static $instance = null;
    private $redis;
    private $prefix = 'sp_fav:'; // 键名前缀

    /**
     * 单例模式：确保全站仅维持一个 Redis 连接
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->redis = new Redis();
        try {
            // 建议使用 Unix Socket 连接以获得更高性能（如果服务器支持）
            $this->redis->connect('127.0.0.1', 6379);
            // 如果有密码，请取消注释： $this->redis->auth('your_password');
        } catch (Exception $e) {
            error_log('Redis Connection Failed: ' . $e->getMessage());
            $this->redis = null;
        }
    }

    /**
     * 生成用户唯一的 Redis Key
     */
    private function get_key($user_id) {
        return $this->prefix . $user_id;
    }

    /**
     * 极速检查：判断文章是否已被收藏
     * 资深设计师笔记：此操作在内存中完成，耗时 < 1ms
     */
    public function is_favorited($user_id, $post_id) {
        if (!$this->redis) return false;
        return $this->redis->sIsMember($this->get_key($user_id), $post_id);
    }

    /**
     * 批量检查：利用 Pipeline（管道）解决瀑布流 N+1 查询问题
     * 场景：一次性检查当前页 50 个文章的收藏状态
     */
    public function check_multi($user_id, $post_ids) {
        if (!$this->redis || empty($post_ids)) return array();

        $key = $this->get_key($user_id);
        $pipe = $this->redis->multi(Redis::PIPELINE); // 开启管道
        
        foreach ($post_ids as $id) {
            $pipe->sIsMember($key, $id);
        }

        $results = $pipe->exec();
        // 将结果映射回文章 ID 数组
        return array_combine($post_ids, $results);
    }

    /**
     * 写入/移除操作：仅操作缓存
     */
    public function toggle($user_id, $post_id, $action = 'add') {
        if (!$this->redis) return;

        $key = $this->get_key($user_id);
        if ($action === 'add') {
            $this->redis->sAdd($key, $post_id);
            $this->redis->expire($key, 604800); // 活跃用户缓存保留 7 天
        } else {
            $this->redis->sRem($key, $post_id);
        }
    }

    /**
     * 从数据库预加载数据到 Redis
     */
    public function preload($user_id, $post_ids) {
        if (!$this->redis || empty($post_ids)) return;

        $key = $this->get_key($user_id);
        $this->redis->del($key); // 先清空
        
        // 批量添加，避免多次网络往返
        call_user_func_array(array($this->redis, 'sAdd'), array_merge(array($key), $post_ids));
        $this->redis->expire($key, 604800);
    }
}
