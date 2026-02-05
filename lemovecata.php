<?php
/*
Plugin Name: 批量移动文章分类
Plugin URI: https://www.lezaiyun.com/921.html
Description: 一个用于批量移动WordPress文章分类的插件。公众号：<span style="color: red;">老蒋朋友圈</span>
Version: 1.0.0
Author: 老蒋和他的小伙伴
Author URI: https://www.lezaiyun.com/
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: lemovecata
*/

// 启用调试
if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', true);
}
if (!defined('WP_DEBUG_LOG')) {
    define('WP_DEBUG_LOG', true);
}
if (!defined('WP_DEBUG_DISPLAY')) {
    define('WP_DEBUG_DISPLAY', true);
}

// 错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 基本检查
if (!defined('ABSPATH')) {
    exit;
}

// 定义插件常量
if (!defined('LEMOVECATA_VERSION')) {
    define('LEMOVECATA_VERSION', '1.0.0');
}
if (!defined('LEMOVECATA_PLUGIN_FILE')) {
    define('LEMOVECATA_PLUGIN_FILE', __FILE__);
}
if (!defined('LEMOVECATA_PLUGIN_DIR')) {
    define('LEMOVECATA_PLUGIN_DIR', plugin_dir_path(__FILE__));
}
if (!defined('LEMOVECATA_PLUGIN_URL')) {
    define('LEMOVECATA_PLUGIN_URL', plugin_dir_url(__FILE__));
}

// 验证必要文件是否存在
$required_files = [
    'includes/install.php',
    'includes/admin-page.php',
    'includes/ajax-handlers.php'
];

foreach ($required_files as $file) {
    $file_path = LEMOVECATA_PLUGIN_DIR . $file;
    if (!file_exists($file_path)) {
        error_log("LeMoveCATA Plugin Error: Required file not found - {$file_path}");
        wp_die("LeMoveCATA Plugin Error: Required file not found - {$file}");
    }
}

// 加载必要的文件
require_once LEMOVECATA_PLUGIN_DIR . 'includes/install.php';
require_once LEMOVECATA_PLUGIN_DIR . 'includes/admin-page.php';
require_once LEMOVECATA_PLUGIN_DIR . 'includes/ajax-handlers.php';

// 初始化插件
if (!class_exists('LeMoveCATA')) {
    class LeMoveCATA {
        private static $instance = null;

        public static function get_instance() {
            if (null === self::$instance) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        private function __construct() {
            // 注册激活钩子
            register_activation_hook(LEMOVECATA_PLUGIN_FILE, [$this, 'activate']);
            
            // 注册卸载钩子
            register_uninstall_hook(LEMOVECATA_PLUGIN_FILE, ['LeMoveCATA', 'uninstall']);

            // 加载文本域
            add_action('plugins_loaded', [$this, 'load_textdomain']);

            // 初始化管理界面
            if (is_admin()) {
                add_action('admin_menu', [$this, 'add_admin_menu']);
                add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
                
                // 注册 AJAX 处理函数
                add_action('wp_ajax_lemovecata_get_posts', 'lemovecata_get_posts_handler');
                add_action('wp_ajax_lemovecata_move_posts', 'lemovecata_move_posts_handler');
            }
        }

        public function activate() {
            // 检查 PHP 版本
            if (version_compare(PHP_VERSION, '7.4', '<')) {
                deactivate_plugins(plugin_basename(LEMOVECATA_PLUGIN_FILE));
                wp_die('LeMoveCATA 插件需要 PHP 7.4 或更高版本。');
            }

            // 创建日志表
            if (function_exists('lemovecata_install')) {
                lemovecata_install();
            } else {
                error_log('LeMoveCATA Plugin Error: lemovecata_install function not found');
                wp_die('LeMoveCATA Plugin Error: Installation function not found');
            }
        }

        public static function uninstall() {
            if (function_exists('lemovecata_uninstall')) {
                lemovecata_uninstall();
            }
        }

        public function load_textdomain() {
            load_plugin_textdomain('lemovecata', false, dirname(plugin_basename(LEMOVECATA_PLUGIN_FILE)) . '/languages');
        }

        public function add_admin_menu() {
            if (!function_exists('lemovecata_admin_page')) {
                error_log('LeMoveCATA Plugin Error: lemovecata_admin_page function not found');
                return;
            }

            add_menu_page(
                __('批量移动文章分类', 'lemovecata'),
                __('批量移动分类', 'lemovecata'),
                'edit_posts',
                'lemovecata',
                'lemovecata_admin_page',
                'dashicons-move'
            );
        }

        public function enqueue_admin_assets($hook) {
            if ('toplevel_page_lemovecata' !== $hook) {
                return;
            }

            // 检查资源文件是否存在
            $css_file = LEMOVECATA_PLUGIN_DIR . 'assets/css/admin.css';
            $js_file = LEMOVECATA_PLUGIN_DIR . 'assets/js/admin.js';

            if (!file_exists($css_file)) {
                error_log("LeMoveCATA Plugin Error: CSS file not found - {$css_file}");
                return;
            }

            if (!file_exists($js_file)) {
                error_log("LeMoveCATA Plugin Error: JS file not found - {$js_file}");
                return;
            }

            // 注册和加载CSS
            wp_enqueue_style(
                'lemovecata-admin',
                LEMOVECATA_PLUGIN_URL . 'assets/css/admin.css',
                [],
                LEMOVECATA_VERSION
            );

            // 注册和加载JavaScript
            wp_enqueue_script(
                'lemovecata-admin',
                LEMOVECATA_PLUGIN_URL . 'assets/js/admin.js',
                ['jquery'],
                LEMOVECATA_VERSION,
                true
            );

            // 本地化脚本
            wp_localize_script(
                'lemovecata-admin',
                'lemovecataAdmin',
                [
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('lemovecata_get_posts'),
                    'confirmMessage' => __('确定要将选中的文章移动到指定分类吗？', 'lemovecata')
                ]
            );
        }
    }
}

// 初始化插件
function lemovecata() {
    return LeMoveCATA::get_instance();
}

// 启动插件
add_action('plugins_loaded', 'lemovecata');