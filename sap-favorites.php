<?php
/*
Plugin Name: ShareaPattern High-Perf Favorites
Description: 专为 50万+ 模式和 30万+ 用户设计的极速收藏系统。采用 Redis Sets + 独立复合主键表架构。
Version: 1.0
Author: sap
Update URI: false
*/

if (!defined('ABSPATH')) exit;

// 1. 定义插件路径常量
define('SP_FAV_PATH', plugin_dir_path(__FILE__));
define('SP_FAV_URL', plugin_dir_url(__FILE__));

/**
 * 2. 自动加载模块
 * 资深设计师笔记：采用手动引入确保加载顺序，优先加载 DB 和 Redis
 */
require_once SP_FAV_PATH . 'inc/class-db.php';
require_once SP_FAV_PATH . 'inc/class-redis.php';
require_once SP_FAV_PATH . 'inc/class-rest.php';

/**
 * 3. 插件激活钩子：初始化数据库表
 */
register_activation_hook(__FILE__, array('SP_Fav_DB', 'create_table'));

/**
 * 4. 核心功能：用户登录时异步预加载数据到 Redis
 * 资深设计师笔记：这是解决百万流量并发查询的关键步骤
 */
add_action('wp_login', function($user_login, $user) {
    $user_id = $user->ID;
    $post_ids = SP_Fav_DB::get_user_favorite_ids($user_id);
    
    if (!empty($post_ids)) {
        $redis = SP_Fav_Redis::get_instance();
        $redis->preload($user_id, $post_ids);
    }
}, 10, 2);

/**
 * 5. 注入高性能前端脚本
 */
add_action('wp_enqueue_scripts', function() {
    // 仅在前端加载，且不依赖 jQuery 以提升 LCP 分数
    wp_enqueue_script('sp-fav-main', SP_FAV_URL . 'assets/main.js', array(), '1.0', true);
    
    // 注入 REST 接口地址和安全校验 Nonce
    wp_localize_script('sp-fav-main', 'sp_fav_obj', array(
        'rest_url'     => esc_url_raw(rest_url()),
        'nonce'        => wp_create_nonce('wp_rest'),
        'is_logged_in' => is_user_logged_in() ? "1" : "0"
    ));
});

/**
 * 6. 全局 Helper 函数：方便在主题模板中使用
 * 示例：<?php if (sp_is_post_saved(get_the_ID())) { ... } ?>
 */
function sp_is_post_saved($post_id) {
    if (!is_user_logged_in()) return false;
    
    $user_id = get_current_user_id();
    $redis = SP_Fav_Redis::get_instance();
    
    // 1. 先查 Redis (极致速度)
    $status = $redis->is_favorited($user_id, $post_id);

    if ($status === true) return true;

    /**
     * 2. 核心修复：增加“真查询”兜底
     * 如果 Redis 返回 false，不一定是没收藏，可能是缓存丢了。
     * 我们需要去数据库确认一眼。
     */
    // 检查这个用户的缓存是否完整存在（可以通过一个特殊的标记位判断）
    // 如果怀疑缓存失效，直接查一次数据库
    $all_ids = SP_Fav_DB::get_user_favorite_ids($user_id);

    if (in_array($post_id, $all_ids)) {
        // 发现数据库里有，顺手把缓存补上，防止下次再穿透
        $redis->preload($user_id, $all_ids);
        return true;
    }

    return false;
}
