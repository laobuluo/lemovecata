<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// 注册和加载 CSS 和 JS
add_action('admin_enqueue_scripts', 'lemovecata_enqueue_admin_scripts');
function lemovecata_enqueue_admin_scripts($hook): void {
    if ($hook !== 'toplevel_page_lemovecata') {
        return;
    }

    wp_enqueue_style(
        'lemovecata-admin',
        plugins_url('assets/css/admin.css', LEMOVECATA_PLUGIN_FILE),
        [],
        LEMOVECATA_VERSION
    );

    wp_enqueue_script(
        'lemovecata-admin',
        plugins_url('assets/js/admin.js', LEMOVECATA_PLUGIN_FILE),
        ['jquery'],
        LEMOVECATA_VERSION,
        true
    );

    wp_localize_script('lemovecata-admin', 'lemovecataAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('lemovecata_get_posts'),
        'confirmMessage' => __('确定要将选中的文章移动到指定分类吗？', 'lemovecata')
    ]);
}

// 渲染管理页面
function lemovecata_admin_page(): void {
    // 验证权限
    if (!current_user_can('edit_posts')) {
        wp_die(__('您没有足够的权限访问此页面。', 'lemovecata'));
    }

    // 获取所有分类
    $categories = get_categories([
        'hide_empty' => false,
        'orderby' => 'name',
        'order' => 'ASC'
    ]);

    // 处理消息提示
    $message = isset($_GET['message']) ? sanitize_text_field($_GET['message']) : '';
    $detail = isset($_GET['detail']) ? urldecode($_GET['detail']) : '';
    
    if ($message) {
        $class = $message === 'success' ? 'notice-success' : 'notice-error';
        echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($detail) . '</p></div>';
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
        <p>批量转移文章分类设置界面。<a href="https://www.laojiang.me/7219.html" target="_blank">插件介绍</a>（关注公众号：<span style="color: red;">老蒋朋友圈</span>）</p>
        <div class="lemovecata-container">
            <!-- AJAX 表单 -->
            <form id="lemovecata-ajax-form" style="display: none;">
                <input type="hidden" name="action" value="lemovecata_move_posts">
                <input type="hidden" name="_ajax_nonce" value="<?php echo wp_create_nonce('lemovecata_get_posts'); ?>">
                
                <!-- 搜索和筛选 -->
                <div class="lemovecata-filters">
                    <input type="text" name="search" placeholder="搜索文章..." class="regular-text">
                    <select name="category" class="postform">
                        <option value="">所有分类</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>">
                            <?php echo esc_html($category->name); ?> (<?php echo esc_html($category->count); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button" id="lemovecata-search">搜索</button>
                </div>

                <!-- 文章列表 -->
                <div class="lemovecata-posts-container">
                    <div class="lemovecata-loading" style="display: none;">
                        <span class="spinner is-active"></span>
                        <span class="loading-text">加载中...</span>
                    </div>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <td class="manage-column column-cb check-column">
                                    <input type="checkbox" id="lemovecata-select-all">
                                </td>
                                <th>标题</th>
                                <th>当前分类</th>
                                <th>作者</th>
                                <th>日期</th>
                            </tr>
                        </thead>
                        <tbody id="lemovecata-posts-list"></tbody>
                    </table>
                    <div class="tablenav bottom">
                        <div class="tablenav-pages" id="lemovecata-pagination"></div>
                    </div>
                </div>

                <!-- 目标分类选择 -->
                <div class="lemovecata-target">
                    <select name="target_category" class="postform" required>
                        <option value="">选择目标分类...</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>">
                            <?php echo esc_html($category->name); ?> (<?php echo esc_html($category->count); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <label class="lemovecata-keep-original">
                        <input type="checkbox" name="keep_original" checked>
                        保留原有分类
                    </label>
                    <button type="submit" class="button button-primary" id="lemovecata-move">移动到选定分类</button>
                </div>
            </form>

            <!-- 传统表单 -->
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="lemovecata-form">
                <input type="hidden" name="action" value="lemovecata_move_posts">
                <?php wp_nonce_field('lemovecata_move_posts', 'lemovecata_nonce'); ?>
                
                <!-- 搜索和筛选 -->
                <div class="lemovecata-filters">
                    <input type="text" name="search" placeholder="搜索文章..." class="regular-text">
                    <select name="category" class="postform">
                        <option value="">所有分类</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>">
                            <?php echo esc_html($category->name); ?> (<?php echo esc_html($category->count); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button" id="lemovecata-search">搜索</button>
                </div>

                <!-- 文章列表 -->
                <div class="lemovecata-posts-container">
                    <div class="lemovecata-loading" style="display: none;">
                        <span class="spinner is-active"></span>
                        <span class="loading-text">加载中...</span>
                    </div>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <td class="manage-column column-cb check-column">
                                    <input type="checkbox" id="lemovecata-select-all">
                                </td>
                                <th>标题</th>
                                <th>当前分类</th>
                                <th>作者</th>
                                <th>日期</th>
                            </tr>
                        </thead>
                        <tbody id="lemovecata-posts-list"></tbody>
                    </table>
                    <div class="tablenav bottom">
                        <div class="tablenav-pages" id="lemovecata-pagination"></div>
                    </div>
                </div>

                <!-- 目标分类选择 -->
                <div class="lemovecata-target">
                    <select name="target_category" class="postform" required>
                        <option value="">选择目标分类...</option>
                        <?php foreach ($categories as $category): ?>
                        <option value="<?php echo esc_attr($category->term_id); ?>">
                            <?php echo esc_html($category->name); ?> (<?php echo esc_html($category->count); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <label class="lemovecata-keep-original">
                        <input type="checkbox" name="keep_original" checked>
                        保留原有分类
                    </label>
                    <button type="submit" class="button button-primary" id="lemovecata-move">移动到选定分类</button>
                </div>
            </form>
        </div>
        <p><img width="150" height="150" src="<?php echo plugins_url('../assets/images/wechat.png', __FILE__); ?>" alt="扫码关注公众号" /></p>
        <!-- 进度指示器 -->
        <div id="lemovecata-progress" style="display: none;">
            <div class="progress-bar">
                <div class="progress-bar-fill"></div>
            </div>
            <div class="progress-text">处理中: <span class="progress-percentage">0%</span></div>
        </div>
    </div>
    <?php
}