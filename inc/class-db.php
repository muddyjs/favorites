<?php
/**
 * ShareaPattern Favorites - 数据库层 (高性能分类版)
 * 处理所有底层的 SQL 操作，支持大数据量下的分类分页过滤
 */

if (!defined('ABSPATH')) exit;

class SP_Fav_DB {

    private static $table_name;

    /**
     * 初始化表名
     */
    public static function init() {
        global $wpdb;
        self::$table_name = $wpdb->prefix . 'user_favorites';
    }

    /**
     * 创建/更新数据库表
     * 资深设计师笔记：复合索引 user_created 是为了让分类排序不产生 FileSort
     */
    public static function create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE " . self::$table_name . " (
            user_id bigint(20) UNSIGNED NOT NULL,
            post_id bigint(20) UNSIGNED NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (user_id, post_id),
            KEY user_created (user_id, created_at),
            KEY post_index (post_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * 添加收藏记录
     * 采用 REPLACE 模式防止并发导致的重复键错误
     */
    public static function add($user_id, $post_id) {
        global $wpdb;
        return $wpdb->replace(
            self::$table_name,
            array(
                'user_id' => $user_id,
                'post_id' => $post_id,
                'created_at' => current_time('mysql')
            ),
            array('%d', '%d', '%s')
        );
    }

    /**
     * 移除收藏记录
     */
    public static function remove($user_id, $post_id) {
        global $wpdb;
        return $wpdb->delete(
            self::$table_name,
            array('user_id' => $user_id, 'post_id' => $post_id),
            array('%d', '%d')
        );
    }

    /**
     * 高性能分页获取 ID (支持分类过滤)
     * 架构师笔记：通过 INNER JOIN 关联 WordPress 标准分类表
     */
    public static function get_paged_favorites($user_id, $posts_per_page = 20, $paged = 1, $cat_slug = '') {
        global $wpdb;
        $offset = (max(1, $paged) - 1) * $posts_per_page;

        // 如果没有分类过滤，走原来的极速索引路径
        if (empty($cat_slug)) {
            return $wpdb->get_col($wpdb->prepare(
                "SELECT post_id FROM " . self::$table_name . "
                 WHERE user_id = %d
                 ORDER BY created_at DESC
                 LIMIT %d OFFSET %d",
                $user_id, $posts_per_page, $offset
            ));
        }

        // 如果有分类过滤（如 crochet），执行关联查询
        return $wpdb->get_col($wpdb->prepare(
            "SELECT f.post_id
             FROM " . self::$table_name . " f
             INNER JOIN {$wpdb->term_relationships} tr ON f.post_id = tr.object_id
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE f.user_id = %d
             AND t.slug = %s
             AND tt.taxonomy = 'category'
             ORDER BY f.created_at DESC
             LIMIT %d OFFSET %d",
            $user_id, $cat_slug, $posts_per_page, $offset
        ));
    }

    /**
     * 获取指定分类下的收藏总数 (用于计算分页)
     */
    public static function get_total_count_by_type($user_id, $cat_slug = '') {
        global $wpdb;

        if (empty($cat_slug)) {
            return (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM " . self::$table_name . " WHERE user_id = %d",
                $user_id
            ));
        }

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(f.post_id)
             FROM " . self::$table_name . " f
             INNER JOIN {$wpdb->term_relationships} tr ON f.post_id = tr.object_id
             INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE f.user_id = %d AND t.slug = %s AND tt.taxonomy = 'category'",
            $user_id, $cat_slug
        ));
    }

    /**
     * 获取用户所有收藏 ID（用于登录时同步 Redis 缓存）
     */
    public static function get_user_favorite_ids($user_id) {
        global $wpdb;
        return $wpdb->get_col($wpdb->prepare(
            "SELECT post_id FROM " . self::$table_name . " WHERE user_id = %d ORDER BY created_at DESC",
            $user_id
        ));
    }
}

// 静态初始化
SP_Fav_DB::init();
