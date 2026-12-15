<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

tt_view_count_boot();

include View::getView('header');

$tt_logid  = intval($logid);
$tt_title  = isset($log_title) ? (string)$log_title : '';
$tt_date   = isset($date) ? intval($date) : 0;
$tt_author = isset($author) ? $author : '';
$tt_views  = isset($views) ? intval($views) : 0;
$tt_comnum = isset($comnum) ? intval($comnum) : 0;
$tt_cover  = isset($log_cover) ? tt_fix_url($log_cover) : '';

$tt_author_name   = tt_get_author_name($tt_author);
$tt_author_avatar = tt_get_author_avatar($tt_author);

$tt_read = tt_reading_time(isset($log_content) ? $log_content : '');

$tt_desc_field = '';
foreach (array('log_description', 'log_des', 'description') as $tt_df) {
    if (isset($$tt_df)) {
        $tt_desc_field = (string)$$tt_df;
        break;
    }
}
$tt_lede = tt_lede(isset($log_content) ? $log_content : '', $tt_desc_field, 78);

$tt_show_cover    = tt_opt_on('tt_article_cover');
$tt_show_readtime = tt_opt_on('tt_article_readtime');
$tt_show_lede      = tt_opt_on('tt_article_lede');
$tt_show_related  = tt_opt_on('tt_article_related');
$tt_related_num   = tt_opt_int('tt_article_related_num', 1, 12);

if (isset($GLOBALS['views']) && is_numeric($GLOBALS['views'])) {
    $tt_views = intval($GLOBALS['views']);
}

$tt_sortid = 0;
$reg =& tt_registry();
if (isset($reg['sort'][$tt_logid])) {
    $tt_sortid = $reg['sort'][$tt_logid];
} else {
    $DB = tt_db();
    if ($DB) {
        $row = $DB->once_fetch_array("SELECT sortid FROM " . DB_PREFIX . "blog WHERE gid=" . $tt_logid);
        if ($row) { $tt_sortid = intval($row['sortid']); }
    }
}
$related_logs = $tt_show_related ? tt_related_logs($tt_logid, $tt_sortid, $tt_related_num) : array();
if (!empty($related_logs)) { tt_prefetch_logs($related_logs); }

?>
<div class="tt-article-layout">

    <?php ?>
    <?php $tt_toc_on = tt_opt_on('tt_article_toc'); ?>
    <?php if ($tt_toc_on): ?>
    <aside class="tt-widget tt-toc-panel" id="tt-toc" aria-label="文章目录" hidden>
        <div class="tt-toc-head">
            <div class="tt-toc-title">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h11M4 17h7"/></svg>
                文章目录
            </div>
            <button type="button" class="tt-toc-close" id="tt-toc-close" aria-label="关闭目录">✕</button>
        </div>
        <nav class="tt-toc-list" id="tt-toc-list"></nav>
    </aside>
    <?php endif; ?>

    <div class="tt-article-col">

<article class="tt-article" itemscope itemtype="https://schema.org/Article">
    <nav class="tt-breadcrumb" aria-label="面包屑">
        <a href="<?php echo tt_esc_url(BLOG_URL); ?>">首页</a>
        <span>/</span>
        <a href="<?php echo tt_esc_url(BLOG_URL); ?>#tt-feed-anchor">文章</a>
        <span>/</span>正文
    </nav>
    <header class="tt-article-header">
        <div class="tt-article-titlerow">
            <h1 class="tt-article-title" itemprop="headline"><?php echo tt_esc($tt_title); ?></h1>
            <?php editflg($tt_logid, $tt_author); ?>
        </div>

        <?php ?>
        <?php if ($tt_show_lede && $tt_lede !== ''): ?>
        <p class="tt-article-lede" itemprop="description"><?php echo tt_esc($tt_lede); ?></p>
        <?php endif; ?>

        <div class="tt-post-meta">
            <div class="tt-article-avatar">
                <?php if ($tt_author_avatar !== ''): ?>
                    <img src="<?php echo tt_esc_url($tt_author_avatar); ?>" alt="<?php echo tt_esc($tt_author_name); ?>" width="20" height="20" loading="lazy">
                <?php else: ?>
                    <span class="tt-avatar-fallback"><?php echo tt_esc(tt_mb_substr($tt_author_name, 0, 1)); ?></span>
                <?php endif; ?>
            </div>
            <div class="tt-post-meta-text">
                <div class="tt-post-meta-id">
                    <span class="tt-author-name" itemprop="author"><?php echo $tt_author_name !== '' ? tt_esc($tt_author_name) : '匿名'; ?></span>
                </div>
                <div class="tt-post-meta-sub">
                    <time datetime="<?php echo date('c', $tt_date); ?>" itemprop="datePublished"><?php echo date('Y-m-d H:i', $tt_date); ?></time>
                    <?php if ($tt_show_readtime): ?>
                    <span class="tt-dot" aria-hidden="true">·</span>
                    <span>约 <?php echo $tt_read['minutes']; ?> 分钟读完</span>
                    <?php endif; ?>
                    <span class="tt-dot" aria-hidden="true">·</span>
                    <span id="tt-meta-views">阅读 <?php echo $tt_views; ?></span>
                    <span class="tt-dot" aria-hidden="true">·</span>
                    <a class="tt-comments-link" href="#comments">评论 <?php echo $tt_comnum; ?></a>
                </div>
            </div>
        </div>
    </header>

    <?php if ($tt_cover !== '' && $tt_show_cover): ?>
    <figure class="tt-article-cover">
        <img src="<?php echo tt_esc_url($tt_cover); ?>" alt="<?php echo tt_esc($tt_title); ?>" itemprop="image" loading="eager" decoding="async">
    </figure>
    <?php endif; ?>

    <div class="tt-article-content" id="tt-article-content" itemprop="articleBody">
        <?php echo $log_content; ?>
    </div>

    <?php
          ?>
    <?php tt_license_block($tt_logid); ?>

    <footer class="tt-article-footer">
        <div class="tt-article-tags"><?php blog_tag($tt_logid); ?></div>

        <?php ?>
        <?php tt_article_actions($tt_logid, $tt_comnum); ?>

        <?php neighbor_log($neighborLog); ?>
    </footer>
</article>

<?php doAction('log_related', array('logid' => $tt_logid)); ?>

<?php if (!empty($related_logs)): ?>
<section class="tt-related" aria-labelledby="tt-related-title">
    <h3 class="tt-related-title" id="tt-related-title">相关推荐</h3>
    <div class="tt-related-list">
        <?php foreach ($related_logs as $rlog):
            $r_id  = intval($rlog['gid']);
            $r_url = Url::log($r_id);
            $r_cover = '';
            foreach (array('log_cover', 'cover', 'thumbnail') as $f) {
                if (!empty($rlog[$f])) { $r_cover = $rlog[$f]; break; }
            }
            $r_thumb = tt_get_thumb(isset($rlog['content']) ? $rlog['content'] : '', $r_id, $r_cover);
        ?>
        <a href="<?php echo tt_esc_url($r_url); ?>" class="tt-related-item">
            <?php if ($r_thumb !== ''): ?>
                <img src="<?php echo tt_esc_url($r_thumb); ?>" alt="" loading="lazy" decoding="async">
            <?php else: ?>
                <span class="tt-related-nothumb">无图</span>
            <?php endif; ?>
            <div class="tt-related-info">
                <h4><?php echo tt_esc($rlog['title']); ?></h4>
                <div class="tt-related-meta"><?php echo tt_time_format($rlog['date']); ?></div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="tt-comments" id="comments" aria-labelledby="tt-comments-title">
    <h3 class="tt-comments-title" id="tt-comments-title">网友评论（<?php echo $tt_comnum; ?>）</h3>
    <?php blog_comments_post($tt_logid, $ckname, $ckmail, $ckurl, $verifyCode, $allow_remark); ?>
    <div class="tt-comment-list"><?php blog_comments($comments, $tt_comnum); ?></div>
    <?php  ?>
</section>

    </div><!-- /.tt-article-col -->
    <?php $tt_sidebar_rendered = true; include View::getView('side'); ?>
</div><!-- /.tt-article-layout -->
<?php include View::getView('footer');
