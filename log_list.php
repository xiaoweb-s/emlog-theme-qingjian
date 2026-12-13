<?php
/**
 * 青简主题 - 首页 / 列表页模板（v4：卡片结构对齐 test/index.html）
 *
 * 视觉结构（和 test 一致）：
 *   Hero 主视觉 → 区块标题「最新文章」+ 右侧「查看文章 ›」→ 一整张白卡，
 *   白卡内每篇文章是一行：左 160×105 缩略图 + 右（标题+分类徽章 / 摘要 / 元信息行），
 *   行与行之间 1px 淡线分隔。
 *
 * 卡片类型由 tt_card_data() 决定（text / horizontal / gallery / large），
 * 首页默认全部走 horizontal（test 的信息流就是「图左文右」），
 * 只有关闭封面时才退化成纯文字卡片——不在首页混排大图与图集，
 * 否则一屏里三种节奏互相抢镜。
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

// 批量预取本页所有文章的附件 / 分类 / 标签（3 次查询搞定，避免逐篇查询）
tt_prefetch_logs(isset($logs) ? $logs : array());

include View::getView('header');

$tt_has_filter = isset($sortid) || isset($tag) || isset($keyword) || isset($record) || isset($_GET['record']);

// 主题设置（后台「外观 → 模板 → 齿轮」）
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
<?php // Hero 只在首页出现：分类页/标签页/搜索结果页都有明确主题，再加主视觉是重复 ?>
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
/**
 * 【挂载点：index_loglist_top】
 *   Emlog 文档要求模板保留这四个挂载点（index_head / index_footer /
 *   index_loglist_top / log_related），否则依赖它们的插件会"启用成功但完全没效果"。
 *
 *   位置选在「区块标题之前」而不是标题与列表之间：
 *   公告条、活动横幅这类内容应该出现在整个内容区的最上方，
 *   夹在标题和第一条文章之间会把标题和正文割开。
 */
?>
<?php doAction('index_loglist_top'); ?>

<?php // 区块标题行：左边绿色竖条 + 标题，右边「查看文章 ›」，和 test 的 section-head 一致 ?>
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

        // 一次性取得缩略图（原来 type + thumb + images 要算两遍）
        $thumb = $tt_show_cover ? tt_get_thumb(isset($value['content']) ? $value['content'] : $content, $logid, $log_cover) : '';
        if ($tt_show_cover && $thumb === '') {
            // 每页轮换兜底图，避免相邻的无封面文章重复用图。
            $fallbacks = array('cover-desk.jpg', 'cover-leaves.jpg', 'cover-sea.jpg');
            $thumb = tt_asset('assets/' . $fallbacks[$tt_fallback_index % count($fallbacks)]);
            $tt_fallback_index++;
        }
        // 关闭封面时保留纯文字布局。
        $card_type = ($tt_show_cover && $thumb !== '') ? 'horizontal' : 'text';
    ?>
    <article class="tt-card tt-card-<?php echo tt_esc($card_type); ?>" data-href="<?php echo tt_esc_url($log_url); ?>">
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
