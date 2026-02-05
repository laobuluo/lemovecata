jQuery(document).ready(function($) {
    let currentPage = 1;
    let isLoading = false;
    let useAjax = true; // 默认使用 AJAX

    // 检测浏览器是否支持所需的 AJAX 功能
    function checkAjaxSupport() {
        return (
            'XMLHttpRequest' in window &&
            'JSON' in window &&
            'Promise' in window
        );
    }

    // 初始化表单显示
    function initForms() {
        useAjax = checkAjaxSupport();
        if (useAjax) {
            $('#lemovecata-ajax-form').show();
            $('#lemovecata-form').hide();
        } else {
            $('#lemovecata-ajax-form').hide();
            $('#lemovecata-form').show();
        }
    }

    // 加载文章列表
    function loadPosts() {
        if (isLoading) return;
        isLoading = true;

        const search = $('input[name="search"]').val();
        const category = $('select[name="category"]').val();
        
        $('.lemovecata-loading').show();
        $('#lemovecata-posts-list').empty();
        $('#lemovecata-pagination').empty();

        $.ajax({
            url: lemovecataAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'lemovecata_get_posts',
                _ajax_nonce: lemovecataAdmin.nonce,
                search: search,
                category: category,
                page: currentPage,
                per_page: 20
            },
            success: function(response) {
                if (response.success && response.data) {
                    const posts = response.data.posts;
                    const totalPages = response.data.total_pages;
                    const totalPosts = response.data.total_posts;

                    if (posts.length === 0) {
                        $('#lemovecata-posts-list').html(
                            '<tr><td colspan="5" class="no-items">没有找到文章</td></tr>'
                        );
                        return;
                    }

                    // 渲染文章列表
                    posts.forEach(function(post) {
                        const row = `
                            <tr>
                                <th scope="row" class="check-column">
                                    <input type="checkbox" name="posts[]" value="${post.ID}" />
                                </th>
                                <td>${post.post_title}</td>
                                <td>${post.categories.join(', ')}</td>
                                <td>${post.post_author}</td>
                                <td>${post.post_date}</td>
                            </tr>
                        `;
                        $('#lemovecata-posts-list').append(row);
                    });

                    // 渲染分页
                    if (totalPages > 1) {
                        let pagination = '<div class="tablenav-pages">';
                        
                        // 添加总数信息
                        pagination += `<span class="displaying-num">${totalPosts} 个项目</span>`;

                        // 上一页按钮
                        if (currentPage > 1) {
                            pagination += `
                                <a class="prev-page button" href="#" data-page="${currentPage - 1}">
                                    <span>‹</span>
                                </a>`;
                        }

                        // 页码按钮
                        for (let i = 1; i <= totalPages; i++) {
                            if (
                                i === 1 || // 第一页
                                i === totalPages || // 最后一页
                                (i >= currentPage - 2 && i <= currentPage + 2) // 当前页附近的页码
                            ) {
                                pagination += `
                                    <span class="page-numbers${i === currentPage ? ' current' : ''}" 
                                          data-page="${i}">${i}</span>
                                `;
                            } else if (
                                i === currentPage - 3 || 
                                i === currentPage + 3
                            ) {
                                pagination += '<span class="page-numbers dots">...</span>';
                            }
                        }

                        // 下一页按钮
                        if (currentPage < totalPages) {
                            pagination += `
                                <a class="next-page button" href="#" data-page="${currentPage + 1}">
                                    <span>›</span>
                                </a>`;
                        }

                        pagination += '</div>';
                        $('#lemovecata-pagination').html(pagination);
                    }
                } else {
                    alert(response.data?.message || '加载文章列表失败');
                }
            },
            error: function() {
                alert('加载文章列表失败');
            },
            complete: function() {
                isLoading = false;
                $('.lemovecata-loading').hide();
                updateMoveButtonState();
            }
        });
    }

    // 搜索按钮点击事件
    $('#lemovecata-search').on('click', function() {
        currentPage = 1;
        loadPosts();
    });

    // 搜索框回车事件
    $('input[name="search"]').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            currentPage = 1;
            loadPosts();
        }
    });

    // 分类选择变化事件
    $('select[name="category"]').on('change', function() {
        currentPage = 1;
        loadPosts();
    });

    // 分页点击事件
    $(document).on('click', '.page-numbers', function() {
        currentPage = parseInt($(this).data('page'));
        loadPosts();
    });

    // 全选/取消全选
    $('.lemovecata-container').on('change', '#lemovecata-select-all', function() {
        const checked = $(this).prop('checked');
        const form = $(this).closest('form');
        form.find('input[name="posts[]"]').prop('checked', checked);
        updateMoveButtonState();
    });

    // 更新移动按钮状态
    function updateMoveButtonState() {
        const form = useAjax ? $('#lemovecata-ajax-form') : $('#lemovecata-form');
        const postsSelected = form.find('input[name="posts[]"]:checked').length > 0;
        const categorySelected = form.find('select[name="target_category"]').val();
        form.find('#lemovecata-move').prop('disabled', !(postsSelected && categorySelected));
    }

    // 监听文章选择变化
    $('.lemovecata-container').on('change', 'input[name="posts[]"]', updateMoveButtonState);

    // 监听目标分类选择变化
    $('.lemovecata-container').on('change', 'select[name="target_category"]', updateMoveButtonState);

    // AJAX 表单提交
    $('#lemovecata-ajax-form').on('submit', function(e) {
        e.preventDefault();

        const form = $(this);
        const selectedPosts = form.find('input[name="posts[]"]:checked');
        if (selectedPosts.length === 0) {
            alert('请选择要移动的文章');
            return false;
        }

        const targetCategory = form.find('select[name="target_category"]').val();
        if (!targetCategory) {
            alert('请选择目标分类');
            return false;
        }

        if (!confirm(lemovecataAdmin.confirmMessage)) {
            return false;
        }

        // 显示进度条
        $('#lemovecata-progress').show();
        $('.progress-bar-fill').css('width', '0%');
        $('.progress-percentage').text('0%');

        // 收集选中的文章ID
        const postIds = selectedPosts.map(function() {
            return $(this).val();
        }).get();

        // 获取是否保留原有分类的选项
        const keepOriginal = form.find('input[name="keep_original"]').prop('checked');

        // 发送AJAX请求
        $.ajax({
            url: lemovecataAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'lemovecata_move_posts',
                _ajax_nonce: lemovecataAdmin.nonce,
                posts: postIds,
                target_category: targetCategory,
                keep_original: keepOriginal
            },
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                    // 重新加载文章列表
                    loadPosts();
                } else {
                    alert(response.data.message || '移动文章失败');
                }
            },
            error: function() {
                alert('移动文章失败');
            },
            complete: function() {
                $('#lemovecata-progress').hide();
                // 重置进度条
                $('.progress-bar-fill').css('width', '0%');
                $('.progress-percentage').text('0%');
            }
        });

        return false;
    });

    // 传统表单提交
    $('#lemovecata-form').on('submit', function(e) {
        const form = $(this);
        const selectedPosts = form.find('input[name="posts[]"]:checked');
        if (selectedPosts.length === 0) {
            e.preventDefault();
            alert('请选择要移动的文章');
            return false;
        }

        const targetCategory = form.find('select[name="target_category"]').val();
        if (!targetCategory) {
            e.preventDefault();
            alert('请选择目标分类');
            return false;
        }

        if (!confirm(lemovecataAdmin.confirmMessage)) {
            e.preventDefault();
            return false;
        }

        return true;
    });

    // 初始化
    initForms();
    loadPosts();
});