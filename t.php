<?php
/**
 * 青简主题 - 微语（碎语）页面模板
 * 原主题只有 widget_twitter 小工具，没有页面模板，点「更多碎语」会 404
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

global $CACHE;
// 先于 header 定义，header 会用它判断当前不是文章页
// Emlog Pro 内核没有微语前端路由，$tws 通常不会被注入，这里自己查库
$tws = isset($tws) && is_array($tws) ? $tws : array();
if (empty($tws)) { $tws = tt_twitter_rows(50); }

include View::getView('header');
?>
<nav class="tt-breadcrumb" aria-label="面包屑">
    <a href="<?php echo tt_esc_url(BLOG_URL); ?>">首页</a>
    <span>/</span>微语
</nav>

<section class="tt-article tt-twitter-page">
    <header class="tt-article-header">
        <h1 class="tt-article-title">微语</h1>
        <p class="tt-page-sub">随手记下的只言片语</p>
    </header>

    <?php
    $tt_tw_shown = 0;
    if (!empty($tws)):
    ?>
        <ul class="tt-twitter-widget tt-twitter-timeline">
        <?php
        foreach ($tws as $value):
            $value = tt_twitter_row($value);
            if (!tt_twitter_can_view($value)) { continue; }
            $tt_tw_shown++;
            $uid = $value['uid'] > 0 ? $value['uid'] : 1;
            $u_name = tt_get_author_name($uid);
            if ($u_name === '') { $u_name = '站长'; }
            $u_avatar = tt_get_author_avatar($uid);
            $t_date = $value['date'];
            $t_content = $value['content'];
            $img_url = $value['img'] !== '' ? tt_fix_url($value['img']) : '';
        ?>
            <li class="tt-twitter-item">
                <div class="tt-twitter-head">
                    <?php if ($u_avatar !== ''): ?>
                        <img src="<?php echo tt_esc_url($u_avatar); ?>" alt="<?php echo tt_esc($u_name); ?>" class="tt-twitter-avatar" width="36" height="36" loading="lazy">
                    <?php else: ?>
                        <span class="tt-twitter-avatar tt-twitter-avatar-default"><?php echo tt_esc(tt_mb_substr($u_name, 0, 1)); ?></span>
                    <?php endif; ?>
                    <span class="tt-twitter-name"><?php echo tt_esc($u_name); ?></span>
                    <time class="tt-twitter-time" datetime="<?php echo $t_date > 0 ? date('c', $t_date) : ''; ?>"><?php echo tt_time_format($t_date); ?></time>
                </div>
                <div class="tt-twitter-content"><?php echo tt_text_html($t_content); ?></div>
                <?php if ($img_url !== ''): ?>
                    <div class="tt-twitter-img">
                        <a href="<?php echo tt_esc_url($img_url); ?>" target="_blank" rel="noopener">
                            <img src="<?php echo tt_esc_url($img_url); ?>" alt="碎语图片" loading="lazy" decoding="async">
                        </a>
                    </div>
                <?php endif; ?>
            </li>
        <?php
        endforeach;
        ?>
        </ul>
    <?php
    endif;
    if ($tt_tw_shown === 0):
    ?>
        <p class="tt-empty-tip">还没有发布微语</p>
    <?php endif; ?>

    <?php if (!empty($page_url)): ?>
        <nav class="tt-pagination" aria-label="分页"><?php echo $page_url; ?></nav>
    <?php endif; ?>
</section>

<?php include View::getView('footer'); ?>
