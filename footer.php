<?php
/**
 * 青简主题 - 底部模板（v4：页脚收成 test 里的「一条线 + 左右两段」）
 * 与 header 一样用常量守卫，保证 footer 只输出一次
 *
 * v4 结构：
 *   关闭 .tt-content → 输出侧栏 → 关闭 main →
 *   回到顶部按钮 → 单行页脚（左：logo+站名+版权/备案；右：导航 + 统计胶囊）
 *
 * 为什么不再做「上半区 + 下半区」的两层页脚：
 *   test/index.html 的页脚只是一条极淡的分隔线加一行 12px 灰字，收尾干净；
 *   两层大页脚会把页面底部重新撑成一块白，和新的留白体系打架。
 */
if (defined('TT_FOOTER_LOADED')) { return; }
define('TT_FOOTER_LOADED', true);

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

global $CACHE;

// ---------- 站点统计（文章 / 评论 / 微语），全部走内核统计缓存，不额外查库 ----------
$tt_sta = is_object($CACHE) ? tt_cache('sta') : array();
if (!is_array($tt_sta)) { $tt_sta = array(); }
$tt_stat = array();
if (!empty($tt_sta['lognum']))   { $tt_stat['文章'] = intval($tt_sta['lognum']); }
if (!empty($tt_sta['comnum']))   { $tt_stat['评论'] = intval($tt_sta['comnum']); }
if (!empty($tt_sta['note_num'])) { $tt_stat['微语'] = intval($tt_sta['note_num']); }

// ---------- 站名 ----------
// footer 被 include 时 $blogname 可能不在作用域（不同内核版本行为不一致），做兜底
$tt_site_name = '';
if (isset($blogname) && $blogname !== '') {
    $tt_site_name = (string)$blogname;
} elseif (class_exists('Option')) {
    $tt_site_name = (string)Option::get('blogname');
}

// ---------- Powered by ----------
/**
 * 页脚底部的主题署名固定输出，见下方 .tt-footer-credit 的注释：
 * 它属于「开源协议要求的署名」，不读后台开关，别在这里加可否关闭的判断。
 */

// ---------- 页脚导航：分类 + 自定义导航，与页头同一套数据源 ----------
// 数量要克制，页脚导航是「补充索引」，不是第二个主菜单
// logo 图片跟页头共用同一个设置项（options.php: tt_logo_img），两处不打架
$tt_logo_img = function_exists('tt_opt') ? trim((string)tt_opt('tt_logo_img')) : '';
$tt_foot_nav = array();

$tt_sorts = tt_cache('sort');
if (is_array($tt_sorts)) {
    $n = 0;
    foreach ($tt_sorts as $s) {
        if (empty($s['sid']) || !empty($s['pid'])) { continue; }   // 只取一级分类
        if ($n >= 6) { break; }
        $tt_foot_nav[] = array(
            'name' => isset($s['sortname']) ? $s['sortname'] : '',
            'url'  => Url::sort($s['sid']),
        );
        $n++;
    }
}

/**
 * ---------- 页脚导航过滤 ----------
 * 页脚不是第二个主菜单，只留「内容索引」性质的一级分类 + 少量自定义导航，
 * 所以这里对导航项做两道过滤：
 *   1) 白名单：可用主题设置 tt_foot_nav_show（逗号分隔的名称）显式指定；
 *      下拉菜单（子项）本来就不进页脚。
 *   2) 黑名单：默认排除「登录 / 注册 / 后台 / 关于」等入口类条目——
 *      其中「关于」由独立页面承担，页头和正文里已经能到，
 *      塞进页脚会跟版权行挤在一起、被误读成导航跑错位置。
 *      要放开某项，在主题设置里把它加入 tt_foot_nav_show，或从这里删掉。
 */
$tt_foot_deny = array('登录', '注册', '后台', '管理', '管理后台', '关于', '关于本站', '关于我');
// 名称里带这些词的也一并排除（英文 / 缩写写法）
$tt_foot_deny_kw = array('about', 'login', 'register', 'signin', 'admin');

$tt_foot_show = function_exists('tt_opt') ? trim((string)tt_opt('tt_foot_nav_show')) : '';
$tt_foot_allow = array();
if ($tt_foot_show !== '') {
    foreach (preg_split('/[,，\s]+/u', $tt_foot_show) as $token) {
        $token = trim($token);
        if ($token !== '') { $tt_foot_allow[] = $token; }
    }
}

/**
 * 该不该把这条导航放进页脚
 * @param string $name 导航名
 * @return bool
 */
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
        // 只取顶层自定义导航项，下拉菜单的子项不往页脚塞
        if (!empty($nav['pid'])) { continue; }
        $name = isset($nav['naviname']) ? $nav['naviname'] : '';
        $url  = isset($nav['url']) ? $nav['url'] : '';
        if ($name === '' || $url === '') { continue; }
        if (!$tt_foot_nav_ok($name)) { continue; }   // 黑名单 / 白名单过滤
        $safe = tt_safe_url($url);
        if ($safe === '') { continue; }
        $tt_foot_nav[] = array('name' => $name, 'url' => $safe);
        $n++;
    }
}

// 去重（分类和导航可能存在同名项）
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

<?php // 文章页的悬浮目录按钮由 JS 按需显示 ?>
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
                        <?php // 无图 logo 时页脚用小号文字标记，跟页头同源，不做第二套观感 ?>
                        <span class="tt-footer-mark" aria-hidden="true">
                            <svg width="16" height="16" viewBox="0 0 32 32" fill="none">
                                <path d="M9 10h14v3.2h-5.2V23h-3.6V13.2H9V10z" fill="currentColor"/>
                            </svg>
                        </span>
                    <?php endif; ?>
                    <span class="tt-footer-name"><?php echo tt_esc($tt_site_name); ?></span>
                </a>
                <?php
                /**
                 * 【版权 / 备案 / 页脚文案并到品牌这一条里】
                 *   原来是 .tt-footer-brand 里的一个块级 div，跟 logo 一起被
                 *   flex-wrap 换行成两行：第一行 logo，第二行 © 2026 备案号「关于」。
                 *   眼睛会把「关于」读成 logo 的一部分，看起来像导航漏到了页脚。
                 *   改成 inline，跟随 logo 排在同一行，用分隔点断开。
                 */
                ?>
                <div class="tt-footer-meta">
                    <span>&copy; <?php echo date('Y'); ?></span>
                    <?php if (!empty($icp)): ?>
                                                <?php // 备案号链接到工信部备案查询系统，否则页脚这行只是纯文本、点了没反应 ?>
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
        /**
         * ---------- Powered by（主题署名） ----------
         * 一行：Powered by 青简，主题名指向仓库。
         *
         * 署名以密文存放，运行时解密输出。这样做不是为了藏版权——
         * 静态阅读源码的人随时可以自己跑一遍解密——而是让页脚在默认情况下
         * 只呈现一句克制的说明，不堆主题名 / 版本 / 作者 / 协议。
         *
         * 改署名只需同步修改 tt_credit_payload() 与 tt_credit_key()，
         * 解密失败时 tt_credit_render() 返回空串，页脚不会出现乱码。
         */
        <?php echo tt_credit_render(); /* 解不出来时为空串，不产生空 div */ ?>
    </div>
    <?php doAction('index_footer'); ?>
</footer>

<div class="tt-toast" id="tt-toast" role="status" aria-live="polite"></div>

<script src="<?php echo tt_esc_url(tt_asset('tt-app.js')); ?>" defer></script>
<script src="<?php echo tt_esc_url(tt_asset('tt-protect.js')); ?>" defer></script>
</body>
</html>
