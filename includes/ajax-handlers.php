<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// 获取文章列表 (AJAX)
function lemovecata_get_posts_handler() {
    try {
        check_ajax_referer('lemovecata_get_posts');

        // 获取并验证分页参数
        $page = isset($_POST['page']) ? absint($_POST['page']) : 1;
        $per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 20;
        
        // 限制每页最大文章数，防止请求过大
        $per_page = min($per_page, 50);
        
        $search = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $category = isset($_POST['category']) ? (int)$_POST['category'] : 0;

        $args = [
            'post_type' => 'post',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'date',
            'order' => 'DESC',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            // 只获取需要的字段，提升性能
            'fields' => 'ids',
            // 不查询文章内容和摘要，提升性能
            'no_found_rows' => false
        ];

        // 添加搜索条件
        if (!empty($search)) {
            $args['s'] = $search;
        }

        // 添加分类筛选
        if (!empty($category)) {
            $args['cat'] = $category;
        }

        // 执行查询
        $query = new WP_Query($args);
        $posts = [];

        // 获取文章总数
        $total_posts = $query->found_posts;
        $total_pages = ceil($total_posts / $per_page);

        if ($query->have_posts()) {
            foreach ($query->posts as $post_id) {
                // 获取文章基本信息
                $post = get_post($post_id);
                
                // 获取分类信息
                $post_categories = get_the_category($post_id);
                $category_names = array_map(function($cat) {
                    return $cat->name;
                }, $post_categories);

                $posts[] = [
                    'ID' => $post_id,
                    'post_title' => get_the_title($post_id),
                    'categories' => $category_names,
                    'post_author' => get_the_author_meta('display_name', $post->post_author),
                    'post_date' => get_the_date('', $post_id)
                ];
            }
        }

        wp_reset_postdata();

        // 返回分页信息和文章数据
        wp_send_json_success([
            'posts' => $posts,
            'total_pages' => $total_pages,
            'total_posts' => $total_posts,
            'current_page' => $page,
            'per_page' => $per_page
        ]);

    } catch (Exception $e) {
        wp_send_json_error([
            'message' => $e->getMessage()
        ]);
    }

    wp_die();
}
add_action('wp_ajax_lemovecata_get_posts', 'lemovecata_get_posts_handler');

// 移动文章分类 (AJAX)
function lemovecata_move_posts_ajax_handler() {
    try {
        check_ajax_referer('lemovecata_get_posts');

        if (!current_user_can('edit_posts')) {
            throw new Exception(__('您没有足够的权限执行此操作。', 'lemovecata'));
        }

        $result = lemovecata_move_posts_process();
        
        if (is_wp_error($result)) {
            throw new Exception($result->get_error_message());
        }

        wp_send_json_success([
            'message' => sprintf(
                __('成功移动 %d 篇文章，跳过 %d 篇（已在目标分类中）。', 'lemovecata'),
                $result['success_count'],
                $result['skipped_count']
            )
        ]);

    } catch (Exception $e) {
        wp_send_json_error([
            'message' => $e->getMessage()
        ]);
    }

    wp_die();
}
add_action('wp_ajax_lemovecata_move_posts', 'lemovecata_move_posts_ajax_handler');

// 移动文章分类 (表单提交)
function lemovecata_move_posts_form_handler() {
    try {
        if (!isset($_POST['lemovecata_nonce']) || !wp_verify_nonce($_POST['lemovecata_nonce'], 'lemovecata_move_posts')) {
            wp_die(__('安全验证失败', 'lemovecata'));
        }

        if (!current_user_can('edit_posts')) {
            wp_die(__('您没有足够的权限执行此操作。', 'lemovecata'));
        }

        $result = lemovecata_move_posts_process();
        
        if (is_wp_error($result)) {
            wp_redirect(add_query_arg(
                [
                    'page' => 'lemovecata',
                    'message' => 'error',
                    'detail' => urlencode($result->get_error_message())
                ],
                admin_url('admin.php')
            ));
            exit;
        }

        wp_redirect(add_query_arg(
            [
                'page' => 'lemovecata',
                'message' => 'success',
                'detail' => urlencode(sprintf(
                    __('成功移动 %d 篇文章，跳过 %d 篇（已在目标分类中）。', 'lemovecata'),
                    $result['success_count'],
                    $result['skipped_count']
                ))
            ],
            admin_url('admin.php')
        ));
        exit;

    } catch (Exception $e) {
        wp_redirect(add_query_arg(
            [
                'page' => 'lemovecata',
                'message' => 'error',
                'detail' => urlencode($e->getMessage())
            ],
            admin_url('admin.php')
        ));
        exit;
    }
}
add_action('admin_post_lemovecata_move_posts', 'lemovecata_move_posts_form_handler');

// 处理移动文章的核心逻辑
function lemovecata_move_posts_process() {
    $posts = isset($_POST['posts']) ? array_map('intval', $_POST['posts']) : [];
    $target_category = isset($_POST['target_category']) ? (int)$_POST['target_category'] : 0;
    $keep_original = isset($_POST['keep_original']) ? filter_var($_POST['keep_original'], FILTER_VALIDATE_BOOLEAN) : true;

    if (empty($posts)) {
        return new WP_Error('no_posts', __('请选择要移动的文章。', 'lemovecata'));
    }

    if (empty($target_category)) {
        return new WP_Error('no_category', __('请选择目标分类。', 'lemovecata'));
    }

    global $wpdb;
    $success_count = 0;
    $skipped_count = 0;

    // 开始事务
    $wpdb->query('START TRANSACTION');

    try {
        // 获取目标分类信息
        $term = get_term($target_category, 'category');
        if (is_wp_error($term)) {
            throw new Exception(__('无效的目标分类。', 'lemovecata'));
        }

        foreach ($posts as $post_id) {
            // 获取当前文章的所有分类
            $current_categories = wp_get_post_categories($post_id);
            
            // 如果文章已经在目标分类中且是唯一分类，跳过
            if ($current_categories === [$target_category]) {
                $skipped_count++;
                continue;
            }

            if ($keep_original) {
                // 如果保留原有分类，则在原有分类基础上添加新分类
                if (!in_array($target_category, $current_categories)) {
                    $new_categories = array_merge($current_categories, [$target_category]);
                    $result = wp_set_post_categories($post_id, $new_categories);
                    if ($result !== false) {
                        $success_count++;
                    }
                } else {
                    $skipped_count++;
                }
            } else {
                // 不保留原有分类，直接替换为新分类
                $result = wp_set_post_categories($post_id, [$target_category], false);
                if ($result !== false) {
                    $success_count++;
                }
            }

            // 清理缓存
            clean_post_cache($post_id);
        }

        // 提交事务
        $wpdb->query('COMMIT');

        return [
            'success_count' => $success_count,
            'skipped_count' => $skipped_count
        ];

    } catch (Exception $e) {
        $wpdb->query('ROLLBACK');
        error_log('LeMoveCATA Error: ' . $e->getMessage());
        return new WP_Error('move_failed', $e->getMessage());
    }
}