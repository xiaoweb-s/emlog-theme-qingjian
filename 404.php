<?php
/**
 * 青简主题 - 404 页面
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

include View::getView('header');

// 顺手给几条热门文章，别让访客空着手走
$tt_hot = function_exists('tt_hot_logs') ? tt_hot_logs(5) : array();
?>
<div class="tt-404">
    <div class="tt-404-code" aria-hidden="true">404</div>
    <h1 class="tt-404-title">页面走丢了</h1>
    <p class="tt-404-desc">你访问的页面不存在、已被删除，或链接输入有误。</p>

    <form class="tt-404-search" method="get" action="<?php echo tt_esc_url(BLOG_URL . 'index.php'); ?>" role="search">
        <input type="search" name="keyword" placeholder="搜一下想找的内容..." aria-label="搜索文章" required>
        <button type="submit">搜索</button>
    </form>

    <a class="tt-btn" href="<?php echo tt_esc_url(BLOG_URL); ?>">返回首页</a>

    <?php if (!empty($tt_hot)): ?>
    <div class="tt-404-hot">
        <h2 class="tt-404-hot-title">大家都在看</h2>
        <ul class="tt-hot-list">
            <?php foreach ($tt_hot as $i => $log): $rank = $i + 1; ?>
                <li>
                    <span class="tt-hot-num<?php echo $rank <= 3 ? ' top' : ''; ?>"><?php echo $rank; ?></span>
                    <a href="<?php echo tt_esc_url(Url::log($log['gid'])); ?>" class="tt-hot-title"><?php echo tt_esc($log['title']); ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>

<?php include View::getView('footer'); ?>
