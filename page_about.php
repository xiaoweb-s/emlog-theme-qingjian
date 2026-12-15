<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }
require_once View::getView('module');

include View::getView('header');

$tt_about_logid = isset($logid) ? intval($logid) : 0;
$tt_about_title = isset($log_title) && $log_title !== '' ? $log_title : '关于本站';
$tt_about_date  = isset($date) && intval($date) > 0 ? intval($date) : time();

$tt_sta = array();
if (class_exists('Cache') && method_exists('Cache', 'getInstance')) {
    try {
        $CACHE = Cache::getInstance();
        if ($CACHE && method_exists($CACHE, 'readCache')) {
            $sta = $CACHE->readCache('sta');
            if (is_array($sta)) { $tt_sta = $sta; }
        }
    } catch (Throwable $e) {
        $tt_sta = array();
    }
}
$tt_lognum  = isset($tt_sta['lognum']) ? intval($tt_sta['lognum']) : 0;
$tt_comnum  = isset($tt_sta['comnum']) ? intval($tt_sta['comnum']) : 0;

$tt_recent = array();
$tt_DB = tt_db();
if ($tt_DB) {
    $exclude = $tt_about_logid > 0 ? ' AND gid != ' . $tt_about_logid : '';
    $sql = "SELECT gid, title, date, alias FROM " . DB_PREFIX . "blog"
         . " WHERE hide='n' AND checked='y' AND type='blog'" . $exclude
         . " ORDER BY date DESC LIMIT 6";
    $res = $tt_DB->query($sql, true);
    if ($res && !is_bool($res)) {
        while ($row = $tt_DB->fetch_array($res)) {
            if (!is_array($row) || empty($row['gid'])) { continue; }
            $gid = intval($row['gid']);
            $url = '';
            if (class_exists('Url') && method_exists('Url', 'log')) {
                $url = (string)Url::log($gid);
            }
            if ($url === '') { $url = (defined('BLOG_URL') ? BLOG_URL : '/') . '?post=' . $gid; }
            $tt_recent[] = array(
                'gid'   => $gid,
                'title' => isset($row['title']) ? (string)$row['title'] : '',
                'date'  => isset($row['date']) ? intval($row['date']) : 0,
                'url'   => $url,
            );
        }
    }
}
?>

<style>

.about-inner{
  
  max-width: 100%;
  min-width: 0;
  color: var(--tt-text-2);
  font-family: inherit;
  line-height: 1.8;
}


.about-inner .ai-body,
.about-inner > p{
  max-width: 46em;
}


.about-inner .ai-title{
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0 0 12px;
  font-size: 20px;
  font-weight: 700;
  color: var(--tt-text);
  letter-spacing: .01em;
}
.about-inner .ai-title::before{
  content: "";
  flex: 0 0 auto;
  width: 4px;
  height: 18px;
  border-radius: 2px;
  background: var(--tt-brand);
}


.about-inner .ai-meta{
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 8px;
  margin: 0 0 24px;
  color: var(--tt-text-4);
  font-size: 13px;
}
.about-inner .ai-meta .ai-dot{
  color: var(--tt-border);
  font-size: 10px;
}


.about-inner .ai-cover{
  margin: 0 0 24px;
  border-radius: 15px;
  overflow: hidden;
  background: var(--tt-brand-soft);
  line-height: 0;
}
.about-inner .ai-cover svg{
  display: block;
  width: 100%;
  height: auto;
  max-height: 260px;
}


.about-inner p{
  margin: 16px 0;
  color: var(--tt-text-2);
  font-size: 15px;
  line-height: 1.85;
}


.about-inner .ai-lead{
  font-size: 17px;
  color: var(--tt-text);
}


.about-inner .ai-link{
  color: var(--tt-brand-ink, #476d4c);
  text-decoration: none;
  border-bottom: 1px solid var(--tt-brand-soft, #edf4eb);
  transition: border-color .2s cubic-bezier(.4,0,.2,1), color .2s cubic-bezier(.4,0,.2,1);
}
.about-inner .ai-link:hover{
  border-bottom-color: var(--tt-brand-ink, #476d4c);
}
.about-inner .ai-link:focus-visible{
  outline: 2px solid var(--tt-brand-ink, #476d4c);
  outline-offset: 3px;
  border-radius: 2px;
}


.about-inner .ai-recent{
  margin-top: 24px;
  padding-top: 16px;
  border-top: 1px solid var(--tt-border);
}


.about-inner .ai-recent-head{
  margin-bottom: 12px;
  color: var(--tt-text-4);
  font-size: 13px;
  letter-spacing: .04em;
}


.about-inner .ai-recent-item{
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  padding: 9px 10px;
  margin: 0 -10px;
  border-radius: 8px;
  color: var(--tt-text-2);
  text-decoration: none;
  transition: background-color .2s cubic-bezier(.4,0,.2,1), color .2s cubic-bezier(.4,0,.2,1);
}
.about-inner .ai-recent-item:hover{
  background: var(--tt-brand-soft-2, #f1f4ed);
  color: var(--tt-brand-ink, #476d4c);
}
.about-inner .ai-recent-item:focus-visible{
  outline: 2px solid var(--tt-brand-ink, #476d4c);
  outline-offset: 2px;
}


.about-inner .ai-recent-title{
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 15px;
}


.about-inner .ai-recent-date{
  flex: 0 0 auto;
  color: var(--tt-text-4);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
}


@media (max-width: 640px){
  .about-inner .ai-cover svg{ max-height: 180px; }
  .about-inner .ai-lead{ font-size: 15px; }
}


:root[data-theme="dark"] .about-inner .ai-cover{ background: #26302a; }
</style>

<article class="tt-article tt-article-plain">
    <div class="tt-article-content" id="tt-article-content" itemprop="articleBody">

        <div class="about-inner">

            <div class="ai-title"><?php echo tt_esc($tt_about_title); ?></div>

            <div class="ai-meta">
                <span><?php echo date('Y-m-d', $tt_about_date); ?></span>
                <?php if ($tt_lognum > 0): ?>
                    <span class="ai-dot">·</span>
                    <span><?php echo $tt_lognum; ?> 篇文章</span>
                <?php endif; ?>
                <?php if ($tt_comnum > 0): ?>
                    <span class="ai-dot">·</span>
                    <span><?php echo $tt_comnum; ?> 条评论</span>
                <?php endif; ?>
            </div>

            <div class="ai-cover">
                <svg viewBox="0 0 900 260" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
                    <rect width="900" height="260" fill="#edf4eb"/>
                    <path d="M0 168 L150 96 L290 153 L440 84 L610 161 L750 108 L900 157 V260 H0 Z" fill="#cfe0ca"/>
                    <path d="M0 202 L180 145 L350 193 L530 137 L710 198 L900 161 V260 H0 Z" fill="#a8c49f" opacity=".6"/>
                    <circle cx="726" cy="62" r="26" fill="#f6edcf" opacity=".82"/>
                </svg>
            </div>

            <?php

            ?>
            <div class="ai-body"><?php echo isset($log_content) ? $log_content : ''; ?></div>

            <?php if (!empty($tt_recent)): ?>
            <div class="ai-recent">
                <div class="ai-recent-head">最近写的</div>
                <?php foreach ($tt_recent as $tt_item): ?>
                    <a class="ai-recent-item" href="<?php echo tt_esc_url($tt_item['url']); ?>"
                       title="<?php echo tt_esc($tt_item['title']); ?>">
                        <span class="ai-recent-title"><?php echo tt_esc($tt_item['title']); ?></span>
                        <span class="ai-recent-date"><?php echo $tt_item['date'] > 0 ? date('m-d', $tt_item['date']) : ''; ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        </div>

    </div>
</article>

<?php include View::getView('footer'); ?>
