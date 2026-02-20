<?php
/**
 * ShareaPattern Favorites - REST API 指挥层
 * 核心逻辑：替代 admin-ajax，提供高性能的异步状态切换接口
 */

if (!defined('ABSPATH')) exit;

class SP_Fav_REST {

    private static $namespace = 'sharea/v1';
    private static $route = '/favorite';

    /**
     * 注册 REST API 路由
     */
    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }

    public static function register_routes() {
        register_rest_route(self::$namespace, self::$route, array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'handle_toggle'),
            'permission_callback' => array(__CLASS__, 'check_permission'),
            'args'                => array(
                'post_id' => array(
                    'required'          => true,
                    'validate_callback' => function($param) {
                        return is_numeric($param);
                    }
                ),
            ),
        ));
    }

    /**
     * 权限检查：确保用户已登录
     */
    public static function check_permission() {
        return is_user_logged_in();
    }

    /**
     * 核心处理逻辑
     */
    public static function handle_toggle($request) {
        $post_id = (int) $request->get_param('post_id');
        $user_id = get_current_user_id();

        $redis = SP_Fav_Redis::get_instance();
        
        // 1. 先检查当前 Redis 状态
        $is_fav = $redis->is_favorited($user_id, $post_id);
        $new_status = $is_fav ? 'removed' : 'added';

        // 2. 瞬间更新 Redis 缓存，保证前端响应极致速度
        $redis->toggle($user_id, $post_id, $is_fav ? 'remove' : 'add');

        // 3. 利用 shutdown 钩子进行异步数据库持久化
        // 资深设计师笔记：这意味着用户在收到“成功”反馈时，数据库操作还在后台排队，不占用用户等待时间。
        add_action('shutdown', function() use ($user_id, $post_id, $new_status) {
            if ($new_status === 'added') {
                SP_Fav_DB::add($user_id, $post_id);
            } else {
                SP_Fav_DB::remove($user_id, $post_id);
            }
        });

        return new WP_REST_Response(array(
            'success' => true,
            'status'  => $new_status,
            'post_id' => $post_id
        ), 200);
    }
}

// 启动指挥部
SP_Fav_REST::init();
