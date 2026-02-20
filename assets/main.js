/**
 * ShareaPattern Favorites - 前端交互逻辑
 * 核心技术：原生 Fetch API + 事件委托 + 乐观 UI 更新
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. 使用事件委托 (Event Delegation)
    // 资深设计师笔记：对于瀑布流动态加载的内容，将监听器挂在 document 上比挂在每个按钮上更节省内存。
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.save-btn');
        if (!btn) return;

        e.preventDefault();

        // 2. 权限预判
        if (sp_fav_obj.is_logged_in === "0") {
            // 跳转至您之前设计的注册引导页
            window.location.href = '/signup/';
            return;
        }

        // 3. 频率限制 (Throttling)
        if (btn.getAttribute('data-loading') === 'true') return;

        const postId = btn.getAttribute('data-id');
        const isSaved = btn.classList.contains('is-saved');

        // 4. 乐观 UI 更新 (Optimistic Update)
        // 在请求发送前立即改变样式，给用户“瞬时”反馈
        btn.setAttribute('data-loading', 'true');
        toggleButtonStyle(btn, !isSaved);

        try {
            // 5. 使用 Fetch API 替代 jQuery.ajax
            const response = await fetch(`${sp_fav_obj.rest_url}sharea/v1/favorite`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': sp_fav_obj.nonce
                },
                body: JSON.stringify({ post_id: postId })
            });

            const data = await response.json();

            if (!data.success) {
                // 如果后端失败，静默回滚 UI
                toggleButtonStyle(btn, isSaved);
            }
        } catch (error) {
            // 网络故障时回滚
            toggleButtonStyle(btn, isSaved);
            console.error('Fav Error:', error);
        } finally {
            btn.removeAttribute('data-loading');
        }
    });

    /**
     * UI 样式切换函数
     * 完美适配您的 Tailwind 蓝色按钮方案
     */
    function toggleButtonStyle(btn, shouldBeSaved) {
        if (shouldBeSaved) {
            // 已收藏状态：添加黑色背景，移除蓝色背景
            btn.classList.add('is-saved', 'bg-gray-900');
            btn.classList.remove('bg-[#007AFF]', 'bg-blue-600'); // 额外确保移除所有蓝色变体
            btn.innerHTML = 'Saved';
        } else {
            // 未收藏状态：彻底移除深色背景（包括 PHP 渲染的 bg-gray-900 和 JS 渲染的 bg-black）
            btn.classList.remove('is-saved', 'bg-gray-900', 'bg-black');
            btn.classList.add('bg-[#007AFF]');
            btn.innerHTML = 'Save';
        }
    }
});
