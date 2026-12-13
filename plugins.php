<?php
/**
 * 青简主题 - 模板系统调用文件
 *
 * 模板启用后本文件会被内核自动 include（init.php → TEMPLATE_HOOK_PATH），
 * 因此这里挂的钩子相当于一个「免安装插件」。
 *
 * 当前实现：
 *   阅读量防刷 —— 内核在 include 模板 header 之前就已经执行过
 *   `Log_Model::updateViewCount($logid)`（echo_log.php 无论如何都拦不住这一次写），
 *   所以这里的策略是「先原样记一次，超出配额的那一次再扣回去」：
 *     · 每篇文章、每个访客指纹（IP+UA）、N 小时内只允许计 1 次；
 *     · 判定逻辑在 header.php 中调用 tt_view_count_boot()，钩子只做减法与落盘。
 *
 * 注意：本文件在 init.php 阶段加载，此时模板的 module.php 还没 include，
 * 所以这里不能直接调用 tt_* 系列函数（用 function_exists 兜底）。
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }

/* ============================================================
 * 一、阅读量计数器（纯文件，整页只读写一次）
 * ============================================================ */

if (!function_exists('tt_view_counter_file')) {
    function tt_view_counter_file() {
        return EMLOG_ROOT . '/content/cache/tt-view.php';
    }
}

if (!function_exists('tt_view_state')) {
    /**
     * 计数器内存态。结构：
     *   day   最后清零日期（每天静默清一次指纹表，避免文件无限膨胀）
     *   v     array(gid => array(fingerprint => 最后计入的时间戳))
     *   dec   array(gid => 本次请求需要扣回的次数)
     *   set   array(gid => 本次请求需要修正成的精确值，优先于 dec)
     *   cur   array(gid => 本次请求读到的库内 views)
     *   bump  array(gid => 本次请求额外加的浏览量)
     */
    function &tt_view_state() {
        static $state = null;
        if ($state !== null) { return $state; }

        $state = array('day' => date('Ymd'), 'v' => array(), 'dec' => array(), 'set' => array(), 'cur' => array(), 'bump' => array(), 'dirty' => false);

        $file = tt_view_counter_file();
        if (!is_file($file) || !is_readable($file)) { return $state; }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') { return $state; }
        // 与内核 cacheWrite() 一致：文件头固定是 "<?php exit;//"，后面紧跟序列化数据。
        // 这里只做前缀剥离，不能用 /[^\n]*/ ——序列化串里没有换行，那会把正文一起吃掉。
        $marker = '<?php exit;//';
        if (strncmp($raw, $marker, strlen($marker)) === 0) {
            $raw = substr($raw, strlen($marker));
        } else {
            $raw = ltrim($raw);
        }
        $parsed = @unserialize($raw);
        if (!is_array($parsed) || !isset($parsed['v']) || !is_array($parsed['v'])) { return $state; }

        $state['day'] = isset($parsed['day']) ? (string)$parsed['day'] : date('Ymd');
        $state['v']   = $parsed['v'];

        if ($state['day'] !== date('Ymd')) {
            $state['day'] = date('Ymd');
            $state['v']   = array();
            $state['dirty'] = true;
        }
        return $state;
    }
}

if (!function_exists('tt_view_fp')) {
    /**
     * 访客指纹：sha1(IP + UA)
     *
     * 只按 IP 去重会误伤 —— 公司、校园、运营商 NAT 出口共用一个 IP 时，
     * 所有人加起来只能算一次阅读，比不防刷还糟。带上 UA 后同 IP 换设备仍能计数。
     */
    function tt_view_fp() {
        $ip = function_exists('getIp') ? (string)getIp() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
        $ua = function_exists('getUA') ? (string)getUA() : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '');
        return sha1($ip . '|' . $ua);
    }
}

if (!function_exists('tt_view_robotic')) {
    /**
     * 爬虫 / 无 UA / 明显自动化请求：不计阅读
     *
     * 空 UA 一律当机器人：正常浏览器（含各类 App 内置 WebView）一定会带 UA，
     * 只有 curl 默认不带的那类请求才会是空串。
     */
    function tt_view_robotic() {
        $ua = function_exists('getUA') ? (string)getUA() : (isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '');
        $ua = trim($ua);
        if ($ua === '') { return true; }
        return (bool)preg_match('/bot|crawler|spider|robot|crawling|slurp|bingpreview|headless|python-requests|curl\/|wget|go-http-client|okhttp|java\/|scrapy|aiohttp/i', $ua);
    }
}

if (!function_exists('tt_view_ctx_gid')) {
    /**
     * 从当前请求里认出文章 ID（内核没给模板上下文时自己算）
     * 认不出则返回 0，调用方据此跳过整个逻辑。
     */
    function tt_view_ctx_gid() {
        static $gid = null;
        if ($gid !== null) { return $gid; }
        $gid = 0;

        // 分页评论 / 分类 / 标签 / 搜索页都不是「一次新的文章阅读」
        if (isset($_GET['comment-page'])) { return $gid; }
        if (isset($_GET['keyword']) || isset($_GET['sort']) || isset($_GET['tag']) || isset($_GET['record'])) { return $gid; }

        $post = isset($_GET['post']) ? intval($_GET['post']) : 0;
        if ($post > 0) { $gid = $post; return $gid; }

        $path = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
        if (preg_match('#/post-(\d+)\.html#', $path, $m)) {
            $gid = intval($m[1]);
        } elseif (preg_match('#/post/(\d+)#', $path, $m)) {
            $gid = intval($m[1]);
        }
        return $gid;
    }
}

if (!function_exists('tt_view_count_boot')) {
    /**
     * 在 echo_log.php（header 之后）调用一次：
     *   · 开关关闭 → 什么都不做，保留内核原本的 +1
     *   · 访客是爬虫 → 扣回内核刚才那 +1（机器人不该刷 views）
     *   · 窗口内已计过 → 扣回内核那 +1，并把 views 修正为「库里真实值」
     *   · 首次访问 → 什么也不记，内核那 +1 正好正确
     *
     * @return string 返回 'counted' | 'skipped' | 'ignored'
     */
    function tt_view_count_boot() {
        static $result = null;
        if ($result !== null) { return $result; }
        $result = 'ignored';

        // 开关：plugins.php 可能没加载（内核版本差异），此时用默认开
        $guard = true;
        if (function_exists('tt_opt')) {
            $v = tt_opt('tt_view_guard');
            $guard = in_array($v, array('1', 1, 'y', 'on', true), true);
        }
        if (!$guard) {
            $result = 'ignored';
            return $result;
        }

        $gid = tt_view_ctx_gid();
        if ($gid <= 0) { $result = 'ignored'; return $result; }

        // 管理员预览 / 已登录作者自己刷新，不计
        if (defined('ISLOGIN') && ISLOGIN === true && function_exists('User') && method_exists('User', 'haveEditPermission') && User::haveEditPermission()) {
            $result = 'skipped';
            tt_view_refund($gid, 1);
            return $result;
        }

        $state =& tt_view_state();

        if (tt_view_robotic()) {
            $result = 'skipped';
            tt_view_refund($gid, 1);
            return $result;
        }

        $hours = 6;
        if (function_exists('tt_opt')) {
            $h = intval(tt_opt('tt_view_window'));
            if ($h >= 0 && $h <= 168) { $hours = $h; }
        }
        $window = $hours * 3600;
        $now    = time();
        $fp     = tt_view_fp();

        if (!isset($state['v'][$gid]) || !is_array($state['v'][$gid])) { $state['v'][$gid] = array(); }
        $last = isset($state['v'][$gid][$fp]) ? intval($state['v'][$gid][$fp]) : 0;

        if ($window > 0 && $last > 0 && ($now - $last) < $window) {
            // 窗口内重复访问：内核刚 +1，这里扣回去并修正成库内真实值
            $result = 'skipped';
            tt_view_refund($gid, 1);
            return $result;
        }

        $state['v'][$gid][$fp] = $now;
        $state['dirty'] = true;
        $result = 'counted';
        return $result;
    }
}

if (!function_exists('tt_view_refund')) {
    /**
     * 扣回内核刚才的 +1，并把页面显示的 views 校正成库内真实值
     *
     * 为什么不直接按 views-1 写：
     *   高并发下两次请求交错时，-1 会把别人的正常阅读也减掉。
     *   这里先读回当前值算出准确数，再把「页面要显示的值」写回数据库，
     *   页面显示和数据库永远一致，不会出现 -1 漂移。
     */
    function tt_view_refund($gid, $delta = 1) {
        $gid   = intval($gid);
        $delta = intval($delta);
        if ($gid <= 0 || $delta <= 0) { return; }
        if (!class_exists('Database') || !method_exists('Database', 'getInstance')) { return; }

        $DB = Database::getInstance();
        if (!$DB) { return; }

        $table = DB_PREFIX . 'blog';
        $row = $DB->once_fetch_array("SELECT views FROM $table WHERE gid=$gid");
        if (!$row) { return; }

        $real = intval($row['views']) - $delta;
        if ($real < 0) { $real = 0; }

        $state =& tt_view_state();
        $state['cur'][$gid] = $real;
        $state['set'][$gid] = $real;
        $state['dirty'] = true;

        // 顺手把模板里已经取到的 $views 改掉——echo_log.php 显示的就是它
        $GLOBALS['views'] = $real;
    }
}

if (!function_exists('tt_view_flush')) {
    /**
     * 整页收尾：一次性写回数据库 + 落盘计数器
     *
     * 用 shutdown 做，是因为此时页面早已输出完毕，这点 IO 不影响首屏；
     * 也避开了「模板里明明改了 $views，内核后面又覆盖」的时序问题。
     */
    function tt_view_flush() {
        $state =& tt_view_state();
        if (empty($state['dirty'])) { return; }

        if ((!empty($state['set']) || !empty($state['dec'])) && class_exists('Database') && method_exists('Database', 'getInstance')) {
            $DB = Database::getInstance();
            if ($DB) {
                $table = DB_PREFIX . 'blog';
                foreach ($state['set'] as $gid => $v) {
                    $gid = intval($gid);
                    $v   = max(0, intval($v));
                    if ($gid > 0) { $DB->query("UPDATE $table SET views=$v WHERE gid=$gid"); }
                }
                foreach ($state['dec'] as $gid => $n) {
                    $gid = intval($gid);
                    $n   = max(0, intval($n));
                    if ($gid > 0 && $n > 0) { $DB->query("UPDATE $table SET views=GREATEST(views-$n,0) WHERE gid=$gid"); }
                }
            }
        }

        // 指纹表只留 7 天，保证文件不会越滚越大
        $horizon = time() - 7 * 86400;
        foreach ($state['v'] as $gid => $fps) {
            if (!is_array($fps)) { unset($state['v'][$gid]); continue; }
            foreach ($fps as $fp => $ts) {
                if (intval($ts) < $horizon) { unset($state['v'][$gid][$fp]); }
            }
            if (empty($state['v'][$gid])) { unset($state['v'][$gid]); }
        }

        $file = tt_view_counter_file();
        $dir  = dirname($file);
        if (is_dir($dir) && is_writable($dir)) {
            $payload = serialize(array('day' => $state['day'], 'v' => $state['v']));
            $tmp = $file . '.tmp' . getmypid();
            // 临时文件 + rename：读者永远读不到半截文件
            if (@file_put_contents($tmp, "<?php exit;//" . $payload) !== false) {
                if (!@rename($tmp, $file)) { @unlink($tmp); }
            }
        }
        $state['dirty'] = false;
        $state['dec'] = array();
        $state['set'] = array();
    }
}

// 模板里只要 include 过本文件，页面结束就自动收尾一次
if (!defined('TT_VIEW_FLUSH_REGISTERED')) {
    define('TT_VIEW_FLUSH_REGISTERED', true);
    register_shutdown_function('tt_view_flush');
}

/* ============================================================
 * 一之补、评论自动翻译端点
 * ============================================================
 * 主题没有独立路由，但需要一个能被 fetch 调到的 JSON 接口。
 * 做法与下面 tt_vote 那段一致：在模板钩子文件里按 GET 参数提前接管请求。
 *
 * 放在这里而不是 header 里，是为了让端点在任何模板输出之前生效 ——
 * 一旦有 HTML 输出，header('Content-Type: application/json') 就发不出去了。
 */
if (isset($_GET['tt_trans']) && !defined('TT_TRANS_BOOT')) {
    define('TT_TRANS_BOOT', true);
    if (is_file(dirname(__FILE__) . '/trans.php')) {
        include_once dirname(__FILE__) . '/trans.php';
    }
    if (is_file(dirname(__FILE__) . '/trans_ajax.php')) {
        include_once dirname(__FILE__) . '/trans_ajax.php';
        if (function_exists('tt_trans_handle_request')) {
            tt_trans_handle_request();
        }
    }
}

/* ============================================================
 * 二、点赞 / 收藏 —— 拦掉脚本化批量投票
 * ============================================================
 * 内核 Log_Controller::addLike()/dislike()/collect() 里的 doAction('like_post') 等钩子
 * 在一切校验之前触发，且不传参数（gid 只能从 POST 读），所以这里可以提前掐掉。
 * 内核自身已按 (uid, ip) 去重并有 isTooFast() 频率限制，这里只补一层
 * 「明显是非浏览器请求」的拦截，避免被人拿脚本刷赞。
 */
if (!function_exists('tt_vote_guard')) {
    function tt_vote_guard() {
        $ua = function_exists('getUA') ? (string)getUA() : (isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '');
        if ($ua === '' || preg_match('/python-requests|curl\/|wget|go-http-client|okhttp|java\/|scrapy|aiohttp/i', $ua)) {
            if (class_exists('Output') && method_exists('Output', 'error')) {
                Output::error('异常请求');
            }
            exit;
        }
    }
}
addAction('like_post', 'tt_vote_guard');
addAction('dislike_post', 'tt_vote_guard');
addAction('collect_post', 'tt_vote_guard');

// 仅主题点赞组件使用：读取实际状态，或把游客身份交给内核模型撤销。
// 点赞仍走原生 addlike；不改 Emlog 内核和统计表。
if (isset($_GET['tt_vote']) && isset($_SERVER['HTTP_X_TT_VOTE']) && $_SERVER['HTTP_X_TT_VOTE'] === '1') {
    tt_vote_guard();
    header('Cache-Control: private, no-store');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        Output::error('请求方式不正确');
    }

    $action = $_GET['tt_vote'];
    $gid = Input::postIntVar('gid');
    if (!in_array($action, array('state', 'unlike'), true) || $gid <= 0 || !class_exists('Like_Model')) {
        Output::error('点赞功能暂不可用');
    }

    try {
        $logs = new Log_Model();
        $log = $logs->getDetail($gid);
        $uid = ISLOGIN === true ? (int)UID : 0;
        $ip = (string)getIp();
        $is_preview = $uid > 0 && ($uid === (int)($log['author'] ?? 0) || User::haveEditPermission());
        if (!$log || (!$is_preview && (($log['hide'] ?? 'y') !== 'n' || ($log['checked'] ?? 'n') !== 'y' || (int)($log['date'] ?? 0) > time()))) {
            Output::error('文章不存在');
        }
        if (!empty($log['password']) && (string)($_COOKIE['em_logpwd_' . $gid] ?? '') !== (string)$log['password']) {
            Output::error('请先解锁文章');
        }
        if ($uid === 0 && $ip === '') {
            Output::error('当前访客状态不可用');
        }

        $likes = new Like_Model();
        if ($action === 'unlike') {
            if ($uid !== 0) { Output::error('请刷新页面后重试'); }
            $parameters = (new ReflectionMethod($likes, 'unLike'))->getParameters();
            if (!isset($parameters[2]) || strtolower($parameters[2]->getName()) !== 'ip') {
                Output::error('当前 Emlog 版本暂未支持游客取消点赞');
            }
            if ($likes->isLiked($gid, $uid, $ip) && !$likes->unLike($uid, $gid, $ip)) {
                Output::error('取消点赞失败，请稍后重试');
            }
            $log = $logs->getDetail($gid);
        }
        Output::ok(array(
            'liked' => (bool)$likes->isLiked($gid, $uid, $ip),
            'count' => max(0, (int)($log['like_count'] ?? 0)),
        ));
    } catch (Throwable $e) {
        Output::error('点赞功能暂不可用，请稍后重试');
    }
}
