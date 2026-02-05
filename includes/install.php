<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// 插件激活时创建日志表
register_activation_hook(LEMOVECATA_PLUGIN_FILE, 'lemovecata_install');

function lemovecata_install() {
    global $wpdb;
    
    try {
        $table_name = $wpdb->prefix . 'lemovecata_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            post_id bigint(20) NOT NULL,
            target_category bigint(20) NOT NULL,
            timestamp datetime NOT NULL,
            user_id bigint(20) NOT NULL,
            PRIMARY KEY  (id),
            KEY post_id (post_id),
            KEY target_category (target_category),
            KEY user_id (user_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        // 记录安装日志
        error_log('LeMoveCATA Plugin: Installation completed successfully');
        
        return true;
    } catch (Exception $e) {
        error_log('LeMoveCATA Plugin Installation Error: ' . $e->getMessage());
        return false;
    }
}

// 插件卸载时删除日志表
register_uninstall_hook(LEMOVECATA_PLUGIN_FILE, 'lemovecata_uninstall');

function lemovecata_uninstall() {
    global $wpdb;
    
    try {
        $table_name = $wpdb->prefix . 'lemovecata_logs';
        $wpdb->query("DROP TABLE IF EXISTS $table_name");

        // 记录卸载日志
        error_log('LeMoveCATA Plugin: Uninstallation completed successfully');
        
        return true;
    } catch (Exception $e) {
        error_log('LeMoveCATA Plugin Uninstallation Error: ' . $e->getMessage());
        return false;
    }
} 