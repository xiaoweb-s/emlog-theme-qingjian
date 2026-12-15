<?php
/**
 * Template Name: 青简
 * Version: 1.0
 * Description: 面向个人博客的阅读型主题，莫兰迪绿纸感留白，含深色模式、主题设置、楼中楼评论
 * Author: 肖
 * Author Url: https://github.com/xiaoweb-s/emlog-theme-qingjian
 * Template Url: https://github.com/xiaoweb-s/emlog-theme-qingjian
 */

if (defined('TT_HEADER_LOADED')) { return; }
define('TT_HEADER_LOADED', true);

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

if (!function_exists('tt_view_flush') && is_file(TEMPLATE_PATH . 'plugins.php')) {
    include_once TEMPLATE_PATH . 'plugins.php';
}

if (tt_opt_on('tt_trans_on') && is_file(TEMPLATE_PATH . 'trans.php')) {
    include_once TEMPLATE_PATH . 'trans.php';
}

global $CACHE;

$tt_blogname = !empty($blogname) ? (string)$blogname : (string)Option::get('blogname');
$tt_title    = !empty($site_title) ? (string)$site_title : (!empty($log_title) ? (string)$log_title : $tt_blogname);
$tt_desc     = isset($site_description) ? (string)$site_description : '';
$tt_keys     = isset($site_key) ? (string)$site_key : '';

$nav_data = array();
if (isset($navibar) && is_array($navibar) && !empty($navibar)) {
    $nav_data = $navibar;
} else {
    $nav_cache = tt_cache('navi');
    if (!empty($nav_cache) && is_array($nav_cache)) { $nav_data = $nav_cache; }
}

$sorts = tt_cache('sort');
if (!is_array($sorts)) { $sorts = array(); }

$tt_page_paths = array();
if (isset($GLOBALS['TT_PAGE_PATHS_OVERRIDE']) && is_array($GLOBALS['TT_PAGE_PATHS_OVERRIDE'])) {

    $tt_page_paths = $GLOBALS['TT_PAGE_PATHS_OVERRIDE'];
} elseif (function_exists('tt_page_path_index')) {
    $tt_page_paths = tt_page_path_index();
}

$tt_cur_path_raw = strtok(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/', '?');
$tt_cur_path_raw = '/' . trim((string)$tt_cur_path_raw, '/');

$tt_path_is_page = false;
if (!empty($tt_page_paths) && is_array($tt_page_paths)) {
    foreach ($tt_page_paths as $tt_pp) {
        if ($tt_pp === '' || $tt_pp === '/') { continue; }
        if ($tt_cur_path_raw === $tt_pp || $tt_cur_path_raw === $tt_pp . '.html') {
            $tt_path_is_page = true;
            break;
        }
    }
}

$tt_is_page    = (isset($pid) && intval($pid) > 0)
              || (isset($pageid) && intval($pageid) > 0)
              || $tt_path_is_page;
$tt_is_note    = isset($tws);
$tt_is_home    = !$tt_is_page && !$tt_is_note && empty($logid) && !isset($sortid) && !isset($tag) && !isset($keyword) && !isset($record) && !isset($_GET['record']);

$tt_is_article = !$tt_is_page && !$tt_is_note && isset($logid) && intval($logid) > 0;

if (!$tt_is_page && isset($logid) && intval($logid) > 0 && function_exists('tt_is_page_id')) {
    if (tt_is_page_id(intval($logid))) {
        $tt_is_page = true;
        $tt_is_home = false;
        $tt_is_article = false;
    }
}

$tt_body_class = $tt_is_article ? 'tt-page-article' : ($tt_is_home ? 'tt-page-home' : ($tt_is_page ? 'tt-page-page' : 'tt-page-inner'));

$tt_theme_mode = tt_opt('tt_theme_mode');
if (!in_array($tt_theme_mode, array('auto', 'light', 'dark'), true)) { $tt_theme_mode = 'auto'; }
$tt_logo_img   = trim((string)tt_opt('tt_logo_img'));
$tt_brand_css  = tt_brand_css();

$tt_favicon = '';
if (class_exists('Option')) {
    $tt_favicon = trim((string)Option::get('favicon'));
}
if ($tt_favicon === '' && function_exists('_g')) {
    $tt_fav_g = _g('favicon');
    if (is_string($tt_fav_g)) { $tt_favicon = trim($tt_fav_g); }
}

if ($tt_favicon === '') {
    $tt_favicon = trim((string)tt_opt('tt_favicon_img'));
}
$tt_favicon = tt_safe_url($tt_favicon);

$tt_favicon_src   = '';
$tt_favicon_apple = '';
if ($tt_favicon !== '') {
    $tt_favicon_src = $tt_favicon . (strpos($tt_favicon, '?') === false ? '?' : '&') . 'v=' . substr(md5($tt_favicon), 0, 8);

    if (preg_match('/\.(png|jpe?g|webp)(\?.*)?$/i', $tt_favicon)) {
        $tt_favicon_apple = $tt_favicon_src;
    }
}

$tt_theme_init = "(function(){try{var t=localStorage.getItem('tt-theme');"
    . "if(t!=='dark'&&t!=='light'){t=" . json_encode($tt_theme_mode === 'auto' ? '' : $tt_theme_mode) . ";}"
    . "if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}})();";

$tt_ico = array(
    'home'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>',
    'folder'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',

    'doc'     => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/></svg>',
    'tag'     => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.6 13.4 12 22l-9-9V4h9z"/><circle cx="8" cy="8" r="1.4"/></svg>',
    'archive' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="4" rx="1"/><path d="M5 8v12h14V8"/><path d="M10 12h4"/></svg>',
    'user'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>',
    'link'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1.5-1.5"/></svg>',
);
$tt_guess_ico = function ($name) use ($tt_ico) {
    $n = strtolower((string)$name);
    if (preg_match('/归档|存档|时间线|archive/u', $n)) { return $tt_ico['archive']; }
    if (preg_match('/标签|tag/u', $n))     { return $tt_ico['tag']; }
    if (preg_match('/关于|作者|about|me/u', $n)) { return $tt_ico['user']; }
    if (preg_match('/友链|链接|link/u', $n)) { return $tt_ico['link']; }
    if (preg_match('/文章|日志|归档|post|article|blog/u', $n)) { return $tt_ico['doc']; }
    return '';
};

$tt_cur_uri  = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
$tt_cur_path = strtok($tt_cur_uri, '?');
$tt_norm = function ($p) {
    $p = '/' . trim((string)$p, '/');
    return $p === '/' ? '/' : $p;
};

$tt_nav_items = array();

foreach ($sorts as $sort) {
    if (empty($sort['sid'])) { continue; }
    $sid = intval($sort['sid']);
    $tt_nav_items[] = array(
        'url'    => tt_safe_url(Url::sort($sid)),
        'name'   => isset($sort['sortname']) ? (string)$sort['sortname'] : '',
        'icon'   => $tt_ico['folder'],
        'active' => isset($sortid) && intval($sortid) === $sid,
    );
}

foreach ($nav_data as $nav) {
    $name = isset($nav['naviname']) ? $nav['naviname'] : (isset($nav['navname']) ? $nav['navname'] : '');
    $url  = isset($nav['navurl'])  ? $nav['navurl']  : (isset($nav['url']) ? $nav['url'] : '');
    if ($name === '' || $url === '') { continue; }

    if ($name === '登录') { continue; }

    $safe_url = tt_safe_url($url);
    if ($safe_url === '') { continue; }

    $tt_nav_path = $safe_url;
    if (preg_match('#^https?://#i', $tt_nav_path)) {
        $tt_parsed = parse_url($tt_nav_path);
        $tt_nav_path = isset($tt_parsed['path']) ? $tt_parsed['path'] : '/';
    }
    $tt_nav_path = '/' . ltrim($tt_nav_path, './');

    $is_active = false;

    if ($tt_norm($tt_nav_path) !== '/') {
        $is_active = ($tt_norm($tt_cur_path) === $tt_norm($tt_nav_path));
    }

    if (!$is_active && $tt_is_page) {
        $tt_nav_q = trim((string)$url);
        if (preg_match('/[?&](?:post|page)=(\d+)/i', $tt_nav_q, $tt_qm)) {
            $tt_nav_pid = intval($tt_qm[1]);
            $tt_cur_pid = isset($logid) ? intval($logid) : 0;
            if ($tt_cur_pid <= 0 && isset($pid))    { $tt_cur_pid = intval($pid); }
            if ($tt_cur_pid <= 0 && isset($pageid)) { $tt_cur_pid = intval($pageid); }
            if ($tt_nav_pid > 0 && $tt_nav_pid === $tt_cur_pid) {
                $is_active = true;
            }
        }
    }

    $tt_nav_items[] = array(
        'url'    => $safe_url,
        'name'   => (string)$name,
        'icon'   => $tt_guess_ico($name),
        'active' => $is_active,
    );
}

$tt_is_login = defined('ISLOGIN') && ISLOGIN;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#f6f7f4" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#14161a" media="(prefers-color-scheme: dark)">
<?php if ($tt_keys !== ''): ?>
<meta name="keywords" content="<?php echo tt_esc($tt_keys); ?>">
<?php endif; ?>
<?php if ($tt_desc !== ''): ?>
<meta name="description" content="<?php echo tt_esc($tt_desc); ?>">
<?php endif; ?>
<meta property="og:site_name" content="<?php echo tt_esc($tt_blogname); ?>">
<meta property="og:type" content="<?php echo $tt_is_article ? 'article' : 'website'; ?>">
<meta property="og:title" content="<?php echo tt_esc($tt_title); ?>">
<?php if ($tt_desc !== ''): ?>
<meta property="og:description" content="<?php echo tt_esc($tt_desc); ?>">
<?php endif; ?>
<title><?php echo tt_esc($tt_title); ?></title>
<?php if ($tt_favicon_src !== ''): ?>
<link rel="icon" href="<?php echo tt_esc_url($tt_favicon_src); ?>">
<link rel="shortcut icon" href="<?php echo tt_esc_url($tt_favicon_src); ?>">
<?php endif; ?>
<?php if ($tt_favicon_apple !== ''): ?>
<link rel="apple-touch-icon" href="<?php echo tt_esc_url($tt_favicon_apple); ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?php echo tt_esc_url(tt_asset('style.css')); ?>">
<?php if ($tt_brand_css !== ''): ?>
<style><?php echo $tt_brand_css; ?></style>
<?php endif; ?>
<script><?php echo $tt_theme_init; ?></script>
<?php tt_tpl_config(); ?>
<?php doAction('index_head'); ?>
</head>
<body class="<?php echo tt_esc($tt_body_class); ?>" data-site-name="<?php echo tt_esc($tt_blogname); ?>" data-site-url="<?php echo tt_esc_url(BLOG_URL); ?>">
<a class="tt-skip-link" href="#tt-main">跳到主要内容</a>
<?php tt_reading_progress(); ?>

<?php

?>
<header class="tt-header">
    <div class="tt-header-inner">
        <a href="<?php echo tt_esc_url(BLOG_URL); ?>" class="tt-logo" aria-label="<?php echo tt_esc($tt_blogname); ?> 首页">
            <?php if ($tt_logo_img !== ''): ?>
                <img class="tt-logo-img" src="<?php echo tt_esc_url($tt_logo_img); ?>" alt="<?php echo tt_esc($tt_blogname); ?>" height="27">
                <span class="tt-logo-name"><?php echo tt_esc($tt_blogname); ?></span>
            <?php else: ?>
                <?php ?>
                <span class="tt-logo-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                <span class="tt-logo-name"><?php echo tt_esc($tt_blogname); ?></span>
            <?php endif; ?>
        </a>

        <nav class="tt-nav" id="tt-site-nav" aria-label="主导航">
            <a class="tt-nav-account" href="<?php echo tt_esc_url(BLOG_URL . 'admin/'); ?>"><?php echo $tt_is_login ? '管理后台' : '登录'; ?></a>
            <a href="<?php echo tt_esc_url(BLOG_URL); ?>" class="<?php echo $tt_is_home ? 'active' : ''; ?>"<?php echo $tt_is_home ? ' aria-current="page"' : ''; ?>><span class="tt-nav-ico" aria-hidden="true"><?php echo $tt_ico['home']; ?></span>首页</a>
            <a href="<?php echo tt_esc_url(BLOG_URL); ?>#tt-feed-anchor" class="<?php echo $tt_is_article ? 'active' : ''; ?>"<?php echo $tt_is_article ? ' aria-current="page"' : ''; ?>><span class="tt-nav-ico" aria-hidden="true"><?php echo $tt_ico['doc']; ?></span>文章</a>
            <?php foreach ($tt_nav_items as $tt_item): ?>
                <a href="<?php echo tt_esc($tt_item['url']); ?>" class="<?php echo $tt_item['active'] ? 'active' : ''; ?>"<?php echo $tt_item['active'] ? ' aria-current="page"' : ''; ?>><?php if ($tt_item['icon'] !== ''): ?><span class="tt-nav-ico" aria-hidden="true"><?php echo $tt_item['icon']; ?></span><?php endif; ?><?php echo tt_esc($tt_item['name']); ?></a>
            <?php endforeach; ?>
        </nav>

        <form class="tt-search" method="get" action="<?php echo tt_esc_url(BLOG_URL . 'index.php'); ?>" role="search">
            <input type="search" name="keyword" placeholder="搜索文章…" aria-label="搜索文章" value="<?php echo isset($keyword) ? tt_esc($keyword) : ''; ?>">
            <button type="submit" aria-label="搜索">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
            </button>
        </form>

        <div class="tt-user">
            <button type="button" class="tt-icon-btn tt-search-toggle" id="tt-search-toggle" aria-label="搜索文章" title="搜索文章" aria-expanded="false" aria-controls="tt-search-panel">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8" /><line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
            </button>
            <button type="button" class="tt-icon-btn" id="tt-theme-toggle" aria-label="切换深色/浅色模式" title="切换深色/浅色模式">
                <svg class="tt-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
                </svg>
                <svg class="tt-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
            </button>
            <?php if ($tt_is_login): ?>
                <a href="<?php echo tt_esc_url(BLOG_URL . 'admin/'); ?>" class="tt-user-btn">管理后台</a>
            <?php else: ?>
                <a href="<?php echo tt_esc_url(BLOG_URL . 'admin/'); ?>" class="tt-user-btn tt-user-login">登录</a>
            <?php endif; ?>
            <button type="button" class="tt-icon-btn tt-menu-toggle" id="tt-menu-toggle" aria-label="打开导航菜单" aria-expanded="false" aria-controls="tt-site-nav">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>
        </div>
    </div>

    <?php ?>
    <div class="tt-search-panel" id="tt-search-panel" hidden>
        <form class="tt-search-panel-form" method="get" action="<?php echo tt_esc_url(BLOG_URL . 'index.php'); ?>" role="search">
            <input type="search" name="keyword" placeholder="搜索文章…" aria-label="搜索文章" value="<?php echo isset($keyword) ? tt_esc($keyword) : ''; ?>">
            <button type="submit">搜索</button>
        </form>
    </div>

</header>

<main class="tt-main<?php echo $tt_is_article ? ' tt-has-article-layout' : ''; ?>" id="tt-main">
    <div class="tt-content" id="tt-content">
