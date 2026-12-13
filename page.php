<?php
if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

// 独立页面采用单栏，跳过页脚的侧栏兜底。
$tt_sidebar_rendered = true;
include View::getView('header');
?>
<article class="tt-article tt-article-plain">
    <?php /* id 不能省：目录和进度条都靠它定位正文 */ ?>
    <div class="tt-article-content" id="tt-article-content" itemprop="articleBody"><?php echo $log_content; ?></div>
</article>

<?php include View::getView('footer'); ?>
