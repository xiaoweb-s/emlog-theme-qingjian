<?php
if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

$tt_sidebar_rendered = true;
include View::getView('header');
?>
<article class="tt-article tt-article-plain">
    <?php  ?>
    <div class="tt-article-content" id="tt-article-content" itemprop="articleBody"><?php echo $log_content; ?></div>
</article>

<?php include View::getView('footer'); ?>
