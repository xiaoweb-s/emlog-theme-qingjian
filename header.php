<?php
/**
 * Template Name: 青简
 * Version: 1.0
 * Description: 面向个人博客的阅读型主题，莫兰迪绿纸感留白，含深色模式、主题设置、楼中楼评论
 * Author: 肖
 * Author Url: https://github.com/xiaoweb-s
 * Template Url: https://github.com/xiaoweb-s/emlog-theme-qingjian
 *
 * —— 以上几行是给后台「外观 → 模板」读的元信息 ——
 * Emlog 的 Template_Model::getTemplates() 会用正则从 header.php 里抓
 * Template Name / Version / Description / Author / Author Url / Template Url，
 * 抓不到就只显示目录名。改主题名或作者只改这里就行。
 *
 * 青简主题 - 头部模板（v4：视觉体系换成 test/index.html）
 *
 * 加载顺序说明：
 *   Emlog 内核会自动加载 header/footer，模板里再 include 一次就会重复。
 *   这里用常量守卫保证「无论内核加不加载，header 只输出一次」。
 */
if (defined('TT_HEADER_LOADED')) { return; }
define('TT_HEADER_LOADED', true);

if (!defined('EMLOG_ROOT')) { exit('error!'); }

// 兜底：若内核先于模板加载了 header，此时 module.php 可能还没引入，tt_esc() 会未定义
if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

// 模板系统调用文件（阅读量防刷等钩子）。不在 init.php 的自动加载链上时，
// 手动补一次；已加载过就靠常量守卫生效，不会重复注册。
if (!function_exists('tt_view_flush') && is_file(TEMPLATE_PATH . 'plugins.php')) {
    include_once TEMPLATE_PATH . 'plugins.php';
}

// 评论自动翻译（tt_trans_* 一组函数）。只在启用该功能时加载，
// 免得没开翻译的站点白白多 include 一个文件。
if (tt_opt_on('tt_trans_on') && is_file(TEMPLATE_PATH . 'trans.php')) {
    include_once TEMPLATE_PATH . 'trans.php';
}

// 只声明 $CACHE：它是 Emlog 的真全局对象。
// 下面这些变量（$blogname / $site_title / $sortid / $keyword / $navibar ...）是内核
// 在「模板作用域」内直接注入的，不是全局变量。一旦在这里写 global，就会把它们
// 重新绑定到全局同名变量（空值），导致标题、站名、导航高亮、面包屑全部丢失。
global $CACHE;

// ---------- 站点基础信息 ----------
$tt_blogname = !empty($blogname) ? (string)$blogname : (string)Option::get('blogname');
$tt_title    = !empty($site_title) ? (string)$site_title : (!empty($log_title) ? (string)$log_title : $tt_blogname);
$tt_desc     = isset($site_description) ? (string)$site_description : '';
$tt_keys     = isset($site_key) ? (string)$site_key : '';

// ---------- 导航数据：只读缓存，不再探测数据库表 ----------
$nav_data = array();
if (isset($navibar) && is_array($navibar) && !empty($navibar)) {
    $nav_data = $navibar;
} else {
    $nav_cache = tt_cache('navi');
    if (!empty($nav_cache) && is_array($nav_cache)) { $nav_data = $nav_cache; }
}

// ---------- 分类 ----------
$sorts = tt_cache('sort');
if (!is_array($sorts)) { $sorts = array(); }

// ---------- 当前页面类型（用于导航高亮 / 布局） ----------
/**
 * 【为什么不能只看 $pid】
 *   Emlog 的文章页和独立页面都会把 $logid 传下来（页面 28 时 $logid=28），
 *   原先靠「独立页面一定有 $pid」来区分，但实测 page.php 渲染时 $pid 并不一定注入
 *   （Emlog 各版本行为不一致，走伪静态 /about 时尤其飘），于是：
 *     · 关于页被当成文章页 → 导航里「文章」被错误高亮，和「关于」同时亮；
 *     · <main> 挂上 tt-has-article-layout，套了文章三栏布局。
 *
 * 【现在的判定：变量优先 + 路径兜底】
 *   1) 变量：$pid 或 $pageid 有值 → 独立页面；$tws → 微语。
 *   2) 路径：拿 REQUEST_URI 判断。Emlog 的伪静态里，
 *        /about          → 独立页面
 *        /?post=28       → 文章页（但 /about 走路由时通常已改写）
 *        /index.php?post= → 同理
 *      兜底规则是「命中任何已知独立页面路径就不算文章」，
 *      已知页面路径从数据库取一次（有缓存），不额外加查询成本。
 *   3) 两者都判不出来时，保守按文章处理（文章页是多数场景）。
 */
/**
 * 取一份「独立页面的 URL 路径」集合，用于判定当前请求是不是页面。
 * 结果按请求缓存（static），一页只查一次；查不到就返回空数组，退回变量判断。
 */
$tt_page_paths = array();
if (isset($GLOBALS['TT_PAGE_PATHS_OVERRIDE']) && is_array($GLOBALS['TT_PAGE_PATHS_OVERRIDE'])) {
    // 仅测试用注入点
    $tt_page_paths = $GLOBALS['TT_PAGE_PATHS_OVERRIDE'];
} elseif (function_exists('tt_page_path_index')) {
    $tt_page_paths = tt_page_path_index();
}

$tt_cur_path_raw = strtok(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/', '?');
$tt_cur_path_raw = '/' . trim((string)$tt_cur_path_raw, '/');
/**
 * 判断当前路径是否等于某个独立页面的路径。
 * 只做「等值 + 一级前缀」两种比较，不做模糊匹配：
 * 模糊匹配会让 /about-us 误判成 /about。
 */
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
// 文章页：有 logid 且不是独立页面、不是微语列表
$tt_is_article = !$tt_is_page && !$tt_is_note && isset($logid) && intval($logid) > 0;
/**
 * 【兜底：?post=NN 访问独立页面】
 *   Emlog 用 ?post=28 访问一个页面时，REQUEST_URI 就是 /?post=28，
 *   路径里看不出它是页面还是文章，只能回数据库确认这个 gid 的 type 是不是 'page'。
 *   结果同样 static 缓存，一次请求最多查一次。
 */
if (!$tt_is_page && isset($logid) && intval($logid) > 0 && function_exists('tt_is_page_id')) {
    if (tt_is_page_id(intval($logid))) {
        $tt_is_page = true;
        $tt_is_home = false;
        $tt_is_article = false;
    }
}

$tt_body_class = $tt_is_article ? 'tt-page-article' : ($tt_is_home ? 'tt-page-home' : ($tt_is_page ? 'tt-page-page' : 'tt-page-inner'));

// ---------- 主题设置 ----------
$tt_theme_mode = tt_opt('tt_theme_mode');
if (!in_array($tt_theme_mode, array('auto', 'light', 'dark'), true)) { $tt_theme_mode = 'auto'; }
$tt_logo_img   = trim((string)tt_opt('tt_logo_img'));
$tt_brand_css  = tt_brand_css();

// ---------- 站点图标（favicon） ----------
// Emlog Pro 2.6.31+ 后台「系统 → 设置 → 站点图标」把值存在 options 表的 favicon 键，
// Option::get('favicon') 内部已做 getFileUrl() 转成绝对地址，未设置时返回 ''。
// 老版本内核 / 主题设置里的同名项用 _g('favicon') 兜底。
$tt_favicon = '';
if (class_exists('Option')) {
    $tt_favicon = trim((string)Option::get('favicon'));
}
if ($tt_favicon === '' && function_exists('_g')) {
    $tt_fav_g = _g('favicon');
    if (is_string($tt_fav_g)) { $tt_favicon = trim($tt_fav_g); }
}
// 再兜底：本主题「外观 → 浏览器标签图标」里上传的图标
if ($tt_favicon === '') {
    $tt_favicon = trim((string)tt_opt('tt_favicon_img'));
}
$tt_favicon = tt_safe_url($tt_favicon);
// 浏览器对 favicon 的缓存非常顽固，附带一个由地址算出的版本号，
// 这样后台换了图标后无需手动清缓存就能生效。
$tt_favicon_src   = '';
$tt_favicon_apple = '';
if ($tt_favicon !== '') {
    $tt_favicon_src = $tt_favicon . (strpos($tt_favicon, '?') === false ? '?' : '&') . 'v=' . substr(md5($tt_favicon), 0, 8);
    // apple-touch-icon 只认位图，.ico 给了也没用
    if (preg_match('/\.(png|jpe?g|webp)(\?.*)?$/i', $tt_favicon)) {
        $tt_favicon_apple = $tt_favicon_src;
    }
}

// ---------- 深色模式：首屏内联脚本，避免闪白 ----------
// 优先级：访客手动选择（localStorage）> 后台设定的默认模式 > 系统偏好
// 后台选 auto 时不写 data-theme，交给 CSS 的 prefers-color-scheme
$tt_theme_init = "(function(){try{var t=localStorage.getItem('tt-theme');"
    . "if(t!=='dark'&&t!=='light'){t=" . json_encode($tt_theme_mode === 'auto' ? '' : $tt_theme_mode) . ";}"
    . "if(t==='dark'||t==='light'){document.documentElement.setAttribute('data-theme',t);}}catch(e){}})();";

// ---------- 导航项图标（内联 SVG，不引图标库） ----------
// 首页固定「房子」，分类统一「文件夹」，自定义导航按名称猜一个，猜不出来就不给图标。
$tt_ico = array(
    'home'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/></svg>',
    'folder'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
    // 文章：一页带折角的纸 + 两行字，一眼能和「文件夹」区分开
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
// 构建桌面与手机共用的导航项。
$tt_cur_uri  = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/';
$tt_cur_path = strtok($tt_cur_uri, '?');
$tt_norm = function ($p) {
    $p = '/' . trim((string)$p, '/');
    return $p === '/' ? '/' : $p;
};

$tt_nav_items = array();

// 1) 分类（一级 + 二级都平铺出来，与旧版行为一致）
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

// 2) 自定义导航
foreach ($nav_data as $nav) {
    $name = isset($nav['naviname']) ? $nav['naviname'] : (isset($nav['navname']) ? $nav['navname'] : '');
    $url  = isset($nav['navurl'])  ? $nav['navurl']  : (isset($nav['url']) ? $nav['url'] : '');
    if ($name === '' || $url === '') { continue; }
    // 后台删不掉的「登录」导航项，前端兜底隐藏
    if ($name === '登录') { continue; }

    $safe_url = tt_safe_url($url);
    if ($safe_url === '') { continue; }

    /**
     * 【高亮判定：三段，任何一段命中即点亮】
     *   1) 路径比对：导航地址能解析出「非根路径」时，和当前路径规范化后比。
     *      覆盖伪静态（/about、/links）与独立页面。
     *   2) 页面 ID 比对：导航地址是 ?post=28 这种查询串时，取出 28 和当前
     *      独立页面 ID 精确比对。比「URI 里含子串」可靠得多——后者在文章页上
     *      会误命中，导致「文章」和「关于」同时亮。
     *   3) 「文章」这一条由 $tt_is_article 自己管，不参与上面两条。
     *
     * 【为什么不用 strpos 匹配 URI】
     *   文章页 /?post=27 里也含 '?post='，规则太松会误命中；
     *   反过来在 ?post=28 时又因为「非根路径才点亮」被规则 1 挡掉。
     */
    $tt_nav_path = $safe_url;
    if (preg_match('#^https?://#i', $tt_nav_path)) {
        $tt_parsed = parse_url($tt_nav_path);
        $tt_nav_path = isset($tt_parsed['path']) ? $tt_parsed['path'] : '/';
    }
    $tt_nav_path = '/' . ltrim($tt_nav_path, './');

    $is_active = false;

    // 1) 路径比对：只认非根路径，避免空地址 / '#' / '/' 与首页撞车
    if ($tt_norm($tt_nav_path) !== '/') {
        $is_active = ($tt_norm($tt_cur_path) === $tt_norm($tt_nav_path));
    }

    // 2) 页面 ID 比对：?post=NN 这类导航，拿 NN 与当前页面 ID 比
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
/**
 * 页头
 *
 * v4 结构对齐 test/index.html：
 *   左：2×2 彩色方块 logo + 站名
 *   中：导航（首页 / 分类 / 自定义导航），当前项底部一条 2px 品牌色短线
 *   右：胶囊搜索框 + 圆形主题切换 + 圆角「登录 / 管理后台」
 *   ≤760px：导航与搜索框收起，右上角换成「搜索」和「菜单」两个圆形按钮
 *          （菜单展开成下拉列表，搜索展开成一条独立面板）
 */
?>
<header class="tt-header">
    <div class="tt-header-inner">
        <a href="<?php echo tt_esc_url(BLOG_URL); ?>" class="tt-logo" aria-label="<?php echo tt_esc($tt_blogname); ?> 首页">
            <?php if ($tt_logo_img !== ''): ?>
                <img class="tt-logo-img" src="<?php echo tt_esc_url($tt_logo_img); ?>" alt="<?php echo tt_esc($tt_blogname); ?>" height="27">
                <span class="tt-logo-name"><?php echo tt_esc($tt_blogname); ?></span>
            <?php else: ?>
                <?php // 带图 logo 时不再右侧补站名：图片本身通常已含文字 ?>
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

    <?php // 手机端搜索面板：页头搜索框在 ≤760px 隐藏，点右上角放大镜展开 ?>
    <div class="tt-search-panel" id="tt-search-panel" hidden>
        <form class="tt-search-panel-form" method="get" action="<?php echo tt_esc_url(BLOG_URL . 'index.php'); ?>" role="search">
            <input type="search" name="keyword" placeholder="搜索文章…" aria-label="搜索文章" value="<?php echo isset($keyword) ? tt_esc($keyword) : ''; ?>">
            <button type="submit">搜索</button>
        </form>
    </div>

</header>

<main class="tt-main<?php echo $tt_is_article ? ' tt-has-article-layout' : ''; ?>" id="tt-main">
    <div class="tt-content" id="tt-content">
