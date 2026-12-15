<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

tt_prefetch_logs(isset($logs) ? $logs : array());

include View::getView('header');

$tt_has_filter = isset($sortid) || isset($tag) || isset($keyword) || isset($record) || isset($_GET['record']);

$tt_show_cover   = tt_opt_on('tt_home_cover');
$tt_show_excerpt = tt_opt_on('tt_home_excerpt');
$tt_show_meta    = tt_opt_on('tt_home_meta');
$tt_excerpt_len  = tt_opt_int('tt_home_excerpt_len', 20, 500);
$tt_section_name = '最新文章';
if (isset($keyword))     { $tt_section_name = '搜索结果'; }
elseif (isset($tag))     { $tt_section_name = '标签：' . $tag; }
elseif (isset($record) || isset($_GET['record'])) { $tt_section_name = '文章归档'; }
elseif (isset($sortid))  { $tt_section_name = isset($sortName) ? $sortName : '分类文章'; }
?>
<?php ?>
<?php if (!$tt_has_filter) { tt_hero_block(); } ?>

<?php if ($tt_has_filter): ?>
<nav class="tt-breadcrumb" aria-label="面包屑">
    <a href="<?php echo tt_esc_url(BLOG_URL); ?>">首页</a>
    <span>/</span>
    <?php if (isset($keyword)): ?>搜索：<?php echo tt_esc($keyword); ?>
    <?php elseif (isset($tag)): ?>标签：<?php echo tt_esc($tag); ?>
    <?php elseif (isset($sortid)): ?><?php echo isset($sortName) ? tt_esc($sortName) : '分类'; ?><?php endif; ?>
</nav>
<?php endif; ?>

<?php

?>
<?php doAction('index_loglist_top'); ?>

<?php ?>
<div class="tt-section-head">
    <div class="tt-section-title"><?php echo tt_esc($tt_section_name); ?></div>
    <?php if (!$tt_has_filter && !empty($logs)): ?>
        <a class="tt-section-more" href="<?php $tt_first = reset($logs); echo tt_esc_url(!empty($tt_first['log_url']) ? $tt_first['log_url'] : Url::log($tt_first['logid'])); ?>">查看文章&nbsp;›</a>
    <?php elseif ($tt_has_filter): ?>
        <a class="tt-section-more" href="<?php echo tt_esc_url(BLOG_URL); ?>">返回首页&nbsp;›</a>
    <?php endif; ?>
</div>

<div class="tt-feed" id="tt-feed-anchor">
<?php if (!empty($logs)): ?>
    <?php $tt_fallback_index = 0; ?>
    <?php $tt_card_index = 0; ?>
    <?php foreach ($logs as $value):
        $logid      = intval($value['logid']);
        $log_url    = isset($value['log_url']) ? $value['log_url'] : Url::log($logid);
        $title      = tt_esc($value['log_title']);
        $log_cover  = isset($value['log_cover']) ? $value['log_cover'] : '';
        $content    = isset($value['log_description']) ? $value['log_description'] : '';
        $excerpt    = $tt_show_excerpt ? tt_excerpt($content, $tt_excerpt_len) : '';
        if ($tt_show_excerpt && $excerpt === '') { $excerpt = '点击查看全文…'; }
        $date       = isset($value['date']) ? $value['date'] : 0;
        $author     = isset($value['author']) ? $value['author'] : '';
        $views      = isset($value['views']) ? intval($value['views']) : 0;
        $comnum     = isset($value['comnum']) ? intval($value['comnum']) : 0;
        $top        = isset($value['top']) ? $value['top'] : 'n';

        $thumb = $tt_show_cover ? tt_get_thumb(isset($value['content']) ? $value['content'] : $content, $logid, $log_cover) : '';
        if ($tt_show_cover && $thumb === '') {

            $fallbacks = array('cover-desk.jpg', 'cover-leaves.jpg', 'cover-sea.jpg');
            $thumb = tt_asset('assets/' . $fallbacks[$tt_fallback_index % count($fallbacks)]);
            $tt_fallback_index++;
        }

        $card_type = ($tt_show_cover && $thumb !== '') ? 'horizontal' : 'text';

        $tt_i = $tt_card_index % 8;
        $tt_card_index++;
    ?>
    <article class="tt-card tt-card-<?php echo tt_esc($card_type); ?>" style="--tt-i:<?php echo $tt_i; ?>" data-href="<?php echo tt_esc_url($log_url); ?>">
        <?php if ($card_type === 'horizontal'): ?>
            <a class="tt-card-thumb" href="<?php echo tt_esc_url($log_url); ?>" tabindex="-1" aria-hidden="true">
                <img src="<?php echo tt_esc_url($thumb); ?>" alt="" loading="lazy" decoding="async">
            </a>
            <div class="tt-card-body">
                <h2 class="tt-card-title"><a href="<?php echo tt_esc_url($log_url); ?>"><?php topflg($top); ?><?php echo $title; ?></a><?php tt_card_badge($logid); ?><?php editflg($logid, $author); ?></h2>
                <?php if ($tt_show_excerpt): ?><p class="tt-card-excerpt"><?php echo tt_esc($excerpt); ?></p><?php endif; ?>
                <?php if ($tt_show_meta) { tt_card_meta($logid, $author, $views, $comnum, $date); } ?>
            </div>
        <?php else: ?>
            <h2 class="tt-card-title"><a href="<?php echo tt_esc_url($log_url); ?>"><?php topflg($top); ?><?php echo $title; ?></a><?php tt_card_badge($logid); ?><?php editflg($logid, $author); ?></h2>
            <?php if ($tt_show_excerpt): ?><p class="tt-card-excerpt"><?php echo tt_esc($excerpt); ?></p><?php endif; ?>
            <?php if ($tt_show_meta) { tt_card_meta($logid, $author, $views, $comnum, $date); } ?>
        <?php endif; ?>
    </article>
    <?php endforeach; ?>
<?php else: ?>
    <div class="tt-empty">
        <p class="tt-empty-title">暂无相关文章</p>
        <p class="tt-empty-sub">换个关键词试试，或回到首页看看其他内容</p>
        <a class="tt-btn" href="<?php echo tt_esc_url(BLOG_URL); ?>">返回首页</a>
    </div>
<?php endif; ?>
</div>

<?php if (!empty($page_url)): ?>
<nav class="tt-pagination" aria-label="分页"><?php echo $page_url; ?></nav>
<?php endif; ?>

<?php include View::getView('footer'); ?>
