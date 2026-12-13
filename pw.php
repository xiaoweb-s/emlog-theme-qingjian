<?php
/**
 * 青简主题 - 加密文章输入密码页
 *
 * 内置调用：Log_Model::authPassword() 校验失败时
 *   if (view::isTplExist('pw')) { include view::getView('pw'); }
 * 此刻处在 Log_Controller::displayContent() 的作用域内，可直接用：
 *   $logid / $log_title / $log_cover / $author / $date / $password（密文）
 *
 * 注意：本文件输出的是**完整 HTML 文档**（不是片段），
 * 因为内核是在 header 都还没 include 的时候就把这里 include 进来并结束请求的。
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }

// 本文件在最早期被 include，模板 module 可能还没加载
if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

$tt_pw_logid  = isset($logid) ? intval($logid) : 0;
$tt_pw_title  = isset($log_title) ? (string)$log_title : '';
$tt_pw_author = isset($author) ? $author : '';
$tt_pw_date   = isset($date) ? intval($date) : 0;

// 站点信息：pw.php 是最早执行的，内核注入的 $blogname 可能还没到，兜底读 Option
$tt_pw_site = '';
if (isset($blogname) && $blogname !== '') {
    $tt_pw_site = (string)$blogname;
} elseif (class_exists('Option')) {
    $tt_pw_site = (string)Option::get('blogname');
}

/**
 * 加密文章的密码页主色。
 * 【兜底值必须是主题的真实默认色】
 *   原来写的是 '#f04142'——上一版的红色。这个文件在内核注入主题设置之前就执行，
 *   tt_opt() 读不到时会落到这个兜底上，于是密码页永远是红色，
 *   和站内其他地方（莫兰迪绿）完全两套观感。
 *   改成与 module.php tt_defaults() 里 tt_brand_color 一致的值。
 */
$tt_pw_brand = '#668b68';
if (function_exists('tt_opt')) {
    $tt_pw_b = trim((string)tt_opt('tt_brand_color'));
    if (preg_match('/^#[0-9a-fA-F]{3,6}$/', $tt_pw_b)) { $tt_pw_brand = $tt_pw_b; }
}

$tt_pw_author_name = function_exists('tt_get_author_name') ? tt_get_author_name($tt_pw_author) : '';
$tt_pw_favicon = '';
if (class_exists('Option')) { $tt_pw_favicon = trim((string)Option::get('favicon')); }
if ($tt_pw_favicon === '' && function_exists('tt_opt')) { $tt_pw_favicon = trim((string)tt_opt('tt_favicon_img')); }
$tt_pw_favicon = function_exists('tt_safe_url') ? tt_safe_url($tt_pw_favicon) : $tt_pw_favicon;

// 提交到当前 URL 本身（内核在同一请求里读 $_POST['logpwd']）
$tt_pw_action = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>请输入访问密码<?php echo $tt_pw_site !== '' ? ' - ' . tt_esc($tt_pw_site) : ''; ?></title>
<?php if ($tt_pw_favicon !== ''): ?>
<link rel="icon" href="<?php echo tt_esc_url($tt_pw_favicon); ?>">
<?php endif; ?>
<style>
:root {
    --pw-brand: <?php echo $tt_pw_brand; ?>;
    --pw-radius: 12px;
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
    background: #f4f5f7;
    color: #222;
    line-height: 1.7;
    -webkit-font-smoothing: antialiased;
}
.pw-card {
    width: 100%;
    max-width: 380px;
    background: #fff;
    border-radius: var(--pw-radius);
    padding: 40px 32px 28px;
    box-shadow: 0 8px 28px rgba(0, 0, 0, .08);
    text-align: center;
}
.pw-lock {
    width: 52px;
    height: 52px;
    margin: 0 auto 18px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--pw-brand) 10%, transparent);
    color: var(--pw-brand);
}
.pw-title {
    font-size: 17px;
    font-weight: 600;
    line-height: 1.5;
    margin-bottom: 6px;
    word-break: break-word;
}
.pw-sub { font-size: 13px; color: #888; margin-bottom: 22px; }
.pw-form { display: flex; flex-direction: column; gap: 12px; }
.pw-input {
    width: 100%;
    height: 44px;
    padding: 0 14px;
    font-size: 14px;
    color: #222;
    background: #f5f6f7;
    border: 1px solid #e8e8e8;
    border-radius: 8px;
    outline: none;
    transition: border-color .18s, background-color .18s;
}
.pw-input:focus { border-color: var(--pw-brand); background: #fff; }
.pw-btn {
    width: 100%;
    height: 44px;
    font-size: 14px;
    font-weight: 500;
    color: #fff;
    background: var(--pw-brand);
    border: 0;
    border-radius: 8px;
    cursor: pointer;
    transition: filter .18s;
}
.pw-btn:hover { filter: brightness(.92); }
.pw-btn:active { transform: scale(.99); }
.pw-foot {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #f0f0f0;
    font-size: 13px;
    color: #999;
}
.pw-foot a { color: #888; text-decoration: none; }
.pw-foot a:hover { color: var(--pw-brand); }
.pw-meta { font-size: 12px; color: #bbb; margin-top: 14px; }

@media (prefers-color-scheme: dark) {
    body { background: #14161a; color: #e6e8eb; }
    .pw-card { background: #1c1f24; box-shadow: 0 8px 28px rgba(0, 0, 0, .5); }
    .pw-input { background: #262a31; border-color: #2c3138; color: #e6e8eb; }
    .pw-input:focus { background: #1c1f24; border-color: var(--pw-brand); }
    .pw-foot { border-top-color: #262a31; color: #7b8089; }
    .pw-foot a { color: #8b9099; }
    .pw-meta { color: #7b8089; }
}
</style>
</head>
<body>
<div class="pw-card">
    <div class="pw-lock" aria-hidden="true">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
    </div>

    <h1 class="pw-title"><?php echo tt_esc($tt_pw_title !== '' ? $tt_pw_title : '这篇内容需要密码'); ?></h1>
    <p class="pw-sub">该文章已被加密，请输入访问密码后查看</p>

    <form class="pw-form" method="post" action="<?php echo tt_esc($tt_pw_action); ?>">
        <input class="pw-input" type="password" id="logpwd" name="logpwd"
               placeholder="请输入访问密码" required autofocus
               autocomplete="current-password" aria-label="访问密码">
        <button class="pw-btn" type="submit">进入文章</button>
    </form>

    <div class="pw-foot">
        <a href="<?php echo tt_esc_url(BLOG_URL); ?>">&larr; 返回首页</a>
    </div>

    <?php if ($tt_pw_author_name !== '' || $tt_pw_date > 0): ?>
    <p class="pw-meta">
        <?php if ($tt_pw_author_name !== ''): ?><?php echo tt_esc($tt_pw_author_name); ?><?php endif; ?>
        <?php if ($tt_pw_author_name !== '' && $tt_pw_date > 0): ?> · <?php endif; ?>
        <?php if ($tt_pw_date > 0): ?><?php echo date('Y-m-d', $tt_pw_date); ?><?php endif; ?>
    </p>
    <?php endif; ?>
</div>
</body>
</html>
