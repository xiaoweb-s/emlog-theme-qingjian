<?php

if (defined('TT_FOOTER_LOADED')) { return; }
define('TT_FOOTER_LOADED', true);

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

global $CACHE;

$tt_sta = is_object($CACHE) ? tt_cache('sta') : array();
if (!is_array($tt_sta)) { $tt_sta = array(); }
$tt_stat = array();
if (!empty($tt_sta['lognum']))   { $tt_stat['文章'] = intval($tt_sta['lognum']); }
if (!empty($tt_sta['comnum']))   { $tt_stat['评论'] = intval($tt_sta['comnum']); }
if (!empty($tt_sta['note_num'])) { $tt_stat['微语'] = intval($tt_sta['note_num']); }

$tt_site_name = '';
if (isset($blogname) && $blogname !== '') {
    $tt_site_name = (string)$blogname;
} elseif (class_exists('Option')) {
    $tt_site_name = (string)Option::get('blogname');
}

$tt_logo_img = function_exists('tt_opt') ? trim((string)tt_opt('tt_logo_img')) : '';
$tt_foot_nav = array();

$tt_sorts = tt_cache('sort');
if (is_array($tt_sorts)) {
    $n = 0;
    foreach ($tt_sorts as $s) {
        if (empty($s['sid']) || !empty($s['pid'])) { continue; }
        if ($n >= 6) { break; }
        $tt_foot_nav[] = array(
            'name' => isset($s['sortname']) ? $s['sortname'] : '',
            'url'  => Url::sort($s['sid']),
        );
        $n++;
    }
}

$tt_foot_deny = array('登录', '注册', '后台', '管理', '管理后台', '关于', '关于本站', '关于我');

$tt_foot_deny_kw = array('about', 'login', 'register', 'signin', 'admin');

$tt_foot_show = function_exists('tt_opt') ? trim((string)tt_opt('tt_foot_nav_show')) : '';
$tt_foot_allow = array();
if ($tt_foot_show !== '') {
    foreach (preg_split('/[,，\s]+/u', $tt_foot_show) as $token) {
        $token = trim($token);
        if ($token !== '') { $tt_foot_allow[] = $token; }
    }
}

$tt_foot_nav_ok = function ($name) use ($tt_foot_allow, $tt_foot_deny, $tt_foot_deny_kw) {
    $name = trim((string)$name);
    if ($name === '') { return false; }
    if (!empty($tt_foot_allow)) {
        return in_array($name, $tt_foot_allow, true);
    }
    if (in_array($name, $tt_foot_deny, true)) { return false; }
    $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    foreach ($tt_foot_deny_kw as $kw) {
        if ($kw !== '' && strpos($lower, $kw) !== false) { return false; }
    }
    return true;
};

$tt_navis = tt_cache('navi');
if (is_array($tt_navis)) {
    $n = 0;
    foreach ($tt_navis as $nav) {
        if ($n >= 4) { break; }

        if (!empty($nav['pid'])) { continue; }
        $name = isset($nav['naviname']) ? $nav['naviname'] : '';
        $url  = isset($nav['url']) ? $nav['url'] : '';
        if ($name === '' || $url === '') { continue; }
        if (!$tt_foot_nav_ok($name)) { continue; }
        $safe = tt_safe_url($url);
        if ($safe === '') { continue; }
        $tt_foot_nav[] = array('name' => $name, 'url' => $safe);
        $n++;
    }
}

$tt_seen = array();
$tt_nav_final = array();
foreach ($tt_foot_nav as $item) {
    $key = $item['name'] . '|' . $item['url'];
    if (isset($tt_seen[$key])) { continue; }
    $tt_seen[$key] = true;
    $tt_nav_final[] = $item;
}
$tt_foot_nav = $tt_nav_final;
?>
    </div><!-- /.tt-content -->
    <?php if (empty($tt_sidebar_rendered)) { include View::getView('side'); } ?>
</main>

<?php ?>
<button type="button" class="tt-toc-toggle" id="tt-toc-toggle" aria-label="打开文章目录" aria-controls="tt-toc" aria-expanded="false" hidden>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
        <path d="M4 7h16M4 12h11M4 17h7"/>
    </svg>
</button>

<button type="button" class="tt-backtop" id="tt-backtop" aria-label="回到顶部" aria-hidden="true">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <polyline points="18 15 12 9 6 15"/>
    </svg>
</button>

<footer class="tt-footer">
    <div class="tt-footer-inner">
        <div class="tt-footer-top">
            <div class="tt-footer-brand">
                <a class="tt-footer-logo" href="<?php echo tt_esc_url(BLOG_URL); ?>">
                    <?php if (!empty($tt_logo_img)): ?>
                        <img class="tt-logo-img" src="<?php echo tt_esc_url($tt_logo_img); ?>" alt="<?php echo tt_esc($tt_site_name); ?>">
                    <?php else: ?>
                        <?php ?>
                        <span class="tt-footer-mark" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 32 32" fill="none">
                                <path d="M9 10h14v3.2h-5.2V23h-3.6V13.2H9V10z" fill="currentColor"/>
                            </svg>
                        </span>
                    <?php endif; ?>
                    <span class="tt-footer-name"><?php echo tt_esc($tt_site_name); ?></span>
                </a>
                <?php

                ?>
                <div class="tt-footer-meta">
                    <span>&copy; <?php echo date('Y'); ?></span>
                    <?php if (!empty($icp)): ?>
                                                <?php ?>
                        <span class="tt-footer-sep" aria-hidden="true">·</span>
                        <a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer"><?php echo tt_esc($icp); ?></a>
                    <?php endif; ?>
                    <?php if (!empty($footer_info)): ?>
                                                <span class="tt-footer-sep" aria-hidden="true">·</span>
                                                <span><?php echo tt_esc($footer_info); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($tt_foot_nav)): ?>
            <nav class="tt-footer-nav" aria-label="页脚导航">
                <?php foreach ($tt_foot_nav as $item): ?>
                    <a href="<?php echo tt_esc_url($item['url']); ?>"><?php echo tt_esc($item['name']); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
        </div>

        <?php if (!empty($tt_stat)): ?>
            <div class="tt-footer-stat">
                <?php foreach ($tt_stat as $k => $v): ?>
                    <span class="tt-stat-chip"><b><?php echo intval($v); ?></b><?php echo tt_esc($k); ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php

        $tt_credit_hosts = array('blog.zjcmxx.cn', 'www.blog.zjcmxx.cn');
        $tt_credit_host  = '';
        if (!empty($_SERVER['HTTP_HOST'])) {
            $tt_credit_host = strtolower(preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']));
        }

        if ($tt_credit_host === '' && defined('BLOG_URL')) {
            $tt_credit_host = strtolower((string)parse_url(BLOG_URL, PHP_URL_HOST));
        }

        if ($tt_credit_host !== '' && in_array($tt_credit_host, $tt_credit_hosts, true)) {
            $tt_credit_html = '';
        } else {
            $tt_credit_html = tt_credit_render();
            if ($tt_credit_html === false) { $tt_credit_html = ''; }
        }
        ?>
        <?php echo $tt_credit_html;  ?>
    </div>
    <?php doAction('index_footer'); ?>
</footer>

<div class="tt-toast" id="tt-toast" role="status" aria-live="polite"></div>

<script src="<?php echo tt_esc_url(tt_asset('tt-app.js')); ?>" defer></script>
<script src="<?php echo tt_esc_url(tt_asset('tt-protect.js')); ?>" defer></script>
</body>
</html>
