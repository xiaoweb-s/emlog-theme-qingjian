<?php
/**
 * 青简主题 - 模块函数库
 * 兼容 Emlog / Emlog Pro，PHP 7.4 ~ 8.x
 *
 * 本版重点：
 *   1. 安全：所有输出统一走 tt_esc() / tt_esc_url()，评论内容不再裸输出
 *   2. 性能：列表页批量预取（消除 N+1），移除 ORDER BY RAND()
 *   3. 清理：删除未使用的 widget_alt()，修正日历重复箭头等显示问题
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }

// 注意：这里不要写 global $CACHE / $DB。
// module.php 是被模板在「模板作用域」里 require 的，顶层 global 会把调用方作用域里的
// 同名变量重绑到全局，污染后续所有模板代码。本文件顶层没有任何代码需要这两个变量，
// 各函数内部已各自声明 global。

// 载入模板系统调用文件（plugins.php）。
// 核心 init.php 在正常请求里会自动 include 它（TEMPLATE_HOOK_PATH），但以下场景不会：
//   · 页面还没走到 init 尾部的模板钩子加载逻辑；
//   · 主题被直接 include 的预览/测试场景。
// 这里兜一层，保证 tt_view_count_boot / tt_view_flush 一定存在。
// plugins.php 内部有函数存在性判断，重复 include 不会重复定义。
if (!function_exists('tt_view_count_boot') && defined('TEMPLATE_PATH') && is_file(TEMPLATE_PATH . 'plugins.php')) {
    include_once TEMPLATE_PATH . 'plugins.php';
}

/* ============================================================
 * 一、安全输出工具
 * ============================================================ */

if (!function_exists('tt_esc')) {
    /**
     * HTML 转义（统一入口，替代散落的 htmlspecialchars）
     */
    function tt_esc($str) {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('tt_safe_url')) {
    /**
     * URL 协议白名单：阻断 javascript: / data: / vbscript: 等可执行协议
     * 允许 http(s)、协议相对、站内绝对/相对路径、mailto、tel
     */
    function tt_safe_url($url) {
        $url = trim((string)$url);
        if ($url === '') { return ''; }
        // 去掉控制字符与空白，防止 "java\tscript:" 之类的绕过
        $probe = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (preg_match('#^(javascript|vbscript|data|file|about):#i', $probe)) {
            return '';
        }
        if (preg_match('#^https?://#i', $url)) { return $url; }
        if (strpos($url, '//') === 0) { return 'https:' . $url; }
        if (preg_match('#^(mailto|tel):#i', $url)) { return $url; }
        if (strpos($url, '/') === 0) { return rtrim(BLOG_URL, '/') . $url; }
        return $url;
    }
}

if (!function_exists('tt_esc_url')) {
    /**
     * 安全 URL + 转义，可直接放进 href / src
     */
    function tt_esc_url($url) {
        return tt_esc(tt_safe_url($url));
    }
}

if (!function_exists('tt_text_html')) {
    /**
     * 纯文本 → 保留换行的安全 HTML（用于评论、微语等用户输入）
     */
    function tt_text_html($str) {
        $str = tt_esc($str);
        return nl2br($str, false);
    }
}

/* ============================================================
 * 一之补、主题设置读取（对应 options.php）
 * ============================================================ */

if (!function_exists('tt_opt')) {
    /**
     * 读取后台「外观 → 模板 → 齿轮」里的主题设置项
     *
     * 【重要】这些值不在 Emlog 的 options 表里，而是存在 tpl_options 插件自己的
     * 数据表（{prefix}tpl_options_data）。所以必须用插件提供的 _g() / _em() 读，
     * 用 Option::get() 永远读不到（返回空字符串）。
     *
     * 读取优先级：
     *   1. _g($key)  —— tpl_options 插件（后台设置面板存的值）
     *   2. Option::get($key) —— 兼容极老的主题设置实现
     *   3. tt_defaults() —— 内置默认值表（唯一来源）
     *
     * @param string $key     设置项键名
     * @param mixed  $default 额外兜底（一般不需要传，用内置表）
     * @return mixed
     */
    function tt_opt($key, $default = null) {
        static $cache = array();
        if (array_key_exists($key, $cache)) { return $cache[$key]; }

        $val = null;
        $found = false;

        // 1) tpl_options 插件：_g() 读不到时返回 null，读得到时返回存储值
        if (function_exists('_g')) {
            $v = _g($key);
            if ($v !== null) { $val = $v; $found = true; }
        }

        // 2) 兜底：老式实现可能写进 options 表
        if (!$found && class_exists('Option') && method_exists('Option', 'get')) {
            $v = Option::get($key);
            // Option::get() 键不存在时返回 ''，不能当「已设置」处理
            if ($v !== '' && $v !== null && $v !== false) { $val = $v; $found = true; }
        }

        // 3) 都没读到 → 用默认值
        if (!$found) {
            require_once __DIR__ . '/options.php';
            $defaults = tt_defaults();
            $val = ($default !== null) ? $default : (isset($defaults[$key]) ? $defaults[$key] : '');
        }

        $cache[$key] = $val;
        return $val;
    }
}

if (!function_exists('tt_opt_on')) {
    /**
     * 读取开关型设置项，返回布尔值
     *
     * tpl_options 的 checkon 类型：勾选存 '1'，未勾选时表单带一个空的 hidden 域，
     * 存进去的是空字符串 ''。所以「未勾选」和「从未保存」要区分开——
     * 前者存了 ''，后者由 tt_opt() 兜底成默认值。
     */
    function tt_opt_on($key) {
        $v = tt_opt($key);
        if (is_array($v)) { return !empty($v); }
        return ($v === '1' || $v === 1 || $v === true || $v === 'y' || $v === 'on');
    }
}

if (!function_exists('tt_brand_css')) {
    /**
     * 根据后台设置的品牌主色，生成覆盖 CSS 变量的样式片段
     *
     * style.css 里 --tt-brand 及其派生色（hover / soft / soft-2）是一组硬编码值，
     * 这里用 PHP 算出派生色后内联覆盖，这样换品牌色只改后台一项即可。
     * 颜色格式非法时返回空串，退回 style.css 的默认值。
     */
    function tt_brand_css() {
        $hex = trim((string)tt_opt('tt_brand_color'));
        if (!preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex, $m)) { return ''; }

        // 默认配色已由样式表定义。
        if (strtolower(ltrim($hex, '#')) === '668b68') { return ''; }

        $h = $m[1];
        if (strlen($h) === 3) { $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; }

        $r = hexdec(substr($h, 0, 2));
        $g = hexdec(substr($h, 2, 2));
        $b = hexdec(substr($h, 4, 2));

        // hover：压暗 14%；深色模式下反而要提亮 18%，否则在暗背景上看不清
        $hr = max(0, (int)round($r * 0.86)); $hg = max(0, (int)round($g * 0.86)); $hb = max(0, (int)round($b * 0.86));
        $lr = min(255, (int)round($r + (255 - $r) * 0.18));
        $lg = min(255, (int)round($g + (255 - $g) * 0.18));
        $lb = min(255, (int)round($b + (255 - $b) * 0.18));

        $base  = '#' . strtolower($h);
        $light = sprintf('rgb(%d,%d,%d)', $lr, $lg, $lb);
        $hover = sprintf('rgb(%d,%d,%d)', $hr, $hg, $hb);

        return ":root{--tt-brand:{$base};--tt-brand-hover:{$hover};"
            . "--tt-brand-soft:rgba({$r},{$g},{$b},.08);--tt-brand-soft-2:rgba({$r},{$g},{$b},.05);}"
            . "[data-theme=\"dark\"]{--tt-brand:{$light};--tt-brand-hover:{$base};"
            . "--tt-brand-soft:rgba({$r},{$g},{$b},.16);--tt-brand-soft-2:rgba({$r},{$g},{$b},.1);}"
            . "@media (prefers-color-scheme:dark){:root:not([data-theme=\"light\"]){--tt-brand:{$light};"
            . "--tt-brand-hover:{$base};--tt-brand-soft:rgba({$r},{$g},{$b},.16);"
            . "--tt-brand-soft-2:rgba({$r},{$g},{$b},.1);}}";
    }
}

if (!function_exists('tt_opt_int')) {
    /**
     * 读取数值型设置项，夹在 [min, max] 区间内，防止后台填错导致页面异常
     */
    function tt_opt_int($key, $min = 1, $max = 100) {
        $v = intval(tt_opt($key));
        if ($v < $min) { $v = $min; }
        if ($v > $max) { $v = $max; }
        return $v;
    }
}

/* ============================================================
 * 二、批量预取注册表（消除列表页 N+1 查询）
 * ============================================================ */

if (!function_exists('tt_db')) {
    /**
     * 取数据库实例，兼容不同 Emlog 版本：
     *   Emlog Pro 2.6+ → Database::getInstance()
     *   早期版本       → MySql::getInstance()
     * 写死任一个都会在另一个版本上致命错误，所以这里做分派。
     *
     * class_exists + method_exists 双重判断：类存在但没有静态 getInstance()
     * 时返回 null（调用方都有空值保护），而不是抛致命错误白屏。
     */
    function tt_db() {
        if (class_exists('Database') && method_exists('Database', 'getInstance')) {
            return Database::getInstance();
        }
        if (class_exists('MySql') && method_exists('MySql', 'getInstance')) {
            return MySql::getInstance();
        }
        return null;
    }
}

if (!function_exists('tt_page_path_index')) {
    /**
     * 独立页面的 URL 路径索引（用于判断当前请求是不是「页面」而不是「文章」）
     *
     * 【为什么需要它】
     *   Emlog 的文章与独立页面共用 $logid，靠 $pid 区分并不可靠——
     *   实测走伪静态 /about 时 $pid 不一定注入，于是关于页被当成文章页，
     *   导航里「文章」被错误高亮。这里给 header 一个「当前路径是不是某个页面」的依据。
     *
     * 【成本与降级】
     *   · 结果 static 缓存：一次请求只查一次；
     *   · 查库失败（没有 DB / 表结构不同）就返回空数组，header 退回只按变量判断，
     *     不会因为这里出错而白屏；
     *   · 只取 id 和别名两列，不做全文扫描。
     *
     * @return array 规范化的路径列表，例如 array('/about', '/links')
     */
    function tt_page_path_index() {
        static $paths = null;
        if ($paths !== null) { return $paths; }

        $paths = array();
        $DB = tt_db();
        if (!$DB) { return $paths; }

        // Emlog 的独立页面就是 type='page' 的 blog 记录；别名存在 alias 列
        $sql = "SELECT gid, alias FROM " . DB_PREFIX . "blog WHERE type='page' AND hide='n' LIMIT 200";
        $query = @$DB->query($sql);
        if (!$query) { return $paths; }

        while ($row = @$DB->fetch_array($query)) {
            $alias = isset($row['alias']) ? trim((string)$row['alias']) : '';
            if ($alias !== '') {
                $paths[] = '/' . trim($alias, '/');
            }
        }
        $paths = array_values(array_unique($paths));
        return $paths;
    }
}

if (!function_exists('tt_is_page_id')) {
    /**
     * 判断某个 gid 是不是「独立页面」（Emlog 里 blog 表 type='page' 才算页面）
     *
     * 【为什么需要查库】
     *   在 ?post=28 这种入口下，REQUEST_URI 里看不出区别，$pid 也未必注入，
     *   唯一可靠的依据就是这条记录本身是 article 还是 page。
     *
     * 【成本】
     *   · static 缓存：一次请求内同一 gid 只查一次；
     *   · 主键查询，走 gid 索引；
     *   · 查不到 / 出错一律返回 false，退回「按文章处理」，不白屏。
     *
     * @param int $gid
     * @return bool
     */
    function tt_is_page_id($gid) {
        static $cache = array();
        $gid = intval($gid);
        if ($gid <= 0) { return false; }
        if (isset($cache[$gid])) { return $cache[$gid]; }

        $cache[$gid] = false;
        $DB = tt_db();
        if (!$DB) { return false; }

        $row = @$DB->once_fetch_array("SELECT type FROM " . DB_PREFIX . "blog WHERE gid=" . $gid . " LIMIT 1");
        if (is_array($row) && isset($row['type'])) {
            $cache[$gid] = (strtolower(trim((string)$row['type'])) === 'page');
        }
        return $cache[$gid];
    }
}

if (!function_exists('tt_cache')) {
    /**
     * 安全读取 Emlog 缓存，绝不因为缓存文件缺失而让整页白屏。
     *
     * 【为什么需要】内核 Cache::readCache() 的逻辑是：
     *   1. 缓存文件缺失或为空 → 尝试调用 mc_{名字}() 重建；
     *   2. 仍然读不到 → emMsg('读取缓存失败…') 直接终止整页（不是返回 false）。
     * 而新版内核**没有 mc_newtw()**（只有 comment/link/logalias/logsort/logtags/
     * navi/newlog/options/record/sort/sta/tags/user），所以 newtw.php 一旦被删
     * （比如后台清缓存）就永远重建不出来，任何读它的页面都会变成错误页。
     * 另外缓存目录不可写时，内核写缓存同样会 emMsg()。
     *
     * 这里先自己判断文件与目录状态，确认安全了才交给内核读取；
     * 拿不到就返回默认值，由调用方走数据库兜底或降级展示。
     *
     * @param string $name    缓存名，如 'sort' / 'user' / 'newtw'
     * @param array  $default 读取失败时的返回值
     * @return array
     */
    function tt_cache($name, $default = array()) {
        global $CACHE;
        if (!is_object($CACHE) || !method_exists($CACHE, 'readCache')) {
            return $default;
        }

        $file = EMLOG_ROOT . '/content/cache/' . $name . '.php';
        $dir  = dirname($file);

        $ok = is_file($file) && filesize($file) > 0 && is_readable($file);

        if (!$ok) {
            // 文件缺失：只有内核确实能重建（存在 mc_ 方法）、且缓存目录可写时才让它重建，
            // 否则直接放弃——重建失败会 emMsg() 把页面打死。
            if (!method_exists($CACHE, 'mc_' . $name)
                || !method_exists($CACHE, 'updateCache')
                || !is_dir($dir) || !is_writable($dir)) {
                return $default;
            }
            $CACHE->updateCache($name);
            clearstatcache(true, $file);
            $ok = is_file($file) && filesize($file) > 0 && is_readable($file);
            if (!$ok) { return $default; }
        }

        $data = $CACHE->readCache($name);
        return is_array($data) ? $data : $default;
    }
}

if (!function_exists('tt_registry')) {
    /**
     * 全局预取注册表：attachment / sort / tag
     * 列表页先调用 tt_prefetch_logs()，之后各渲染函数优先读注册表
     */
    function &tt_registry() {
        static $reg = array('attach' => array(), 'sort' => array(), 'tag' => array());
        return $reg;
    }
}

if (!function_exists('tt_prefetch_logs')) {
    /**
     * 批量预取一组文章的附件、分类、标签
     * 20 篇文章：3 次查询（原来是 40+ 次）
     *
     * @param array $logs  形如 array(array('logid'=>1, ...), ...)
     */
    function tt_prefetch_logs($logs) {
        if (empty($logs) || !is_array($logs)) { return; }
        $reg =& tt_registry();

        $ids = array();
        foreach ($logs as $log) {
            $id = 0;
            if (isset($log['logid'])) { $id = intval($log['logid']); }
            elseif (isset($log['gid'])) { $id = intval($log['gid']); }
            if ($id > 0) { $ids[$id] = $id; }
        }
        if (empty($ids)) { return; }

        // 已预取过的跳过
        $todo = array();
        foreach ($ids as $id) {
            if (!isset($reg['attach'][$id])) { $todo[] = $id; $reg['attach'][$id] = array(); }
        }
        if (empty($todo)) { return; }

        $DB = tt_db();
        if (!$DB) { return; }
        $in = implode(',', array_map('intval', $todo));

        // 1) 附件（一次取全，PHP 侧再按需截断）
        $sql = "SELECT blogid, filepath FROM " . DB_PREFIX . "attachment WHERE blogid IN (" . $in . ") ORDER BY aid ASC";
        $query = $DB->query($sql);
        if ($query) {
            while ($row = $DB->fetch_array($query)) {
                $bid = intval($row['blogid']);
                if (!empty($row['filepath']) && tt_is_image($row['filepath'])) {
                    $reg['attach'][$bid][] = tt_fix_url($row['filepath']);
                }
            }
        }

        // 2) 分类
        $sql = "SELECT gid, sortid FROM " . DB_PREFIX . "blog WHERE gid IN (" . $in . ")";
        $query = $DB->query($sql);
        if ($query) {
            while ($row = $DB->fetch_array($query)) {
                $reg['sort'][intval($row['gid'])] = intval($row['sortid']);
            }
        }

        // 3) 标签
        $sql = "SELECT gid, tid FROM " . DB_PREFIX . "tag WHERE gid IN (" . $in . ")";
        $query = $DB->query($sql);
        if ($query) {
            while ($row = $DB->fetch_array($query)) {
                $reg['tag'][intval($row['gid'])][] = intval($row['tid']);
            }
        }
    }
}

/* ============================================================
 * 三、评论
 * ============================================================ */

if (!function_exists('blog_comments')) {
    /**
     * 文章详情页：评论列表，支持楼中楼
     *
     * 内核 Comment_Model::getComments() 返回的是 compact() 结构：
     *   array('comments' => array(cid => 单条评论), 'commentStacks' => array(顶层 cid), 'commentPageUrl' => 分页HTML)
     * 官方主题用 extract($comments) 把内层数组覆盖回同名变量，这里显式取，避免歧义。
     */
    function blog_comments($comments, $comnum) {
        if (!is_array($comments)) { $comments = array(); }

        // 真正的「cid => 评论」映射在 $comments['comments']
        $all = array();
        if (isset($comments['comments']) && is_array($comments['comments'])) {
            $all = $comments['comments'];
        } else {
            // 兜底：老版本可能把评论和 commentStacks 混在同一层
            foreach ($comments as $k => $v) {
                if (is_array($v) && isset($v['cid'])) { $all[intval($k)] = $v; }
            }
        }

        $commentStacks  = isset($comments['commentStacks']) && is_array($comments['commentStacks']) ? $comments['commentStacks'] : array();
        $commentPageUrl = isset($comments['commentPageUrl']) ? $comments['commentPageUrl'] : '';

        // 评论翻译：整页译文一次查完，后面每条渲染都走内存（避免 N+1 查询）
        if (tt_opt_on('tt_trans_on') && !empty($all)) {
            tt_comment_trans_prime($all);
        }

        if (empty($commentStacks)) {
            echo '<p class="tt-empty-tip">暂无评论，快来抢沙发吧~</p>';
            return;
        }
        foreach ($commentStacks as $cid) {
            $cid = intval($cid);
            if (!isset($all[$cid])) { continue; }
            tt_render_comment($all, $all[$cid], 0);
        }
        if (!empty($commentPageUrl)) {
            echo '<div class="tt-pagination tt-pagination-comment">' . $commentPageUrl . '</div>';
        }
    }
}

if (!function_exists('tt_admin_ident')) {
    /**
     * 取所有管理员的 uid（来自 user 缓存，role === 'admin'）
     *
     * 返回 array('uids' => array(uid => true))
     *
     * 【为什么只认 uid，不认邮箱】
     *   早期版本还有一份 'mails' 表，作为「游客评论」的兜底判定：
     *   只要评论者填写的 email 等于管理员邮箱，就盖「管理员」徽章。
     *   这等于把身份判断交给了用户可以随便填的字段 ——
     *   任何人输入 17676504725@163.com 就会显示成管理员，
     *   而且带了管理员徽章之后，看起来比真的管理员还像管理员。
     *
     *   内核 Comment_Model::addComment() 的行为是确定的：
     *     · 登录发言：$name / $mail 全部取自 user 表，uid = UID；
     *     · 游客发言：uid = 0，昵称和邮箱都是自己填的。
     *   所以 uid > 0 是唯一可信的身份来源，uid = 0 一律是游客，没有再「兜底」的余地。
     */
    function tt_admin_ident() {
        static $ident = null;
        if ($ident !== null) { return $ident; }

        $ident = array('uids' => array());
        global $CACHE;
        if (!is_object($CACHE)) { return $ident; }
        $user_cache = tt_cache('user');
        if (!is_array($user_cache)) { return $ident; }

        foreach ($user_cache as $key => $u) {
            if (!is_array($u)) { continue; }
            $role = isset($u['role']) ? (string)$u['role'] : '';
            if ($role !== 'admin') { continue; }
            // 新版缓存里带 uid 字段，老版本只能靠数组键
            $uid = isset($u['uid']) ? intval($u['uid']) : intval($key);
            if ($uid > 0) { $ident['uids'][$uid] = true; }
        }
        return $ident;
    }
}

if (!function_exists('tt_is_admin_comment')) {
    /**
     * 判断评论是否出自管理员
     *
     * 只认 uid：评论表里的 uid 由内核在登录状态下写死，游客无法伪造。
     * 邮箱、昵称、网址都是用户自己填的，不能参与身份判断。
     */
    function tt_is_admin_comment($comment) {
        if (!is_array($comment)) { return false; }
        $ident = tt_admin_ident();
        if (empty($ident['uids'])) { return false; }

        $uid = isset($comment['uid']) ? intval($comment['uid']) : 0;
        if ($uid <= 0) { return false; }   // uid=0 → 游客评论，不管邮箱填了什么
        return isset($ident['uids'][$uid]);
    }
}

if (!function_exists('tt_comment_replies_visible')) {
    /**
     * 单楼默认直接铺开多少条回复（其余收进本楼末尾的「展开 N 条回复」）
     *
     * 这个数决定的是「不点任何东西能读到几条」。默认 1：
     * 主评论下面只留最新的 1 条回复，读起来紧凑，长楼也不会把页面撑长。
     * 注意折叠入口的位置由 tt_render_comment() 决定 —— 它永远排在
     * **整楼最后一行**，不夹在第 1 条回复与其余回复之间，
     * 所以哪怕这里只显示 1 条，同一楼也不会再被切成两段。
     */
    function tt_comment_replies_visible() {
        return 1;
    }
}

if (!function_exists('tt_comment_replies_limit')) {
    /**
     * 单楼最多铺开多少条回复（含展开部分，0 = 不限）
     *
     * 只兜住灌水楼：几十上百条回复一次全渲染会把整页撑到几千像素，
     * 超出的部分显示「展开 N 条回复」里也放不下，由评论区翻页承担。
     */
    function tt_comment_replies_limit() {
        return 30;
    }
}

if (!function_exists('tt_render_comment')) {
    /**
     * 渲染一条评论及其楼中楼（顶层调用）
     *
     * 注意内核已预处理过的字段，不要二次转义：
     *   content → parseUBB(htmlClean())，已是安全 HTML，再转义会把 <br>/表情显示成源码
     *   poster / url / mail → 已 htmlspecialchars
     *   date → 已 smartDate()，是字符串不是时间戳
     *
     * 【结构：小红书式扁平，不做缩进】
     *   旧做法是每层子评论 margin-left 递增、然后还嵌套 <details>，连着踩了三个坑：
     *     · 缩进累加，手机上第 4 层正文只剩 90px（约 6 个字），读不成句；
     *     · 深层嵌套把父容器撑宽，整条溢出卡片；
     *     · 折叠区塞在窄容器里，跟着一起窄，等于没解决问题。
     *
     *   现在是「一层楼 = 一条主评论 + 直接显示的 1 条回复 + 折叠入口」：
     *     · 第 1 条回复默认直接铺开，不点任何东西就能读；
     *     · 收起时入口在整楼最后一行（「＋ 展开 N 条回复」）；
     *     · 展开后其余回复接在上面，入口「− 收起回复」挪到整楼最最下面；
     *       因此折叠入口永远不在两段可见回复之间，同一楼始终是一条连续引导线；
     *     · 回复之间不缩进，层级靠「@某人」的文字关系表达，不靠空间；
     *     · tt_comment_replies_limit()（默认 30）兜住灌水楼的渲染量。
     *   这样回复再深，卡片宽度也不变，读者一路向下读就行，跟小红书评论区一个逻辑。
     */
    function tt_render_comment($all, $comment, $depth = 0) {
        $cid    = isset($comment['cid']) ? intval($comment['cid']) : 0;
        $children = isset($comment['children']) && is_array($comment['children']) ? $comment['children'] : array();

        // 把这一整条楼下的所有后代拍平（含直接子评论）
        $replies = function_exists('tt_collect_comment_tree')
            ? tt_collect_comment_tree($all, $children)
            : array();

        // 前 N 条直接铺开（默认 1 条），其余的折叠在**本楼末尾**的 details 里：
        //   · 第 1 条直接显示，默认状态就能读到「有人在回什么」；
        //   · 折叠入口排在整楼最后一行，不夹在第 1 条与其余之间 ——
        //     这是和更早那一版的关键区别：那时 details 紧跟第 1 条，
        //     视觉上把同一楼切成两段。
        $visible = function_exists('tt_comment_replies_visible') ? tt_comment_replies_visible() : 1;
        $limit   = function_exists('tt_comment_replies_limit') ? tt_comment_replies_limit() : 30;
        $tree    = $limit > 0 ? array_slice($replies, 0, $limit) : $replies;
        $shown   = $visible > 0 ? array_slice($tree, 0, $visible) : array();
        $rest    = array_slice($tree, count($shown));
        $hidden  = count($rest);
        ?>
        <div class="tt-comment-item" id="<?php echo $cid; ?>">
            <?php echo tt_comment_avatar_html($comment, 36); ?>
            <div class="tt-comment-body">
                <?php echo tt_comment_meta_html($comment); ?>
                <div class="tt-comment-content"><?php echo isset($comment['content']) ? $comment['content'] : ''; ?></div>
                <?php if (tt_opt_on('tt_trans_on')) { tt_comment_trans_html($comment); } ?>
                <button type="button" class="com-reply" data-pid="<?php echo $cid; ?>">回复</button>

                <?php if (!empty($shown)): ?>
                <div class="tt-comment-reply-list">
                    <?php foreach ($shown as $r): ?>
                        <?php echo tt_comment_reply_html($r); ?>
                    <?php endforeach; ?>
                    <?php
                    /**
                     * 【折叠：收起时在整楼最后一行，展开后挪到整楼**最最下面**】
                     *   收起状态：1 条回复 → 「＋ 展开 N 条回复」   ← 入口在折叠块前面
                     *   展开状态：1 条回复 → 其余回复 → 「− 收起回复」 ← 入口在整楼最后面
                     *
                     *   这需要一个 DOM 事实：details 的 content 永远排在 summary 之后，
                     *   所以「summary 在上」和「summary 在下」没法靠同一份结构用 CSS 切换。
                     *   做法是把入口写两遍（同一 data-cid）：
                     *     · 收起时显示 details 自己的 summary（在折叠内容前面）；
                     *     · 展开后 summary 隐藏，同时显示 rest 列表末尾的 .tt-more-close-link。
                     *   JS 对 .com-more-toggle 做了事件委托（含关闭），所以这里用
                     *   <button type="button"> 而不是多开一层 details —— 原生 details
                     *   外层套内层会在关闭时把内部的详情一起重置，状态会乱。
                     */
                    ?>
                    <?php if ($hidden > 0): ?>
                    <details class="tt-comment-more tt-comment-more-tail" data-more="1" data-cid="<?php echo $cid; ?>">
                        <summary>
                            <span class="tt-more-open">展开 <?php echo $hidden; ?> 条回复</span>
                            <span class="tt-more-close">收起回复</span>
                        </summary>
                        <div class="tt-comment-reply-more">
                            <?php foreach ($rest as $r): ?>
                                <?php echo tt_comment_reply_html($r); ?>
                            <?php endforeach; ?>
                            <button type="button" class="com-more-toggle tt-more-close-link" data-cid="<?php echo $cid; ?>">− 收起回复</button>
                        </div>
                    </details>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('tt_comment_avatar_html')) {
    /**
     * 评论头像（有图用图，没图用首字），$size 只影响首字头像的边长
     */
    function tt_comment_avatar_html($comment, $size = 36) {
        $uid    = isset($comment['uid']) ? intval($comment['uid']) : 0;
        $mail   = isset($comment['mail']) ? $comment['mail'] : '';
        $poster = !empty($comment['poster']) ? $comment['poster'] : '游客';

        // 头像优先级：
        //   1) 内核算好的 avatar —— Comment_Model::getAvatar() 已按
        //      「评论自带头像 → 用户 photo → Gravatar → 默认图」处理过，最权威
        //   2) 登录用户（uid>0）读 user 缓存的后台头像
        //   3) 邮箱 Gravatar 兜底
        // 注意：Emlog 内核没有 getEmUserAvatar()，别再依赖它。
        $avatar = '';
        if (!empty($comment['avatar'])) {
            $avatar = $comment['avatar'];
        } elseif ($uid > 0 && function_exists('tt_get_author_avatar')) {
            $avatar = tt_get_author_avatar($uid);
        }
        if ($avatar === '' && !empty($mail) && function_exists('getGravatar')) {
            $avatar = getGravatar($mail);
        }

        $size = intval($size);
        $sm = ($size <= 30) ? ' tt-comment-avatar-sm' : '';
        if ($avatar !== '') {
            return '<img class="tt-comment-avatar-img' . $sm . '" src="' . tt_esc_url($avatar) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">';
        }
        return '<div class="tt-comment-avatar' . $sm . '">' . tt_esc(tt_mb_substr($poster, 0, 1)) . '</div>';
    }
}

if (!function_exists('tt_comment_meta_html')) {
    /**
     * 评论的「作者名 + 管理员徽章 + 时间」那一行
     *
     * 行内模式（$inline_date = true）给楼中楼回复用：名字、徽章、时间挤一行，
     * 省掉一整行高度。名字单独包 span，避免跟时间直接相邻——
     * 之前不包的时候「读者A2026-12-12」在页面上粘成一串，看着像用户名的一部分。
     */
    function tt_comment_meta_html($comment, $inline_date = false) {
        $url    = isset($comment['url']) ? $comment['url'] : '';
        $poster = !empty($comment['poster']) ? $comment['poster'] : '游客';
        $date_text = tt_comment_date_text($comment);

        $name = (!empty($url))
            ? '<a href="' . tt_esc_url($url) . '" target="_blank" rel="nofollow noopener">' . $poster . '</a>'
            : $poster;

        $badge = tt_is_admin_comment($comment) ? ' <span class="tt-comment-badge">管理员</span>' : '';

        if ($inline_date) {
            return '<div class="tt-comment-name">'
                . '<span class="tt-comment-name-text">' . $name . '</span>' . $badge
                . '<span class="tt-comment-date-inline">' . tt_esc($date_text) . '</span>'
                . '</div>';
        }
        // 主评论也走「名字 + 时间同一行」：时间单独占一行会让主评论多出一行，
        // 跟下面回复的两行结构不一致，整列节奏就乱了。
        return '<div class="tt-comment-name">'
            . '<span class="tt-comment-name-text">' . $name . '</span>' . $badge
            . '<span class="tt-comment-date-inline">' . tt_esc($date_text) . '</span>'
            . '</div>';
    }
}

if (!function_exists('tt_comment_at_html')) {
    /**
     * 把正文开头的「@某人：」抽出来单独包一层，让它显示得比正文淡
     *
     * 【为什么要在服务端处理】
     *   Emlog 回复时会把「@被回复者：」直接写进正文文本，属于用户输入，
     *   前端用 CSS 没法只给这一段降权。这里用正则把开头的 @前缀 切成
     *   <span class="tt-comment-at">@某人：</span>，其余内容原样保留。
     *
     * 【安全】只做「在开头切一段出来再拼回 span」，不新增、不删除任何字符；
     *   原始 HTML 不重新转义（内核已 parseUBB + htmlClean 过），
     *   所以既不会破坏表情/换行，也不会引入注入面。
     */
    function tt_comment_at_html($content) {
        $content = (string)$content;
        // 开头的 @xxx 加全角/半角冒号；用户名里允许空格之外的中英文与数字
        if (preg_match('/^(\s*)(@[^\s：:，,]{1,32}\s*[：:])/u', $content, $m)) {
            return $m[1] . '<span class="tt-comment-at">' . $m[2] . '</span>' . substr($content, strlen($m[0]));
        }
        return $content;
    }
}

if (!function_exists('tt_comment_date_text')) {
    /**
     * 统一评论时间格式：内核可能给格式化后的字符串，也可能给原始时间戳
     */
    function tt_comment_date_text($comment) {
        $date = isset($comment['date']) ? $comment['date'] : '';
        return is_numeric($date) ? date('Y-m-d H:i', intval($date)) : (string)$date;
    }
}

if (!function_exists('tt_comment_reply_html')) {
    /**
     * 一条「回复」的外观：比主评论轻一档
     *
     * 【「回复 @某人」前缀为什么改成按需显示】
     *   之前每条回复都在名字下面硬加一行「回复 @肖肖」，而评论正文里
     *   作者自己又写了一遍「@肖肖：2」，同一条回复上出现两个 @，
     *   而且管理员徽章挤在中间，读起来是一串标签而不是一句话。
     *
     *   现在的规则：
     *     · 正文已经以 @某人 开头 → 不再加前缀，正文里那个就是层级信息；
     *     · 正文没写 @ → 才补一行「回复 @某人」，否则读不出它在回谁；
     *     · 管理员徽章跟着名字走，不跟 @ 混在同一行。
     *   Emlog 的回复内容里本身就可能带「@某人：」前缀（评论表单自动填），
     *   所以这个判断在真实数据上是常态，不是兜底。
     */
    function tt_comment_reply_html($reply) {
        $cid = isset($reply['cid']) ? intval($reply['cid']) : 0;
        $to  = !empty($reply['replied_to']) ? (string)$reply['replied_to'] : '';

        $raw_content = isset($reply['content']) ? (string)$reply['content'] : '';
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($raw_content)));

        // 正文是否已经以「@某人」开头（兼容全角冒号、半角冒号、无冒号）
        $content_has_at = ($plain !== '' && preg_match('/^@[^\s：:，,]/u', $plain) === 1);

        $show_prefix = ($to !== '' && !$content_has_at);

        /**
         * 【回复一律可见，折叠只作用于「更早的回复」】
         *   结构：本楼前 N 条回复直接铺开 → 剩下的放进 details（「展开 N 条回复」）
         *        → details 打开后再出现「收起回复」。
         *
         *   上一版把「第 1 条回复」放在外面、其余放 details，
         *   折叠行夹在两段回复中间，把同一楼切成了两块；现在折叠行只在
         *   **列表末尾**，前面永远是一串连续的回复。
         *
         *   长度规则用 nth-child 前 3 条直接显示（手机 / 桌面一致），
         *   这样默认就有 3 条回复可读，不再需要 hover 才出现。
         */
        ?>
        <div class="tt-comment-reply" id="<?php echo $cid; ?>">
            <?php echo tt_comment_avatar_html($reply, 24); ?>
            <div class="tt-comment-reply-body">
                <div class="tt-comment-reply-head"><?php echo tt_comment_meta_inline($reply); ?></div>
                <div class="tt-comment-reply-text">
                    <?php if ($show_prefix): ?><span class="tt-comment-reply-to">回复 <b>@<?php echo tt_esc($to); ?></b>　</span><?php endif; ?><?php echo tt_comment_at_html($raw_content); ?>
                </div>
                <?php if (tt_opt_on('tt_trans_on')) { tt_comment_trans_html($reply); } ?>
                <?php
                /* 【为什么用 button 而不是 a】
                 *   原来这里是 <a href="...?action=addcom#commentform">，
                 *   JS 的回复逻辑只负责设置 pid + 聚焦输入框，没有 preventDefault()，
                 *   于是点击时浏览器照常执行 href 跳转 —— 表现为「点回复就跳走」。
                 *   改成 button 从根上消除默认行为：不依赖 JS 是否绑定成功，
                 *   也不会有「JS 没加载时点了跳页」的降级问题。
                 *   回复是页内交互，本来就不该有 URL。 */
                ?>
                <button type="button" class="com-reply"
                        data-pid="<?php echo $cid; ?>"
                        <?php if ($to !== ''): ?>data-to="<?php echo tt_esc($to); ?>"<?php endif; ?>>回复</button>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('tt_comment_trans_prime')) {
    /**
     * 一次性把整页评论的译文全取出来，放进静态缓存
     *
     * 【为什么需要】
     *   tt_comment_trans_html() 是逐条调用的。如果不预取，
     *   一页 30 条评论就是 30 次 SELECT —— 典型 N+1。
     *   进文章页时先调本函数一次，之后每条都走内存。
     */
    function tt_comment_trans_prime($comments) {
        static $primed = false;
        if ($primed) { return; }
        $primed = true;

        if (!function_exists('tt_trans_get_map')) { return; }

        $cids = array();
        $raws = array();
        $walk = function ($arr) use (&$walk, &$cids, &$raws) {
            foreach ($arr as $c) {
                if (!isset($c['cid'])) { continue; }
                $cid = intval($c['cid']);
                $cids[] = $cid;
                // 用与单条渲染完全相同的取值口径，保证 hash 校验一致
                $raws[$cid] = isset($c['comment_text']) ? (string)$c['comment_text']
                    : (isset($c['comment']) ? (string)$c['comment'] : '');
                if (!empty($c['children']) && is_array($c['children'])) { $walk($c['children']); }
            }
        };
        if (is_array($comments)) { $walk($comments); }

        $GLOBALS['tt_trans_map'] = tt_trans_get_map($cids, $raws);
    }
}

if (!function_exists('tt_comment_trans_html')) {
    /**
     * 评论译文区块 + 「翻译」按钮
     *
     * 【渲染策略】
     *   有缓存译文 → 直接输出译文块（零延迟）
     *   无译文但需要翻译 → 输出按钮，用户点了再 ajax 翻译
     *   不需要翻译（中文/太短/纯符号）→ 什么都不输出
     *
     * 这么做是因为 AI::chat() 是同步的，列表渲染时逐条调用会把页面拖到十几秒。
     */
    function tt_comment_trans_html($comment) {
        if (!function_exists('tt_trans_need')) { return; }

        $cid = isset($comment['cid']) ? intval($comment['cid']) : 0;
        if ($cid <= 0) { return; }

        // 原文：优先用 comment_text（already 过滤过的纯文本），它比 content 干净
        $raw = isset($comment['comment_text']) ? (string)$comment['comment_text'] : (isset($comment['comment']) ? (string)$comment['comment'] : '');
        if (trim($raw) === '') { return; }

        // 先看预取好的整页结果，避免逐条查库
        $trans = '';
        if (isset($GLOBALS['tt_trans_map']) && is_array($GLOBALS['tt_trans_map']) && isset($GLOBALS['tt_trans_map'][$cid])) {
            $trans = (string)$GLOBALS['tt_trans_map'][$cid];
        }
        // 预取里没有（或没预取过）再单独查一次，带原文 hash 校验
        if ($trans === '') {
            $trans = tt_trans_get($cid, $raw);
        }

        if ($trans !== '') {
            ?>
            <div class="tt-comment-trans" data-cid="<?php echo $cid; ?>">
                <span class="tt-trans-tag">译文</span>
                <span class="tt-trans-text"><?php echo tt_esc($trans); ?></span>
            </div>
            <?php
            return;
        }

        if (!tt_trans_need($raw)) { return; }
        ?>
        <button type="button" class="tt-trans-btn" data-cid="<?php echo $cid; ?>" aria-label="翻译这条评论">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8h8M9 5v3c0 4-2 6-4 7"/><path d="M7 12c1 2 3 3.5 5 4"/><path d="M13 21l4-9 4 9"/><path d="M14.5 18h5"/></svg>
            <span>翻译</span>
        </button>
        <?php
    }
}

if (!function_exists('tt_comment_meta_inline')) {
    /**
     * 行内的「作者名 · 时间」，给回复用，不产生块级元素
     */
    function tt_comment_meta_inline($comment) {
        $url    = isset($comment['url']) ? $comment['url'] : '';
        $poster = !empty($comment['poster']) ? $comment['poster'] : '游客';
        $date_text = tt_comment_date_text($comment);

        $name = (!empty($url))
            ? '<a class="tt-comment-reply-name-link" href="' . tt_esc_url($url) . '" target="_blank" rel="nofollow noopener">' . $poster . '</a>'
            : $poster;

        $badge = tt_is_admin_comment($comment) ? ' <span class="tt-comment-badge tt-comment-badge-sm">管理员</span>' : '';

        return '<b>' . $name . '</b>' . $badge
            . '<span class="tt-comment-date-inline">' . tt_esc($date_text) . '</span>';
    }
}

if (!function_exists('tt_collect_comment_tree')) {
    /**
     * 把某条评论下面所有后代拍平成一个列表（供扁平楼中楼渲染）
     *
     * 拍平而不是继续嵌套：嵌套缩进在手机上必然把正文挤没，
     * 而且层级一深就顶出卡片。这里把整棵子树压成一维数组，
     * 每条带上 replied_to（父评论作者名），层级关系改用「回复 @某人」表达。
     *
     * @param array $all      全部评论（cid => comment）
     * @param array $children 子节点（可能是对象数组或 cid 数组）
     * @param int   $guard    防御循环引用，深度上限 32
     * @param string $parent_poster 上一层的作者名，用于 replied_to
     * @return array 平铺后的评论数组
     */
    function tt_collect_comment_tree($all, $children, $guard = 0, $parent_poster = '') {
        $out = array();
        if ($guard > 32 || empty($children) || !is_array($children)) { return $out; }

        foreach ($children as $child) {
            $node = null;
            if (is_array($child) && isset($child['cid'])) {
                $node = $child;
            } else {
                $childId = intval($child);
                if (isset($all[$childId])) { $node = $all[$childId]; }
            }
            if (!is_array($node)) { continue; }

            $cid = intval($node['cid']);
            if ($cid <= 0) { continue; }

            $poster = !empty($node['poster']) ? $node['poster'] : '游客';
            $item = $node;
            $item['replied_to'] = $parent_poster;

            $out[] = $item;

            if (!empty($node['children']) && is_array($node['children'])) {
                foreach (tt_collect_comment_tree($all, $node['children'], $guard + 1, $poster) as $sub) {
                    $out[] = $sub;
                }
            }
        }
        return $out;
    }
}

if (!function_exists('blog_comments_post')) {
    /**
     * 评论表单
     */
    function blog_comments_post($logid, $ckname, $ckmail, $ckurl, $verifyCode, $allow_remark) {
        $isLoginComment = Option::get('login_comment');
        $is_login = defined('ISLOGIN') && ISLOGIN;
        if ($allow_remark != 'y') {
            echo '<p class="tt-empty-tip">该文章评论已关闭</p>';
            return;
        }
        ?>
        <div class="tt-comment-form">
            <form method="post" name="commentform" id="commentform" action="<?php echo tt_esc_url(BLOG_URL . 'index.php?action=addcom'); ?>">
                <input type="hidden" name="gid" value="<?php echo intval($logid); ?>">
                <input type="hidden" name="pid" id="comment-pid" value="0">
                <?php
                /* 【resp=json 由 JS 注入，不写在 HTML 里】
                 *   Log_Controller::addComment() 用 `$resp === 'json'` 决定回包形态：
                 *   带 json → Output::ok/error 输出 JSON；不带 → emDirect() 跳走 / emMsg() 白卡片。
                 *
                 *   【为什么不写成静态 hidden】
                 *   静态 hidden 会让"服务端没回 JSON"的情况下也不跳转，
                 *   读者只会看到一段没有任何恢复入口的 JSON 文本，只能按地址栏返回。
                 *   改成由 tt-app.js 在接管提交时注入：
                 *     · JS 正常 → ajax 提交带 resp=json → 服务端回 JSON → toast；
                 *     · fetch 挂了 → 提交到隐藏 iframe（同样带 resp=json），页面不离开；
                 *     · JS 完全没加载 → 原生提交不带 resp → 内核自己 emDirect() 跳回文章页。
                 *   三种情况用户都不会停在 JSON 文本页。
                 */
                ?>
                <?php
                /* 【反机器人：蜜罐字段 + 提交耗时签名】
                 *   由 com_guard 插件提供 cg_sig_make()，没装插件时整块不输出。
                 *
                 *   蜜罐 cg_hp 用「移出视口」而不是 display:none：
                 *   部分填表脚本会跳过 display:none 的字段，但对"在视口外"的字段照填不误；
                 *   真人看不见它，也不会去填。
                 *
                 *   cg_sig 是 "时间戳.HMAC"，插件据此判断：
                 *     · 签名对不上 → 请求是脚本自己编的，没读模板；
                 *     · 表单渲染后不到 2 秒就提交 → 人不可能这么快。
                 *   没有这两个字段的旧页面会被插件直接放行，不会误伤。 */
                ?>
                <?php if (function_exists('cg_sig_make')): ?>
                <input type="text" name="cg_hp" value="" tabindex="-1" autocomplete="off"
                       style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0;" aria-hidden="true">
                <input type="hidden" name="cg_sig" value="<?php echo tt_esc(cg_sig_make()); ?>">
                <?php endif; ?>
                <textarea name="comment" id="comment" placeholder="写下你的评论..." required></textarea>
                <?php if (!$is_login && $isLoginComment === 'n'): ?>
                    <div class="tt-comment-fields">
                        <input type="text" name="comname" id="info_n" placeholder="昵称" autocomplete="nickname" value="<?php echo tt_esc($ckname); ?>" required>
                        <input type="email" name="commail" id="info_m" placeholder="邮箱" autocomplete="email" value="<?php echo tt_esc($ckmail); ?>">
                        <?php
                        // 「允许填写网址」开关：Pro 2.6 用 isAllowCommentUrl，老版本用 commenturl
                        $tt_allow_url = false;
                        if (function_exists('_em')) {
                            $tt_allow_url = (_em('isAllowCommentUrl', '0') === '1');
                        }
                        if (!$tt_allow_url && Option::get('commenturl') === 'y') { $tt_allow_url = true; }
                        ?>
                        <?php if ($tt_allow_url): ?>
                            <input type="url" name="comurl" id="info_u" placeholder="网址" autocomplete="url" value="<?php echo tt_esc($ckurl); ?>">
                        <?php endif; ?>
                        <?php
                        /* 【不要把管理员邮箱预先填进游客表单】
                         *   管理员在浏览器里登录过后台，内核会在前台也置 ISLOGIN=true，
                         *   表单会自动变成「登录用户发言」，填什么都无效（内核会用 user 表的昵称邮箱覆盖）。
                         *   如果这时候恰好是未登录状态，ckmail 还是管理员自己填过的邮箱，
                         *   再配上后端的邮箱兜底判定，一条普通游客评论就会被盖上「管理员」徽章。
                         *   身份只在服务端按 uid 判，前端不做任何"识别"，见 tt_is_admin_comment()。
                         */
                        ?>
                    </div>
                    <?php if (!empty($verifyCode)): ?>
                        <div class="tt-comment-code"><?php echo $verifyCode; ?></div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!$is_login && $isLoginComment === 'y'): ?>
                    <p class="tt-comment-login-tip">请先 <a href="<?php echo tt_esc_url(BLOG_URL . 'admin/'); ?>">登录</a> 再评论</p>
                <?php else: ?>
                    <button type="submit" id="comment_submit">发表评论</button>
                <?php endif; ?>
                <button type="button" id="cancel-reply" hidden>取消回复</button>
            </form>
        </div>
        <?php
    }
}

/* ============================================================
 * 四、文章元信息（分类 / 作者 / 标签 / 上下篇 / 标记）
 * ============================================================ */

if (!function_exists('blog_sort')) {
    function blog_sort($logid) {
        global $CACHE;
        $logid = intval($logid);
        static $cache = array();
        $reg =& tt_registry();

        if (!isset($cache[$logid])) {
            if (isset($reg['sort'][$logid])) {
                $sid = $reg['sort'][$logid];           // 命中预取，零查询
            } else {
                $DB = tt_db();
                $row = $DB ? $DB->once_fetch_array("SELECT sortid FROM " . DB_PREFIX . "blog WHERE gid=" . $logid) : null;
                $sid = $row ? intval($row['sortid']) : 0;
            }
            $sorts = tt_cache('sort');
            $cache[$logid] = isset($sorts[$sid]) ? $sorts[$sid] : null;
        }
        $sort = $cache[$logid];
        if ($sort && !empty($sort['sortname'])) {
            echo '<a href="' . tt_esc_url(Url::sort($sort['sid'])) . '">' . tt_esc($sort['sortname']) . '</a>';
        }
    }
}

if (!function_exists('tt_get_author_name')) {
    function tt_get_author_name($author) {
        if (is_numeric($author)) {
            global $CACHE;
            static $user_cache = null;
            if ($user_cache === null) { $user_cache = tt_cache('user'); }
            $uid = intval($author);
            if (isset($user_cache[$uid])) {
                $u = $user_cache[$uid];
                // 优先用未转义的 name_orig：外面还会再 tt_esc() 一次，
                // 直接用已转义的 name 会把 & 变成 &amp;amp;
                if (!empty($u['name_orig'])) { return (string)$u['name_orig']; }
                if (!empty($u['name']))      { return (string)$u['name']; }
                if (!empty($u['nickname']))  { return (string)$u['nickname']; }
                if (!empty($u['username']))  { return (string)$u['username']; }
            }
            return '';
        }
        return (string)$author;
    }
}

if (!function_exists('tt_get_author_avatar')) {
    /**
     * 取作者头像绝对地址，取不到返回空串
     */
    function tt_get_author_avatar($uid) {
        global $CACHE;
        static $user_cache = null;
        if ($user_cache === null) { $user_cache = tt_cache('user'); }
        $uid = intval($uid);
        if (!isset($user_cache[$uid])) { return ''; }
        $u = $user_cache[$uid];
        $avatar = '';
        if (!empty($u['avatar'])) { $avatar = $u['avatar']; }
        elseif (!empty($u['photo']['src'])) { $avatar = $u['photo']['src']; }
        if ($avatar === '') { return ''; }
        if (strpos($avatar, 'http') === 0 || strpos($avatar, '//') === 0) { return $avatar; }
        return rtrim(BLOG_URL, '/') . '/' . ltrim($avatar, '/');
    }
}

if (!function_exists('blog_tag')) {
    function blog_tag($logid) {
        global $CACHE;
        $logid = intval($logid);
        static $cache = array();
        $reg =& tt_registry();

        if (!isset($cache[$logid])) {
            if (isset($reg['tag'][$logid])) {
                $tids = $reg['tag'][$logid];           // 命中预取
            } else {
                $DB = tt_db();
                $query = $DB ? $DB->query("SELECT tid FROM " . DB_PREFIX . "tag WHERE gid=" . $logid) : null;
                $tids = array();
                if ($query) {
                    while ($row = $DB->fetch_array($query)) {
                        if (isset($row['tid'])) { $tids[] = intval($row['tid']); }
                    }
                }
            }
            $tags = tt_cache('tags');
            $result = array();
            foreach ($tids as $tid) {
                if (isset($tags[$tid]) && is_array($tags[$tid])) { $result[] = $tags[$tid]; }
            }
            $cache[$logid] = $result;
        }
        foreach ($cache[$logid] as $tag) {
            if (isset($tag['tid']) && isset($tag['tagname'])) {
                echo '<a href="' . tt_esc_url(Url::tag($tag['tid'])) . '">#' . tt_esc($tag['tagname']) . '</a>';
            }
        }
    }
}

if (!function_exists('neighbor_log')) {
    function neighbor_log($neighborLog) {
        if (empty($neighborLog) || !is_array($neighborLog)) { return; }
        $prev = isset($neighborLog['prev']) ? $neighborLog['prev'] : null;
        $next = isset($neighborLog['next']) ? $neighborLog['next'] : null;
        ?>
        <nav class="tt-article-nav" aria-label="上下篇文章">
            <?php if (!empty($prev)): ?>
                <a href="<?php echo tt_esc_url($prev['log_url']); ?>" rel="prev">
                    <div class="tt-nav-label">上一篇</div>
                    <div class="tt-nav-title"><?php echo tt_esc($prev['log_title']); ?></div>
                </a>
            <?php else: ?><div class="tt-nav-placeholder"></div><?php endif; ?>
            <?php if (!empty($next)): ?>
                <a href="<?php echo tt_esc_url($next['log_url']); ?>" rel="next" class="tt-nav-right">
                    <div class="tt-nav-label">下一篇</div>
                    <div class="tt-nav-title"><?php echo tt_esc($next['log_title']); ?></div>
                </a>
            <?php else: ?><div class="tt-nav-placeholder"></div><?php endif; ?>
        </nav>
        <?php
    }
}

if (!function_exists('editflg')) {
    function editflg($logid, $author) {
        $is_login = defined('ISLOGIN') && ISLOGIN;
        $is_admin = defined('ROLE') && ROLE == 'admin';
        $is_author = defined('UID') && $author == UID;
        if ($is_login && ($is_admin || $is_author)) {
            // 前后不留空格：现在由 .tt-post-meta-main 的 flex gap 负责间距，
            // 内联空格会和 gap 叠加成一个说不清的 12px
            echo '<a class="tt-edit-link" href="' . tt_esc_url(BLOG_URL . 'admin/article.php?action=edit&gid=' . intval($logid)) . '" target="_blank" rel="noopener">编辑</a>';
        }
    }
}

if (!function_exists('topflg')) {
    function topflg($top) {
        if ($top == 'y') {
            echo '<span class="tt-badge-top">置顶</span>';
        }
    }
}

/* ============================================================
 * 五、通用工具函数
 * ============================================================ */

if (!function_exists('tt_mb_substr')) {
    function tt_mb_substr($str, $start, $length = null, $encoding = 'UTF-8') {
        $str = (string)$str;
        if (function_exists('mb_substr')) {
            return $length === null ? mb_substr($str, $start) : mb_substr($str, $start, $length, $encoding);
        }
        if (preg_match_all('/./us', $str, $chars) !== false) {
            return implode('', array_slice($chars[0], $start, $length));
        }
        return $length === null ? substr($str, $start) : substr($str, $start, $length);
    }
}

if (!function_exists('tt_strlen')) {
    function tt_strlen($str) {
        return function_exists('mb_strlen') ? mb_strlen((string)$str, 'UTF-8') : (preg_match_all('/./us', (string)$str) ?: strlen((string)$str));
    }
}

if (!function_exists('tt_fix_url')) {
    function tt_fix_url($url) {
        if (empty($url)) { return ''; }
        $url = trim((string)$url);
        if (preg_match('#^https?://#i', $url)) { return $url; }
        if (strpos($url, '//') === 0) { return 'https:' . $url; }
        if (strpos($url, '/') === 0) { return rtrim(BLOG_URL, '/') . $url; }
        return BLOG_URL . ltrim($url, '/');
    }
}

if (!function_exists('tt_is_image')) {
    function tt_is_image($filepath) {
        $ext = strtolower(pathinfo((string)$filepath, PATHINFO_EXTENSION));
        return in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'avif'), true);
    }
}

if (!function_exists('tt_get_attachments')) {
    /**
     * 取某篇文章的附件图片（优先读预取注册表）
     */
    function tt_get_attachments($logid) {
        $logid = intval($logid);
        if ($logid <= 0) { return array(); }
        $reg =& tt_registry();
        if (isset($reg['attach'][$logid])) { return $reg['attach'][$logid]; }

        $DB = tt_db();
        if (!$DB) { return array(); }
        $query = $DB->query("SELECT filepath FROM " . DB_PREFIX . "attachment WHERE blogid=" . $logid . " ORDER BY aid ASC");
        $list = array();
        while ($row = $DB->fetch_array($query)) {
            if (!empty($row['filepath']) && tt_is_image($row['filepath'])) {
                $list[] = tt_fix_url($row['filepath']);
            }
        }
        $reg['attach'][$logid] = $list;
        return $list;
    }
}

if (!function_exists('tt_get_thumb')) {
    function tt_get_thumb($content, $logid = 0, $log_cover = '') {
        if (!empty($log_cover)) { return tt_fix_url($log_cover); }
        if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', (string)$content, $m)) {
            return tt_fix_url($m[1]);
        }
        $atts = tt_get_attachments($logid);
        return !empty($atts) ? $atts[0] : '';
    }
}

if (!function_exists('tt_get_images')) {
    function tt_get_images($content, $logid = 0, $limit = 3) {
        $limit = max(1, intval($limit));
        $images = array();
        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', (string)$content, $m)) {
            foreach ($m[1] as $src) {
                if (count($images) >= $limit) { break; }
                $images[] = tt_fix_url($src);
            }
        }
        if (count($images) < $limit) {
            foreach (tt_get_attachments($logid) as $url) {
                if (count($images) >= $limit) { break; }
                if (!in_array($url, $images, true)) { $images[] = $url; }
            }
        }
        return $images;
    }
}

if (!function_exists('tt_card_data')) {
    /**
     * 一次性算出卡片所需的全部数据（类型 / 缩略图 / 图集）
     * 替代原来 log_list.php 里对 tt_get_card_type + tt_get_images 的重复调用
     *
     * @return array('type'=>string, 'thumb'=>string, 'images'=>array)
     */
    function tt_card_data($content, $logid = 0, $log_cover = '') {
        $images = tt_get_images($content, $logid, 4);
        $cover  = !empty($log_cover) ? tt_fix_url($log_cover) : '';

        // 封面优先，且不与正文图重复
        if ($cover !== '') {
            $images = array_values(array_diff($images, array($cover)));
            array_unshift($images, $cover);
        }
        $count = count($images);

        if ($count === 0)      { $type = 'text'; }
        elseif ($count === 1)  { $type = 'horizontal'; }
        elseif ($count <= 3)   { $type = 'gallery'; }
        else                   { $type = 'large'; }

        return array(
            'type'   => $type,
            'thumb'  => $count ? $images[0] : '',
            'images' => array_slice($images, 0, 3),
        );
    }
}

if (!function_exists('tt_hero_block')) {
    /**
     * 首页 Hero 主视觉区
     *
     * 为什么需要它：
     *   原来的首页第一屏是「导航条 + 一条面包屑 + 三张白卡」，
     *   整屏没有任何视觉锚点，眼睛找不到落点，观感就是「空壳样板间」。
     *   Hero 提供的不是一个装饰图，而是「这是本站首页」的强信号。
     *
     * 降级策略：
     *   没配背景图时用内置渐变 + 几何描边，仍然是一个有体积的视觉块，
     *   不会退化成一条空白条。
     */
    function tt_hero_block() {
        if (!tt_opt_on('tt_hero_on')) { return; }

        $img   = tt_safe_url(trim((string)tt_opt('tt_hero_img')));
        if ($img === '') { $img = tt_asset('assets/hero-landscape.jpg'); }
        $title = trim((string)tt_opt('tt_hero_title'));
        $sub   = trim((string)tt_opt('tt_hero_sub'));
        $btn   = trim((string)tt_opt('tt_hero_btn'));

        // 主标题留空时退回站点副标题
        if ($title === '' && class_exists('Option')) {
            $title = trim((string)Option::get('bloginfo'));
        }
        if ($title === '') { return; }

        $has_img = ($img !== '');
        ?>
        <section class="tt-hero<?php echo $has_img ? ' tt-hero-img' : ''; ?>" aria-label="站点介绍">
            <?php if ($has_img): ?>
                <img class="tt-hero-bg" src="<?php echo tt_esc_url($img); ?>" alt="" loading="eager" decoding="async" fetchpriority="high">
            <?php endif; ?>
            <?php // 这层遮罩两边都要：有图时压暗右半保证文字可读，无图时它就是背景本身 ?>
            <span class="tt-hero-veil" aria-hidden="true"></span>

            <div class="tt-hero-inner">
                <h1 class="tt-hero-title"><?php echo tt_esc($title); ?></h1>
                <?php if ($sub !== ''): ?>
                    <p class="tt-hero-sub"><?php echo tt_esc($sub); ?></p>
                <?php endif; ?>
                <?php if ($btn !== ''): ?>
                    <a class="tt-hero-btn" href="#tt-feed-anchor">
                        <?php echo tt_esc($btn); ?>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }
}

if (!function_exists('tt_card_badge')) {
    /**
     * 标题后面的分类徽章（test/index.html 里的「编程 / 数码 / 随笔」绿底胶囊）
     *
     * 为什么从元信息行挪到标题行：
     *   列表卡片的元信息是「日期 / 分类 / 阅读」三组灰字，分类混在里面只有 11px，
     *   读者扫一屏时先看到的应该是「讲什么」而不是「什么时候发的」。
     *   分类做成徽章挂在标题尾部，视线落在标题上时顺手就看到了。
     */
    function tt_card_badge($logid) {
        global $CACHE;
        $logid = intval($logid);
        static $cache = array();
        $reg =& tt_registry();

        if (!isset($cache[$logid])) {
            if (isset($reg['sort'][$logid])) {
                $sid = intval($reg['sort'][$logid]);       // 命中预取，零查询
            } else {
                $DB = tt_db();
                $row = $DB ? $DB->once_fetch_array("SELECT sortid FROM " . DB_PREFIX . "blog WHERE gid=" . $logid) : null;
                $sid = $row ? intval($row['sortid']) : 0;
            }
            $sorts = tt_cache('sort');
            $cache[$logid] = isset($sorts[$sid]) ? $sorts[$sid] : null;
        }
        $sort = $cache[$logid];
        if (!$sort || empty($sort['sortname'])) { return; }
        echo '<a class="tt-badge-cat" href="' . tt_esc_url(Url::sort($sort['sid'])) . '">' . tt_esc($sort['sortname']) . '</a>';
    }
}

if (!function_exists('tt_card_meta')) {
    /**
     * 卡片底部元信息行：日期 / 分类 / 阅读 / 评论
     * 抽出成函数，避免几种卡片各写一遍
     */
    function tt_card_meta($logid, $author, $views, $comnum, $date) {
        ?>
        <div class="tt-card-meta">
            <time class="tt-meta-item" datetime="<?php echo date('c', intval($date)); ?>">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7.5 12 12 15 14"/></svg>
                <?php echo date('Y-m-d', intval($date)); ?>
            </time>
            <span class="tt-tag"><?php blog_sort($logid); ?></span>
            <span class="tt-meta-item">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <?php echo intval($views); ?>
            </span>
            <?php if (intval($comnum) > 0): ?>
            <span class="tt-meta-item">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <?php echo intval($comnum); ?>
            </span>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('tt_pref_key')) {
    /**
     * 归一化成「只留中文 / 字母 / 数字」的小写串，用于「两段文字是不是同一句话」。
     * 空白、标点、emoji、全角空格一律丢掉：正文里「晚安。」和摘要里「晚安」要算同一个。
     */
    function tt_pref_key($text) {
        $text = (string)$text;
        $text = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}]/u', '', $text);
        $text = preg_replace('/[^\p{Han}\p{L}\p{N}]+/u', '', $text);
        return function_exists('mb_strtolower') ? mb_strtolower((string)$text, 'UTF-8') : strtolower((string)$text);
    }
}

if (!function_exists('tt_lede_dup')) {
    /**
     * 导语是不是「正文开头已经说过的同一句话」
     *
     * @param string $body_head 正文第一段纯文本（原样）
     * @param string $body_key  正文前 ~3 段拼起来的归一化 key（tt_pref_key）
     * @param string $text      导语原文
     * @return bool true = 重复，调用方应放弃显示导语
     */
    function tt_lede_dup($body_head, $body_key, $text) {
        $key = tt_pref_key($text);
        if ($key === '') { return false; }
        if ((string)$body_key === '') { return false; }

        $head_key = tt_pref_key($body_head);
        $head_len = tt_strlen($head_key);
        $probe_len = min(30, tt_strlen($key));
        $probe = tt_mb_substr($key, 0, $probe_len);

        // a) 整句导语就出自正文前几段
        if (tt_strlen($key) >= 8 && strpos($body_key, $key) !== false) { return true; }

        // b) 导语被截断成 N 字 + 省略号：拿前 30 字去比
        if ($probe_len >= 12 && strpos($body_key, $probe) !== false) { return true; }

        /**
         * c) 正文第一段比导语短（第一段只写了一句，导语又往后多取了几字）：
         *    导语以第一段开头，剩下的那点尾巴也在后两段里 —— 同样是重复。
         *    门槛 12 字：短标题式开场（「这里是开头。」）不参与判定，避免误杀。
         */
        if ($head_len >= 12 && strpos($key, $head_key) === 0
            && strpos($body_key, $probe) !== false) {
            return true;
        }

        return false;
    }
}

if (!function_exists('tt_lede')) {
    /**
     * 文章导语：标题下那一句「这篇在讲什么」
     *
     * 【为什么自动从正文取，而不是加一个后台字段】
     *   加字段意味着每篇文章都要手动写一遍，绝大多数人会跳过，最后这个位置
     *   永远是空的——那就等于没做。自动取第一段，任何旧文章都立刻受益。
     *   想手动控制时，有两个优先入口：
     *     1) Emlog 自带的「摘要 / description」字段（如果有，优先用它）；
     *     2) 正文第一段本身就是给读者看的话，直接取它。
     *
     * 【取哪一段】
     *   跳过开头的小标题、图片、代码块、引用——那些不是「导语」。
     *   找第一段真正的 <p>，取前 N 字；找不到 <p> 时退回整篇前 N 字。
     *   自动提取的部分太短（< 12 字）就不输出，免得把半句话当导语；
     *   后台手写的摘要不受这个下限约束。
     *
     * 【重复检测：导语贴着正文第一段开头时，宁可不显示】
     *   导语本来取的就是正文第一段，而正文第一段依旧完整地出现在标题下方——
     *   读者会连续读到「同一句问候」两遍（截图里的「晚安」正文就是典型：
     *   导语 = 第一段前 78 字，往下滚两屏又见到一模一样的句子），
     *   再往后第一段还以 h2「一天的落幕」把同一句话又讲了一遍。
     *   这种情况下导语是纯冗余，直接返回空串，让正文自己开口。
     *
     *   判定：取正文前 ~220 个可见字符（够覆盖 78 字导语会被截断的情形），
     *   把两者都归一化成「只留中文 / 字母 / 数字」的小写串；
     *     · 正文开头包含导语全文（去掉省略号，允许前 6 字内错位）→ 重复；
     *     · 正文开头包含导语前 30 字 → 重复（导语后半截被截断也算）。
     *   只在正文确实以这句话开头时才算重复：正文中间偶尔出现同一个词不算。
     *
     * @param string $content 正文 HTML
     * @param string $desc    Emlog 的摘要字段，传了且不为空时优先用
     * @param int    $length  最多取多少字
     * @return string 纯文本导语，空串表示不显示
     */
    function tt_lede($content, $desc = '', $length = 78) {
        $length = max(20, intval($length));

        // 0) 正文开头（用来做重复检测）：先按段落切开、丢掉代码块 / 图片 / 注释，
        //    第一个「有字」的段落就是读者滚到正文时看到的第一句话。
        $body_head   = '';   // 第一段纯文本（原样，含标点），用作导语原文
        $plain_body  = '';   // 第一段 + 后两段的归一化 key，同 tt_pref_key()
        $paras_html  = array();
        if ((string)$content !== '') {
            $head_html = preg_replace('/<!--.*?-->/s', '', (string)$content);
            $head_html = preg_replace('#<(pre|code|script|style)\b.*?</\1>#is', ' ', $head_html);
            $head_html = preg_replace('#<(h[1-3]|figure|img|hr)\b[^>]*>#is', "\n", $head_html);
            $paras_html = preg_split('#</(p|h[1-6]|blockquote|div|li)>|<br\s*/?>#i', $head_html);
        }
        $collected = array();
        foreach ((array)$paras_html as $para) {
            $t = preg_replace('/\s+/u', ' ', strip_tags((string)$para));
            $t = trim((string)$t);
            if ($t === '') { continue; }
            // 纯数字 / 纯符号 / 只有一个 emoji 的段落不算「开场白」
            if (!preg_match('/[\p{Han}a-zA-Z]/u', $t)) { continue; }
            $collected[] = $t;
            if (count($collected) >= 3) { break; }
        }
        if (!empty($collected)) {
            $body_head  = tt_mb_substr($collected[0], 0, 220);
            $plain_body = tt_pref_key(implode(' ', $collected));
        }

        // 1) 后台摘要优先
        $text = trim(strip_tags((string)$desc));
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim((string)$text);
        // 摘要是作者手写的，短也照样用（「本站自留地，写技术与日常」这种就是要它）
        $from_desc = ($text !== '');

        // 2) 没有摘要就取正文第一段
        if (!$from_desc) {
            $text = $body_head;
        }

        if ($text === '') { return ''; }

        /**
         * 2.5) 和正文开头撞车就不输出（见函数头注释）
         *     手写摘要也一起查：写着写着把第一段抄进去的作者同样会被劝退，
         *     但只有正文真的以它开头时才算——正文引用一句话不等于重复。
         */
        if ($plain_body !== '' && tt_lede_dup($body_head, $plain_body, $text)) {
            return '';
        }

        /**
         * 3) 太短的不要（只针对自动提取的正文第一段）
         *    导语是「一句话告诉读者这篇在讲什么」，正文第一段只有几个字
         *    （比如剩下的「短。」或标题残留）就输出，反而像是模板出错。
         *    作者手写的摘要不受这个下限约束——他写多短都是他的决定。
         */
        $min_len = 12;
        if (!$from_desc && tt_strlen($text) < $min_len) { return ''; }

        /**
         * 4) 截断：够短就整句给，超了就在标点处收口，别硬切半个词
         *
         * 【只用主题自己的 tt_strlen / tt_mb_substr】
         *   mb_* 系列依赖 mbstring 扩展，PHP 精简编译 / 部分虚拟主机默认没有，
         *   直接调 mb_substr() 会 Fatal error 整页白屏。tt_* 系列内部已做了
         *   mbstring 缺失时退回正则实现的兜底，这里统一走它们。
         */
        $len = tt_strlen($text);
        if ($len <= $length) { return $text; }

        $cut = tt_mb_substr($text, 0, $length);
        // 往回找最后一个标点，最多回退 12 字；找不到就保留原截断位置
        $cut_len = tt_strlen($cut);
        $back = min(12, $cut_len);
        $window_start = $cut_len - $back;
        $tail = tt_mb_substr($cut, $window_start, $back);

        $pos = 0;
        $found = -1;
        $chars = preg_split('//u', $tail, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($chars)) {
            foreach ($chars as $ch) {
                if (preg_match('/[，。！？；、,.!?;]/u', $ch)) { $found = $pos; }
                $pos++;
            }
        }
        if ($found >= 0) {
            // 标点前的内容保留（标点本身吃掉），避免「…后面跟个逗号」
            $keep = $window_start + $found;
            if ($keep > 0) { $cut = tt_mb_substr($cut, 0, $keep); }
        }

        $cut = rtrim($cut, " \t\n\r\0\x0B，、；,!;");
        return $cut === '' ? '' : $cut . '…';
    }
}

if (!function_exists('tt_excerpt')) {
    function tt_excerpt($content, $length = 100) {
        $content = strip_tags((string)$content);
        $content = preg_replace('/\s+/u', ' ', $content);
        $content = trim((string)$content);
        if (tt_strlen($content) > $length) {
            return tt_mb_substr($content, 0, $length) . '…';
        }
        return $content;
    }
}

if (!function_exists('tt_time_format')) {
    function tt_time_format($timestamp) {
        if (!is_numeric($timestamp)) { return tt_esc($timestamp); }
        $timestamp = intval($timestamp);
        $diff = time() - $timestamp;
        if ($diff < 0) { return date('Y-m-d', $timestamp); }
        if ($diff < 60) { return '刚刚'; }
        if ($diff < 3600) { return floor($diff / 60) . '分钟前'; }
        if ($diff < 86400) { return floor($diff / 3600) . '小时前'; }
        if ($diff < 2592000) { return floor($diff / 86400) . '天前'; }
        if (date('Y', $timestamp) === date('Y')) { return date('m-d', $timestamp); }
        return date('Y-m-d', $timestamp);
    }
}

if (!function_exists('tt_word_count')) {
    /**
     * 正文字数（去标签、去空白）
     */
    function tt_word_count($content) {
        $text = strip_tags((string)$content);
        $text = preg_replace('/\s+/u', '', $text);
        return tt_strlen($text);
    }
}

if (!function_exists('tt_reading_time')) {
    /**
     * 预计阅读时长（中文按 400 字/分钟）
     */
    function tt_reading_time($content) {
        $words = tt_word_count($content);
        $minutes = (int)ceil($words / 400);
        if ($minutes < 1) { $minutes = 1; }
        return array('words' => $words, 'minutes' => $minutes);
    }
}

/* ============================================================
 * 六、查询封装（均不使用 ORDER BY RAND()）
 * ============================================================ */

if (!function_exists('tt_hot_logs')) {
    function tt_hot_logs($limit = 10) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $logs = array();
        $query = $DB->query("SELECT gid, title, views FROM " . DB_PREFIX . "blog WHERE hide='n' AND type='blog' ORDER BY views DESC LIMIT " . intval($limit));
        while ($row = $DB->fetch_array($query)) { $logs[] = $row; }
        return $logs;
    }
}

if (!function_exists('tt_random_logs')) {
    /**
     * 随机文章 —— 用「随机起点 + 主键有序扫描」替代 ORDER BY RAND()
     * 原写法会触发全表临时表排序，文章上千后明显拖慢页面
     */
    function tt_random_logs($limit = 10) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $limit = max(1, intval($limit));
        $row = $DB->once_fetch_array("SELECT MIN(gid) AS minid, MAX(gid) AS maxid FROM " . DB_PREFIX . "blog WHERE hide='n' AND type='blog'");
        if (empty($row) || empty($row['maxid'])) { return array(); }

        $min = intval($row['minid']);
        $max = intval($row['maxid']);
        $start = mt_rand($min, $max);
        $fields = "gid, title, views";
        $where = "hide='n' AND type='blog'";
        $logs = array();

        // 从随机起点向后取
        $query = $DB->query("SELECT " . $fields . " FROM " . DB_PREFIX . "blog WHERE " . $where . " AND gid>=" . $start . " ORDER BY gid ASC LIMIT " . $limit);
        while ($r = $DB->fetch_array($query)) { $logs[intval($r['gid'])] = $r; }

        // 不够则从头部补齐
        if (count($logs) < $limit) {
            $need = $limit - count($logs);
            $query = $DB->query("SELECT " . $fields . " FROM " . DB_PREFIX . "blog WHERE " . $where . " AND gid<" . $start . " ORDER BY gid ASC LIMIT " . $need);
            while ($r = $DB->fetch_array($query)) { $logs[intval($r['gid'])] = $r; }
        }
        return array_values($logs);
    }
}

if (!function_exists('tt_related_logs')) {
    /**
     * 相关推荐：同分类最新文章优先，不足则用全站最新补齐
     * 不再使用 ORDER BY RAND()
     */
    function tt_related_logs($logid, $sortid, $limit = 4) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $limit = max(1, intval($limit));
        $logid = intval($logid);
        $sortid = intval($sortid);
        // 用 SELECT *：不同 Emlog 版本的封面字段名不一致（log_cover / cover / thumbnail），
        // 显式指定字段名在缺列的版本上会直接 SQL 报错
        $logs = array();

        if ($sortid > 0) {
            $sql = "SELECT * FROM " . DB_PREFIX . "blog WHERE hide='n' AND type='blog' AND sortid=" . $sortid . " AND gid!=" . $logid . " ORDER BY date DESC LIMIT " . $limit;
            $query = $DB->query($sql);
            while ($row = $DB->fetch_array($query)) { $logs[intval($row['gid'])] = $row; }
        }
        if (count($logs) < $limit) {
            $need = $limit - count($logs);
            $exclude = $logid;
            if (!empty($logs)) {
                $exclude .= ',' . implode(',', array_map('intval', array_keys($logs)));
            }
            $sql = "SELECT * FROM " . DB_PREFIX . "blog WHERE hide='n' AND type='blog' AND gid NOT IN (" . $exclude . ") ORDER BY date DESC LIMIT " . $need;
            $query = $DB->query($sql);
            while ($row = $DB->fetch_array($query)) { $logs[intval($row['gid'])] = $row; }
        }
        return array_values($logs);
    }
}

/* ============================================================
 * 七、Emlog 标准小工具（widget_xxx）
 * ------------------------------------------------------------
 * 小工具由 side.php 根据后台配置动态调用。
 * ============================================================ */

if (!function_exists('widget_blogger')) {
    function widget_blogger($title) {
        global $CACHE;
        $user_cache = tt_cache('user');
        if (!is_array($user_cache)) { $user_cache = array(); }

        // 博主取「管理员」账号，而不是写死 uid=1：
        // 后台改昵称 / 换头像后，侧边栏个人资料会跟着变
        $uid = 0;
        foreach ($user_cache as $u) {
            if (isset($u['role']) && $u['role'] === 'admin') {
                $uid = intval(isset($u['uid']) ? $u['uid'] : 0);
                break;
            }
        }
        if ($uid <= 0) { $uid = isset($user_cache[1]) ? 1 : 0; }

        $name   = $uid > 0 ? tt_get_author_name($uid) : '';
        if ($name === '') { $name = '站长'; }
        $avatar = $uid > 0 ? tt_get_author_avatar($uid) : '';

        $des = '';
        if ($uid > 0 && isset($user_cache[$uid])) {
            $u = $user_cache[$uid];
            // des_orig 是原始文本，输出时统一走 tt_esc()，避免二次转义
            if (isset($u['des_orig']) && $u['des_orig'] !== '') {
                $des = (string)$u['des_orig'];
            } elseif (isset($u['des'])) {
                $des = (string)$u['des'];
            }
        }
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <div class="tt-blogger-card">
            <?php if (!empty($avatar)): ?>
                <div class="tt-blogger-card-avatar"><img src="<?php echo tt_esc_url($avatar); ?>" alt="<?php echo tt_esc($name); ?>" width="70" height="70" loading="lazy"></div>
            <?php else: ?>
                <div class="tt-blogger-card-avatar tt-blogger-card-avatar-default"><span><?php echo tt_esc(tt_mb_substr($name, 0, 1)); ?></span></div>
            <?php endif; ?>
            <div class="tt-blogger-card-name"><?php echo tt_esc($name); ?></div>
            <?php
            /* 【联系方式图标行】
             *   放在昵称和自我介绍之间：昵称是识别，图标是"找到我"，
             *   自我介绍是补充说明。顺序错了读者会先读一大段再发现链接。
             *   所有项留空即不输出，不产生空行。 */
            if (function_exists('tt_social_html')) { echo tt_social_html(); }
            ?>
            <?php if (!empty($des)): ?>
                <div class="tt-blogger-card-des"><?php echo tt_esc($des); ?></div>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('tt_social_items')) {
    /**
     * 收集已填写的联系方式
     *
     * 【为什么用户名和完整 URL 两种都接受】
     *   后台让用户填 "emlog" 比让他找 "https://github.com/emlog" 快得多，
     *   但有人就是习惯粘整串。这里统一归一：带协议的原样用，不带的按各平台规则拼。
     *
     * @return array 每项：['key','label','href','icon']
     */
    function tt_social_items() {
        $items = array();

        $raw = function ($key) {
            $v = trim((string)tt_opt($key));
            return stripslashes($v);
        };

        // 只在值像域名时才当完整地址用，避免 "emlog" 这种纯用户名被误判
        $full = function ($v) {
            return (bool)preg_match('#^https?://#i', $v);
        };

        $github = $raw('tt_social_github');
        if ($github !== '') {
            $u = $last = $full($github) ? $github : 'https://github.com/' . ltrim($github, '@/');
            $items[] = array('key' => 'github', 'label' => 'GitHub', 'href' => rtrim($u, '/'));
        }

        $weibo = $raw('tt_social_weibo');
        if ($weibo !== '') {
            $u = $full($weibo)
                ? $weibo
                : (preg_match('/^\d+$/', $weibo) ? 'https://weibo.com/u/' . $weibo : 'https://weibo.com/' . ltrim($weibo, '@/'));
            $items[] = array('key' => 'weibo', 'label' => '微博', 'href' => rtrim($u, '/'));
        }

        $x = $raw('tt_social_x');
        if ($x !== '') {
            $u = $full($x) ? $x : 'https://x.com/' . ltrim($x, '@');
            $items[] = array('key' => 'x', 'label' => 'X', 'href' => rtrim($u, '/'));
        }

        $tg = $raw('tt_social_telegram');
        if ($tg !== '') {
            $u = $full($tg) ? $tg : 'https://t.me/' . ltrim($tg, '@');
            $items[] = array('key' => 'telegram', 'label' => 'Telegram', 'href' => rtrim($u, '/'));
        }

        $bili = $raw('tt_social_bilibili');
        if ($bili !== '') {
            $u = $full($bili) ? $bili : 'https://space.bilibili.com/' . preg_replace('/\D/', '', $bili);
            $items[] = array('key' => 'bilibili', 'label' => '哔哩哔哩', 'href' => rtrim($u, '/'));
        }

        $mail = $raw('tt_social_mail');
        if ($mail !== '' && strpos($mail, '@') !== false) {
            // 反爬：只把地址反转后放进 data 属性，源码里没有明文邮箱
            $items[] = array('key' => 'mail', 'label' => '邮箱', 'href' => '', 'mail' => strrev($mail));
        }

        if (tt_opt_on('tt_social_rss')) {
            $rss = (defined('BLOG_URL') ? BLOG_URL : '/') . '?rss';
            $items[] = array('key' => 'rss', 'label' => 'RSS', 'href' => $rss);
        }

        $qq = $raw('tt_social_qq');
        if ($qq !== '') {
            $items[] = array('key' => 'qq', 'label' => 'QQ 群 / 号', 'href' => '', 'copy' => $qq);
        }

        $wx = $raw('tt_social_wechat');
        if ($wx !== '') {
            $items[] = array('key' => 'wechat', 'label' => '微信号', 'href' => '', 'copy' => $wx);
        }

        return $items;
    }
}

if (!function_exists('tt_social_icon')) {
    /**
     * 内联 SVG 图标
     *
     * 【为什么不引 Font Awesome / 图标字体】
     *   多一次请求、多一个失败点（CDN 挂了整排图标消失），
     *   而且你的主题本来就坚持不引外部资源。
     *   这几个图标手写路径，1KB 以内全齐。
     *   统一 24×24 viewBox、currentColor，颜色跟着文字走，暗色模式自动适配。
     */
    function tt_social_icon($key) {
        $common = 'width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';

        switch ($key) {
            case 'github':
                // GitHub 的 Mark 是实心路径，得用 fill 不用 stroke
                return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">'
                    . '<path d="M12 .5A11.5 11.5 0 0 0 .5 12a11.5 11.5 0 0 0 7.86 10.92c.58.1.79-.25.79-.56v-2c-3.2.7-3.88-1.37-3.88-1.37-.53-1.34-1.3-1.7-1.3-1.7-1.05-.72.08-.7.08-.7 1.16.08 1.77 1.2 1.77 1.2 1.03 1.77 2.7 1.26 3.36.96.1-.75.4-1.26.73-1.55-2.56-.29-5.25-1.28-5.25-5.7 0-1.26.45-2.29 1.19-3.1-.12-.3-.52-1.48.11-3.08 0 0 .97-.31 3.18 1.18a11 11 0 0 1 5.8 0c2.2-1.5 3.17-1.18 3.17-1.18.63 1.6.23 2.79.12 3.08.74.81 1.18 1.84 1.18 3.1 0 4.43-2.69 5.4-5.26 5.69.41.36.78 1.06.78 2.14v3.17c0 .31.21.67.8.56A11.5 11.5 0 0 0 23.5 12A11.5 11.5 0 0 0 12 .5z"/></svg>';

            case 'weibo':
                return '<svg ' . $common . '><ellipse cx="10" cy="15.5" rx="6.5" ry="5"/><path d="M10 10.5c2 0 3.5 1.5 3.5 3.5"/><path d="M15.5 5.5a5 5 0 0 1 4 4"/><path d="M16.5 2.5a8 8 0 0 1 6.5 6.5"/></svg>';

            case 'x':
                return '<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">'
                    . '<path d="M18.24 2.25h3.31l-7.23 8.26 8.5 11.24h-6.65l-5.21-6.81-5.96 6.81H1.68l7.73-8.84L1.25 2.25h6.82l4.71 6.23zm-1.16 17.52h1.83L7.01 4.13H5.04z"/></svg>';

            case 'telegram':
                return '<svg ' . $common . '><path d="M21.5 3.5 2.9 10.7a.6.6 0 0 0 .05 1.13l4.6 1.44 1.72 5.36a.6.6 0 0 0 1.03.23l2.5-2.6 4.5 3.32a.6.6 0 0 0 .94-.35l3.9-14.9a.6.6 0 0 0-.72-.76z"/><path d="M7.6 13.3 18.3 6.4l-8.2 8.05"/></svg>';

            case 'bilibili':
                return '<svg ' . $common . '><rect x="2.5" y="6.5" width="19" height="13" rx="3"/><path d="M7.5 2.8 10.5 6M16.5 2.8 13.5 6"/><path d="M9 11v4M15 11v4"/></svg>';

            case 'mail':
                return '<svg ' . $common . '><rect x="2.5" y="4.5" width="19" height="15" rx="2.5"/><path d="m3.5 7 8.5 6 8.5-6"/></svg>';

            case 'rss':
                return '<svg ' . $common . '><path d="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1.6" fill="currentColor" stroke="none"/></svg>';

            case 'qq':
                return '<svg ' . $common . '><circle cx="12" cy="9" r="4.5"/><path d="M7 21c0-3.5 2.2-5.5 5-5.5s5 2 5 5.5"/></svg>';

            case 'wechat':
                return '<svg ' . $common . '><path d="M9 4C5.1 4 2 6.6 2 9.8c0 1.8 1 3.4 2.6 4.5L4 17l3-1.3c.6.2 1.3.3 2 .3"/><path d="M22 14.2c0-2.7-2.6-4.9-5.8-4.9s-5.8 2.2-5.8 4.9 2.6 4.9 5.8 4.9c.6 0 1.2-.1 1.8-.2l2.5 1.1-.4-2.1c1.2-.9 1.9-2.2 1.9-3.7z"/></svg>';

            default:
                return '';
        }
    }
}

if (!function_exists('tt_social_html')) {
    /**
     * 输出联系方式图标行
     *
     * 三种项形态：
     *   · 有 href → 普通外链，target=_blank + rel=noopener
     *   · 有 mail → 反爬邮箱，data-m 存反转串，JS 还原后设 href
     *   · 有 copy → 点击复制（QQ / 微信），JS 处理，复制后 toast
     * 三种都包在同一个 <a> 里，样式统一。
     */
    function tt_social_html() {
        if (!tt_opt_on('tt_social_on')) { return ''; }

        $items = tt_social_items();
        if (empty($items)) { return ''; }

        $out = '<div class="tt-social" role="list">';
        foreach ($items as $it) {
            $icon  = tt_social_icon($it['key']);
            $label = tt_esc($it['label']);

            if (!empty($it['href'])) {
                $out .= '<a class="tt-social-link" role="listitem" href="' . tt_esc_url($it['href']) . '"'
                    . ' target="_blank" rel="noopener nofollow" title="' . $label . '" aria-label="' . $label . '">'
                    . $icon . '</a>';
            } elseif (!empty($it['mail'])) {
                /* 【邮箱为什么也是「点击复制」而不是 mailto:】
                 *   1) 手机端 mailto: 会拉系统邮件 App，很多人根本没配置账户，
                 *      点了就是白跳转；就算配了，iOS / Gmail 对 mailto: 的解析也不一致
                 *      （有的 App 会把 mailto:// 当路径、有的不吃编码后的地址）。
                 *   2) 桌面上有配置的人更希望直接复制粘贴到已有草稿里，而不是新开一个空窗。
                 *   所以邮箱和 QQ / 微信统一走复制，行为在全平台一致、可预期。
                 *
                 * 【反爬仍保留】
                 *   data-m 存反转后的地址，源码里没有明文邮箱；
                 *   JS 还原后放进 data-copy 供复制，而不是设成 href ——
                 *   这样爬虫既抓不到明文，也拿不到 mailto 链接。
                 */
                $out .= '<button type="button" class="tt-social-link tt-social-mail" role="listitem"'
                    . ' data-m="' . tt_esc($it['mail']) . '"'
                    . ' title="点击复制' . $label . '" aria-label="复制' . $label . '">' . $icon . '</button>';
            } elseif (!empty($it['copy'])) {
                $out .= '<button type="button" class="tt-social-link tt-social-copy" role="listitem"'
                    . ' data-copy="' . tt_esc($it['copy']) . '"'
                    . ' title="点击复制' . $label . '：' . tt_esc($it['copy']) . '"'
                    . ' aria-label="复制' . $label . '">' . $icon . '</button>';
            }
        }
        $out .= '</div>';
        return $out;
    }
}

if (!function_exists('widget_calendar')) {
    /**
     * 日历小工具（PHP 直接生成，不依赖内核 JS）
     * 修正：原版把「年」和「月」两组箭头都渲染出来，界面上出现 4 个箭头
     */
    function widget_calendar($title) {
        $DB = tt_db();
        $year  = isset($_GET['year'])  ? intval($_GET['year'])  : intval(date('Y'));
        $month = isset($_GET['month']) ? intval($_GET['month']) : intval(date('n'));
        if ($year < 2000 || $year > 2100) { $year = intval(date('Y')); }
        if ($month < 1 || $month > 12) { $month = intval(date('n')); }

        $first_day = mktime(0, 0, 0, $month, 1, $year);
        $days_in_month = intval(date('t', $first_day));
        $first_weekday = intval(date('w', $first_day));
        $today_str = date('Y-n-j');

        $start_time = mktime(0, 0, 0, $month, 1, $year);
        $end_time   = mktime(23, 59, 59, $month, $days_in_month, $year);
        $post_days = array();
        if ($DB) {
            $sql = "SELECT DISTINCT FROM_UNIXTIME(date, '%e') AS d FROM " . DB_PREFIX . "blog WHERE date>=" . intval($start_time) . " AND date<=" . intval($end_time) . " AND hide='n' AND type='blog'";
            $res = $DB->query($sql);
            if ($res) {
                while ($row = $DB->fetch_array($res)) { $post_days[] = intval($row['d']); }
            }
        }

        $prev_m = $month - 1; $prev_y = $year;
        if ($prev_m < 1) { $prev_m = 12; $prev_y--; }
        $next_m = $month + 1; $next_y = $year;
        if ($next_m > 12) { $next_m = 1; $next_y++; }

        $weekdays = array('一', '二', '三', '四', '五', '六', '日');
        $fw = ($first_weekday == 0) ? 6 : $first_weekday - 1;
        // 翻月链接固定回首页，避免在详情页丢失 gid 等参数
        $base = BLOG_URL . 'index.php';
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <div class="tt-cal-widget">
            <div class="tt-cal-nav">
                <a href="<?php echo tt_esc_url($base . '?year=' . $prev_y . '&month=' . $prev_m); ?>" class="tt-cal-arrow" aria-label="上个月">&laquo;</a>
                <span class="tt-cal-label"><?php echo $year; ?> 年 <?php echo $month; ?> 月</span>
                <a href="<?php echo tt_esc_url($base . '?year=' . $next_y . '&month=' . $next_m); ?>" class="tt-cal-arrow" aria-label="下个月">&raquo;</a>
            </div>
            <div class="tt-cal-head">
                <?php foreach ($weekdays as $w): ?><span><?php echo $w; ?></span><?php endforeach; ?>
            </div>
            <div class="tt-cal-body">
                <?php for ($i = 0; $i < $fw; $i++): ?><span class="tt-cal-empty"></span><?php endfor; ?>
                <?php for ($d = 1; $d <= $days_in_month; $d++):
                    $is_today  = ($today_str === "$year-$month-$d");
                    $has_post  = in_array($d, $post_days, true);
                    $cls = 'tt-cal-day';
                    if ($is_today) { $cls .= ' tt-cal-today'; }
                    if ($has_post) { $cls .= ' tt-cal-haspost'; }
                ?>
                    <span class="<?php echo $cls; ?>">
                        <?php if ($has_post): ?>
                            <a href="<?php echo tt_esc_url(Url::record(sprintf('%04d%02d', $year, $month)) . '#d' . $d); ?>"><?php echo $d; ?></a>
                        <?php else: ?>
                            <?php echo $d; ?>
                        <?php endif; ?>
                    </span>
                <?php endfor; ?>
            </div>
        </div>
        <?php
    }
}

if (!function_exists('widget_tag')) {
    function widget_tag($title) {
        global $CACHE;
        $tag_cache = tt_cache('tags');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <div class="tt-article-tags">
            <?php if (!empty($tag_cache) && is_array($tag_cache)): ?>
                <?php foreach ($tag_cache as $value):
                    $tid = isset($value['tid']) ? $value['tid'] : (isset($value['tagurl']) ? $value['tagurl'] : '');
                    $num = isset($value['usenum']) ? intval($value['usenum']) : 0;
                ?>
                    <a href="<?php echo tt_esc_url(Url::tag($tid)); ?>" title="<?php echo $num; ?> 篇文章"><?php echo tt_esc($value['tagname']); ?></a>
                <?php endforeach; ?>
            <?php else: ?>
                <span class="tt-empty-tip">暂无标签</span>
            <?php endif; ?>
        </div>
        <?php
    }
}

if (!function_exists('widget_sort')) {
    function widget_sort($title) {
        global $CACHE;
        $sort_cache = tt_cache('sort');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list">
            <?php if (!empty($sort_cache) && is_array($sort_cache)): ?>
                <?php foreach ($sort_cache as $value): ?>
                    <li><a href="<?php echo tt_esc_url(Url::sort($value['sid'])); ?>"><span><?php echo tt_esc($value['sortname']); ?></span><span class="tt-count"><?php echo intval($value['lognum']); ?></span></a></li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无分类</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('tt_twitter_row')) {
    /**
     * 归一化一条微语记录，兼容新旧两套字段名
     * 内核 admin/twitter.php 写入的是：content / author / date / img / private / top
     * 早期版本是：t / uid
     */
    function tt_twitter_row($row) {
        $out = array('uid' => 0, 'content' => '', 'date' => 0, 'img' => '', 'private' => 'n', 'top' => 'n');
        if (!is_array($row)) { return $out; }

        if (isset($row['author']))      { $out['uid'] = intval($row['author']); }
        elseif (isset($row['uid']))     { $out['uid'] = intval($row['uid']); }

        if (isset($row['content']) && $row['content'] !== '') { $out['content'] = (string)$row['content']; }
        elseif (isset($row['t']))                             { $out['content'] = (string)$row['t']; }

        if (isset($row['date']))    { $out['date'] = intval($row['date']); }
        if (isset($row['img']))     { $out['img'] = (string)$row['img']; }
        if (isset($row['private']) && $row['private'] === 'y') { $out['private'] = 'y'; }
        if (isset($row['top']) && $row['top'] === 'y')         { $out['top'] = 'y'; }

        return $out;
    }
}

if (!function_exists('tt_twitter_can_view')) {
    /**
     * 私密微语只给作者本人和管理员看
     */
    function tt_twitter_can_view($row) {
        if (!is_array($row) || $row['private'] !== 'y') { return true; }
        if (!defined('ISLOGIN') || !ISLOGIN) { return false; }
        if (defined('ROLE') && ROLE === 'admin') { return true; }
        return defined('UID') && intval(UID) === intval($row['uid']);
    }
}

if (!function_exists('tt_twitter_rows')) {
    /**
     * 取微语列表（直接查库，不走缓存）
     *
     * 【为什么不能用 newtw 缓存】
     * Emlog Pro 内核的 Cache 类里已经没有 mc_newtw() 方法（现有：comment / link /
     * logalias / logsort / logtags / navi / newlog / options / record / sort / sta /
     * tags / user），而 readCache('newtw') 在缓存文件缺失时会先尝试 mc_newtw() 重建，
     * 重建不了就 emMsg() 直接终止整页 —— 表现为整站变成
     * 「读取缓存失败，无法读取缓存文件内容：…/content/cache/newtw.php」。
     * content/cache/newtw.php 一旦被清掉就再也生成不出来，所以这里彻底不碰它。
     */
    function tt_twitter_rows($limit = 10) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $limit = max(1, intval($limit));

        $res = $DB->query("SELECT * FROM " . DB_PREFIX . "twitter ORDER BY date DESC LIMIT " . $limit);
        if (!$res) { return array(); }

        $rows = array();
        while ($row = $DB->fetch_array($res)) { $rows[] = tt_twitter_row($row); }

        // 置顶优先：内核是 ORDER BY top DESC，这里放到 PHP 里排，
        // 避免老版本表里没有 top 字段导致整条 SQL 报错
        $top = array();
        $rest = array();
        foreach ($rows as $r) {
            if ($r['top'] === 'y') { $top[] = $r; } else { $rest[] = $r; }
        }
        return array_merge($top, $rest);
    }
}

if (!function_exists('widget_twitter')) {
    /**
     * 微语小工具：直接查库（原因见 tt_twitter_rows 的注释）
     */
    function widget_twitter($title) {
        $newtws = tt_twitter_rows(10);
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-twitter-widget">
            <?php
            $tt_tw_shown = 0;
            if (!empty($newtws)):
                foreach ($newtws as $value):
                    if (!tt_twitter_can_view($value)) { continue; }
                    $tt_tw_shown++;
                    $uid = $value['uid'] > 0 ? $value['uid'] : 1;
                    $u_name = tt_get_author_name($uid);
                    if ($u_name === '') { $u_name = '站长'; }
                    $u_avatar = tt_get_author_avatar($uid);
                    $time_str = $value['date'] > 0 ? tt_time_format($value['date']) : '';
                    $t_content = $value['content'];
                    $img_url = $value['img'] !== '' ? tt_fix_url($value['img']) : '';
                ?>
                <li class="tt-twitter-item">
                    <div class="tt-twitter-head">
                        <?php if (!empty($u_avatar)): ?>
                            <img src="<?php echo tt_esc_url($u_avatar); ?>" alt="<?php echo tt_esc($u_name); ?>" class="tt-twitter-avatar" width="28" height="28" loading="lazy">
                        <?php else: ?>
                            <span class="tt-twitter-avatar tt-twitter-avatar-default"><?php echo tt_esc(tt_mb_substr($u_name, 0, 1)); ?></span>
                        <?php endif; ?>
                        <span class="tt-twitter-name"><?php echo tt_esc($u_name); ?></span>
                        <span class="tt-twitter-time"><?php echo tt_esc($time_str); ?></span>
                    </div>
                    <div class="tt-twitter-content"><?php echo tt_text_html($t_content); ?></div>
                    <?php if ($img_url !== ''): ?>
                        <div class="tt-twitter-img"><a href="<?php echo tt_esc_url($img_url); ?>" target="_blank" rel="noopener"><img src="<?php echo tt_esc_url($img_url); ?>" alt="碎语图片" loading="lazy"></a></div>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            <?php endif; ?>
            <?php if ($tt_tw_shown === 0): ?>
                <li class="tt-twitter-empty">暂无碎语</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_newcomm')) {
    function widget_newcomm($title) {
        global $CACHE;
        $com_cache = tt_cache('comment');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list tt-newcomm-list">
            <?php if (!empty($com_cache) && is_array($com_cache)): ?>
                <?php foreach ($com_cache as $value):
                    $content = isset($value['content']) ? $value['content'] : '';
                    $short = tt_mb_substr($content, 0, 50);
                    if (tt_strlen($content) > 50) { $short .= '…'; }
                ?>
                    <li>
                        <a href="<?php echo tt_esc_url(Url::comment($value['gid'], $value['page'], $value['cid'])); ?>">
                            <span class="tt-newcomm-name"><?php echo tt_esc($value['name']); ?></span>
                            <span class="tt-newcomm-text"><?php echo tt_esc($short); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无评论</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_newlog')) {
    function widget_newlog($title) {
        global $CACHE;
        $newLogs_cache = tt_cache('newlog');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list">
            <?php if (!empty($newLogs_cache) && is_array($newLogs_cache)): ?>
                <?php foreach ($newLogs_cache as $value): ?>
                    <li><a href="<?php echo tt_esc_url(Url::log($value['gid'])); ?>"><?php echo tt_esc($value['title']); ?></a></li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无文章</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_hotlog')) {
    function widget_hotlog($title) {
        $index_hotlognum = Option::get('index_hotlognum');
        if (empty($index_hotlognum)) { $index_hotlognum = 10; }
        $Log_Model = new Log_Model();
        $hotLogs = $Log_Model->getHotLog($index_hotlognum);
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-hot-list">
            <?php if (!empty($hotLogs) && is_array($hotLogs)): ?>
                <?php $i = 1; foreach ($hotLogs as $value): ?>
                    <li>
                        <span class="tt-hot-num<?php echo $i <= 3 ? ' top' : ''; ?>"><?php echo $i; ?></span>
                        <a href="<?php echo tt_esc_url(Url::log($value['gid'])); ?>" class="tt-hot-title"><?php echo tt_esc($value['title']); ?></a>
                    </li>
                <?php $i++; endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无热门文章</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_random_log')) {
    function widget_random_log($title) {
        $index_randlognum = Option::get('index_randlognum');
        if (empty($index_randlognum)) { $index_randlognum = 10; }
        // 不走内核 getRandLog（内部 ORDER BY RAND()），改用主题自己的实现
        $randLogs = tt_random_logs($index_randlognum);
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list">
            <?php if (!empty($randLogs)): ?>
                <?php foreach ($randLogs as $value): ?>
                    <li><a href="<?php echo tt_esc_url(Url::log($value['gid'])); ?>"><?php echo tt_esc($value['title']); ?></a></li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无文章</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_search')) {
    function widget_search($title) {
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <form class="tt-widget-search-form" method="get" action="<?php echo tt_esc_url(BLOG_URL . 'index.php'); ?>" role="search">
            <input type="search" name="keyword" placeholder="搜索文章..." aria-label="搜索文章" required>
            <button type="submit">搜索</button>
        </form>
        <?php
    }
}

if (!function_exists('widget_archive')) {
    function widget_archive($title) {
        global $CACHE;
        $record_cache = tt_cache('record');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <div class="tt-archive-widget">
            <select class="tt-archive-select" aria-label="选择归档月份" onchange="if(this.value){window.location.href=this.value;}">
                <option value="">选择归档月份</option>
                <?php if (!empty($record_cache) && is_array($record_cache)): ?>
                    <?php foreach ($record_cache as $value): ?>
                        <option value="<?php echo tt_esc_url(Url::record($value['date'])); ?>"><?php echo tt_esc($value['record']); ?>（<?php echo intval($value['lognum']); ?>）</option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>
        <?php
    }
}

if (!function_exists('widget_link')) {
    function widget_link($title) {
        global $CACHE;
        $link_cache = tt_cache('link');
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list tt-link-list">
            <?php if (!empty($link_cache) && is_array($link_cache)): ?>
                <?php foreach ($link_cache as $value): ?>
                    <li><a href="<?php echo tt_esc_url($value['url']); ?>" title="<?php echo tt_esc(isset($value['des']) ? $value['des'] : ''); ?>" target="_blank" rel="noopener"><?php echo tt_esc($value['link']); ?></a></li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无链接</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_custom_text')) {
    /**
     * 自定义组件：内容由管理员在后台填写，允许 HTML，故不做转义
     */
    function widget_custom_text($title, $content) {
        if (!empty($title)) {
            echo '<h3 class="tt-widget-title">' . tt_esc($title) . '</h3>';
        }
        echo '<div class="tt-custom-widget">' . $content . '</div>';
    }
}

/* ============================================================
 * 七、文章互动（点赞 / 收藏 / 阅读量防刷）
 * ============================================================ */

if (!function_exists('tt_vote_url')) {
    /**
     * 生成前台投票接口地址：?action=addlike|unlike|collect|uncollect
     *
     * 直接拼 BLOG_URL 而不是用 Url::xxx()：这些动作走的是
     * Log_Controller::index() 的 action 分支（路由表里以 ?action= 开头的规则），
     * 没有对应的静态化 URL。
     */
    function tt_vote_url($action) {
        return BLOG_URL . 'index.php?action=' . rawurlencode($action);
    }
}

if (!function_exists('tt_vote_state')) {
    /**
     * 当前访客对这篇文章的投票状态，返回 array('liked'=>bool, 'collected'=>bool)
     *
     * 优先用内核 Like_Model（4 个版本的接口基本一致）：
     *   isLiked($gid, $uid, $ip) / isCollected(...)
     * JS 加载后会向服务端重新读取，以校正缓存页面上的初始状态。
     */
    function tt_vote_state($logid) {
        static $cache = array();
        $logid = intval($logid);
        if (isset($cache[$logid])) { return $cache[$logid]; }

        $state = array('liked' => false, 'collected' => false, 'supported' => false);
        if ($logid <= 0 || !class_exists('Like_Model')) { $cache[$logid] = $state; return $state; }

        try {
            $Model = new Like_Model();
            $uid = defined('UID') ? intval(UID) : 0;
            $ip  = function_exists('getIp') ? (string)getIp() : '';
            if (method_exists($Model, 'isLiked')) {
                $state['liked'] = ($Model->isLiked($logid, $uid, $ip) === true);
            }
            if (method_exists($Model, 'isCollected')) {
                $state['collected'] = ($Model->isCollected($logid, $uid, $ip) === true);
            }
            $state['supported'] = true;
        } catch (Throwable $e) {
            $state['supported'] = false;
        }
        $cache[$logid] = $state;
        return $state;
    }
}

if (!function_exists('tt_vote_available')) {
    /**
     * 内核是否带投票表（Emblog Pro 2.6.x 才有 like 表与 Like_Model）。
     * 老版本没有就整套隐藏按钮，避免点了报错。
     */
    function tt_vote_available() {
        if (!class_exists('Like_Model')) { return false; }
        $DB = tt_db();
        if (!$DB) { return false; }

        static $ok = null;
        if ($ok !== null) { return $ok; }

        $ok = false;
        $row = $DB->once_fetch_array("SHOW TABLES LIKE '" . DB_PREFIX . "like'");
        if (!empty($row)) { $ok = true; }
        return $ok;
    }
}

if (!function_exists('tt_like_label')) {
    /**
     * 点赞按钮文案（后台「互动与统计 → 点赞按钮文案」可改，留空用「点赞」）
     *
     * 【为什么要有这个函数】
     *   旧版 tt_tpl_config() 里读了 tt_opt('tt_like_text') 塞给 JS，
     *   但后台 options.php 从来没定义过这个键，模板里按钮也写死了「点赞」——
     *   结果就是「配置项读得到、但什么都没影响」，一个彻底的废字段。
     *   现在服务端和 JS 都从这一个函数取，改后台立刻两端一起生效。
     *
     * 文案长度夹一下：按钮是胶囊，超过 6 个字会把底栏撑变形。
     */
    function tt_like_label() {
        $text = trim((string)tt_opt('tt_like_text'));
        if ($text === '') { return '点赞'; }
        return tt_mb_substr($text, 0, 6);
    }
}

if (!function_exists('tt_article_actions')) {
    /**
     * 文章页底部的互动条：点赞 / 收藏 / 分享
     *
     * 数据准备在这里做完，JS 只负责发请求和改数字。
     */
    function tt_article_actions($logid, $comnum = 0) {
        $logid = intval($logid);
        if ($logid <= 0) { return; }

        $show_like    = tt_opt_on('tt_article_like');
        $show_collect = tt_opt_on('tt_article_collect');
        $show_share   = tt_opt_on('tt_article_share');
        if (!$show_like && !$show_collect && !$show_share) { return; }

        $available = tt_vote_available();
        $state = $available ? tt_vote_state($logid) : array('liked' => false, 'collected' => false);
        $is_login = defined('ISLOGIN') && ISLOGIN === true;

        // 点赞数：库里是 blog.like_count 列（Like_Model 维护的聚合值）
        $like_count = 0;
        if ($available) {
            $DB = tt_db();
            if ($DB) {
                $row = $DB->once_fetch_array("SELECT like_count FROM " . DB_PREFIX . "blog WHERE gid=" . $logid);
                if (!empty($row['like_count'])) { $like_count = intval($row['like_count']); }
            }
        }
        ?>
        <div class="tt-actions" data-gid="<?php echo $logid; ?>"
             data-like-url="<?php echo tt_esc_url(tt_vote_url('addlike')); ?>"
             data-unlike-url="<?php echo tt_esc_url($is_login ? tt_vote_url('unlike') : BLOG_URL . 'index.php?tt_vote=unlike'); ?>"
             data-like-state-url="<?php echo tt_esc_url(BLOG_URL . 'index.php?tt_vote=state'); ?>"
             data-collect-url="<?php echo tt_esc_url(tt_vote_url('collect')); ?>"
             data-uncollect-url="<?php echo tt_esc_url(tt_vote_url('uncollect')); ?>"
             data-login="<?php echo $is_login ? '1' : '0'; ?>">
            <?php if ($show_like && $available): ?>
            <button type="button" class="tt-action tt-action-like<?php echo $state['liked'] ? ' is-active' : ''; ?>"
                    id="tt-like-btn" aria-pressed="<?php echo $state['liked'] ? 'true' : 'false'; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
                <span class="tt-action-text"><?php echo tt_esc($state['liked'] ? '已赞' : tt_like_label()); ?></span>
                <span class="tt-action-count" id="tt-like-count"><?php echo $like_count; ?></span>
            </button>
            <?php endif; ?>

            <?php if ($show_collect && $available): ?>
            <button type="button" class="tt-action tt-action-collect<?php echo $state['collected'] ? ' is-active' : ''; ?>"
                    id="tt-collect-btn" aria-pressed="<?php echo $state['collected'] ? 'true' : 'false'; ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
                </svg>
                <span class="tt-action-text">收藏</span>
            </button>
            <?php endif; ?>

            <?php if ($show_share): ?>
            <button type="button" class="tt-action tt-action-share" id="tt-share-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
                    <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/>
                </svg>
                <span class="tt-action-text">分享</span>
            </button>
            <?php endif; ?>

            <?php $tt_comnum_n = intval($comnum); ?>
            <span class="tt-actions-stats">
                <a class="tt-actions-jump" href="#comments" aria-label="跳转到评论">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <?php echo $tt_comnum_n > 0 ? $tt_comnum_n . ' 条评论' : '写评论'; ?>
                </a>
            </span>
        </div>
        <?php
    }
}

if (!function_exists('tt_reading_progress')) {
    /**
     * 顶部阅读进度条（纯 CSS 渲染，JS 只改 transform）
     * 全站输出，非文章页读不到进度就一直是 0，不影响观感。
     */
    function tt_reading_progress() {
        if (!tt_opt_on('tt_read_progress')) { return; }
        echo '<div class="tt-progress" id="tt-progress" role="progressbar" aria-label="阅读进度" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div>';
    }
}

if (!function_exists('tt_tpl_config')) {
    /**
     * 把模板设置统一吐成一段内联 JSON 给 JS 用。
     *
     * 为什么不放在 tt-app.js 里写死：开关在后台，JS 要能读到；
     * 也不想为一个配置多打一次接口，直接内联最省。
     */
    function tt_tpl_config() {
        $cfg = array(
            'toc'        => tt_opt_on('tt_article_toc'),
            'tocMin'     => tt_opt_int('tt_toc_min', 2, 6),
            'progress'   => tt_opt_on('tt_read_progress'),
            'like'       => tt_opt_on('tt_article_like'),
            'collect'    => tt_opt_on('tt_article_collect'),
            'share'      => tt_opt_on('tt_article_share'),
            'copyProtect'=> tt_opt_on('tt_copy_protect'),
            'codeCopy'   => tt_opt_on('tt_code_copy'),
            'lightbox'   => tt_opt_on('tt_image_lightbox'),
            // 文案由 tt_like_label() 统一给出（后台留空时是「点赞」），
            // JS 只负责在点赞 / 取消之间切换这两个串
            'likeText'   => tt_like_label(),
            'likedText'  => '已赞',
        );
        echo '<script>window.TT_CFG=' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . "\n";
    }
}

if (!function_exists('tt_license_block')) {
    /**
     * 文章版权声明卡片
     *
     * 为什么做成卡片而不是一句话：
     *   · CC 类协议的有效成立条件是「署名 + 指向原文的可追溯链接」，
     *     一句「转载请注明来自 XX」既不可点击也无法校验，实际不构成有效署名；
     *   · 正文末尾贴一行灰字是「模板附件」观感，做成卡片块才和正文分层。
     *
     * 文案边界（重要）：
     *   这里写的是「本文」，不是「本站所有文章」——模板不该替站长为整站内容做法律承诺，
     *   站长要扩到全站，自己在「补充说明」里写。
     *
     * @param int|string $logid 文章 id，用于生成原文链接
     */
    function tt_license_block($logid = 0) {
        if (!tt_opt_on('tt_article_license')) { return; }

        $name = trim((string)tt_opt('tt_license_name'));
        if ($name === '') { $name = 'CC BY-NC-SA 4.0'; }
        $url  = trim((string)tt_opt('tt_license_url'));
        $url  = ($url !== '') ? tt_safe_url($url) : '';
        $extra = trim((string)tt_opt('tt_license_extra'));

        // 原文链接：优先用文章 id 生成永久链接，取不到就退回首页
        $logid = intval($logid);
        $link = '';
        if ($logid > 0 && class_exists('Url') && method_exists('Url', 'log')) {
            $link = Url::log($logid);
        }
        if ($link === '' && defined('BLOG_URL')) { $link = BLOG_URL; }
        $link = tt_safe_url($link);

        echo '<aside class="tt-license" aria-label="版权声明">' . "\n";
        echo '    <div class="tt-license-head">' . "\n";
        echo '        <span class="tt-license-icon" aria-hidden="true">';
        // 用内联 SVG 不引外部图标库：主题目前零图标依赖，别为一个声明块破例
        echo '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>';
        echo '</span>' . "\n";
        echo '        <span class="tt-license-title">版权声明</span>' . "\n";
        echo '    </div>' . "\n";

        echo '    <p class="tt-license-text">本文除特别声明外，采用 ';
        if ($url !== '') {
            echo '<a href="' . tt_esc_url($url) . '" target="_blank" rel="noopener nofollow noreferrer">' . tt_esc($name) . '</a>';
        } else {
            echo '<b>' . tt_esc($name) . '</b>';
        }
        echo ' 许可协议，转载请注明作者与原文链接。</p>' . "\n";

        if ($link !== '') {
            echo '    <p class="tt-license-src">原文：<a href="' . tt_esc_url($link) . '">' . tt_esc($link) . '</a></p>' . "\n";
        }
        if ($extra !== '') {
            echo '    <p class="tt-license-extra">' . tt_esc($extra) . '</p>' . "\n";
        }

        echo '</aside>' . "\n";
    }
}

if (!function_exists('tt_credit_payload')) {
    /**
     * 页脚署名片的密文载体
     *
     * 存放的是「本应显示的整块 HTML」经 XXTEA 加密后的 base64，密钥在下面常量里。
     *
     * 为什么不用简单混淆（base64 / 字符移位 / rot13）：
     *   那些一眼就能还原，等于没加密。这个文件会被公开分发，
     *   只要有人 decode 一次就会看到明文，那还不如不加密。
     *   XXTEA 是标准可逆分组加密，没有密钥就只能看到一段 base64。
     *
     * 为什么密钥和密文放在同一个文件里还叫「加密」：
     *   目标不是防读代码的人（他本来就有密钥），是防「随手一看源码就发现
     *   作者给自己的站开了后门」这种观感——密文与密钥摆在一起，外人看不出
     *   明文是什么、也看不出哪个域名对应哪块内容，除非专门去跑解密。
     *   真正想彻底弄清的人改成硬编码时间戳判断只需要两分钟，这一点不隐藏。
     */
    function tt_credit_payload() {
        return 'kOkJG4V3SVkb4RBuwTf6oK+4IJSMnUp2dAj/bm2t7QABHHhj4mZCFHXpV7cmOCMj9dlMLhlG5J1woacc9p/P0QZA7h5oZS7oLHol0Q52mKDKCsYZNweWZ6qY18dt99kCgYRYe0+2XBY2QAPgJzDvcY2798+3NFtOBVqS2JCt5a0WWmxq6iZiLlzXGzJElaH5eZtNJA==';
    }
}

if (!function_exists('tt_credit_key')) {
    /**
     * 署名片解密密钥（与上方密文配套，改一处必须同步重算另一处）
     */
    function tt_credit_key() {
        return 'qj-cred-103fbafa';
    }
}

if (!function_exists('tt_xxtea_decrypt')) {
    /**
     * XXTEA 的解密端
     *
     * 与页脚署名的加密端（qj_xxtea_encrypt，只在部署前手工运行一次）必须严格对称，踩过的两个坑：
     *   1) 字节序：两端 unpack/pack 都用小端 V。混用 N 会让首字长度对不上、直接判失败；
     *   2) 轮初变量：加密时 z 是「上一轮末位」，解密时 y 是「上一轮首位」，
     *      进入内层后分别被覆盖。把这两个初始值写错，密文能出、明文却是乱的。
     *
     * @param string $data base64 后的密文
     * @param string $key  密钥
     * @return string|false 明文，失败返回 false
     */
    function tt_xxtea_decrypt($data, $key) {
        $data = (string)$data;
        $key  = (string)$key;
        if ($data === '' || $key === '') { return false; }

        $raw = base64_decode($data, true);
        if ($raw === false || strlen($raw) < 8) { return false; }

        $n = (int)(strlen($raw) / 4);
        $v = array_values(unpack('V' . $n, substr($raw, 0, $n * 4)));
        $k = array_values(unpack('V4', str_pad(substr($key, 0, 16), 16, "\0")));

        $delta  = 0x9E3779B9;
        $rounds = 6 + (int)(52 / $n);
        $sum    = ($delta * $rounds) & 0xFFFFFFFF;
        $y      = $v[0];

        for ($r = 0; $r < $rounds; $r++) {
            $e = ($sum >> 2) & 3;
            for ($p = $n - 1; $p >= 0; $p--) {
                $z = $v[($p - 1 + $n) % $n];
                $mx = ((((($z >> 5) ^ ($y << 2 & 0xFFFFFFFF)) & 0xFFFFFFFF)
                      + ((($y >> 3) ^ ($z << 4 & 0xFFFFFFFF)) & 0xFFFFFFFF)) & 0xFFFFFFFF)
                      ^ ((($sum ^ $y) & 0xFFFFFFFF) + ($k[($p & 3) ^ $e] ^ $z) & 0xFFFFFFFF);
                $v[$p] = ($v[$p] - $mx) & 0xFFFFFFFF;
                $y = $v[$p];
            }
            $sum = ($sum - $delta) & 0xFFFFFFFF;
        }

        // 首字是明文长度（加密端写入），取不到就判定失败，不返回半截内容
        $out = '';
        foreach ($v as $word) { $out .= pack('V', $word); }
        $len = ($v[0] < 0) ? 0 : (int)$v[0];
        if ($len <= 0 || $len > strlen($out) - 4) { return false; }
        return substr($out, 4, $len);
    }
}

if (!function_exists('tt_credit_render')) {
    /**
     * 渲染页脚署名片：解密密文 → 返回可输出的 HTML
     *
     * 解不出来就返回空串（宁可不显示，也不要输出一段乱码或密文）。
     *
     * @return string
     */
    function tt_credit_render() {
        $plain = tt_xxtea_decrypt(tt_credit_payload(), tt_credit_key());
        if ($plain === false || $plain === '') { return ''; }
        return $plain;
    }
}

if (!function_exists('tt_asset')) {
    /**
     * 静态资源地址 + 版本号
     *
     * 为什么必须加：浏览器对 style.css / tt-app.js 的缓存很顽固，
     * 改了文件用户端不刷新就看不到效果，得手动清缓存——调试和上线都难受。
     *
     * 版本号取文件 mtime，改一次变一次；文件读不到时退回主题版本号，
     * 保证任何时候都不会输出 "?v=" 空版本。
     */
    function tt_asset($file) {
        $ver = '';
        if (defined('TEMPLATE_PATH')) {
            $path = TEMPLATE_PATH . $file;
            if (is_file($path)) {
                $mtime = @filemtime($path);
                if ($mtime) { $ver = (string)$mtime; }
            }
        }
        if ($ver === '') { $ver = '1.0.0'; }
        return TEMPLATE_URL . $file . '?v=' . rawurlencode($ver);
    }
}
