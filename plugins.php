<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_view_counter_file')) {
    function tt_view_counter_file() {
        return EMLOG_ROOT . '/content/cache/tt-view.php';
    }
}

if (!function_exists('tt_view_state')) {

    function &tt_view_state() {
        static $state = null;
        if ($state !== null) { return $state; }

        $state = array('day' => date('Ymd'), 'v' => array(), 'dec' => array(), 'set' => array(), 'cur' => array(), 'bump' => array(), 'dirty' => false);

        $file = tt_view_counter_file();
        if (!is_file($file) || !is_readable($file)) { return $state; }

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') { return $state; }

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

    function tt_view_fp() {
        $ip = function_exists('getIp') ? (string)getIp() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
        $ua = function_exists('getUA') ? (string)getUA() : (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '');
        return sha1($ip . '|' . $ua);
    }
}

if (!function_exists('tt_view_robotic')) {

    function tt_view_robotic() {
        $ua = function_exists('getUA') ? (string)getUA() : (isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '');
        $ua = trim($ua);
        if ($ua === '') { return true; }
        return (bool)preg_match('/bot|crawler|spider|robot|crawling|slurp|bingpreview|headless|python-requests|curl\/|wget|go-http-client|okhttp|java\/|scrapy|aiohttp/i', $ua);
    }
}

if (!function_exists('tt_view_ctx_gid')) {

    function tt_view_ctx_gid() {
        static $gid = null;
        if ($gid !== null) { return $gid; }
        $gid = 0;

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

    function tt_view_count_boot() {
        static $result = null;
        if ($result !== null) { return $result; }
        $result = 'ignored';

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

        $GLOBALS['views'] = $real;
    }
}

if (!function_exists('tt_view_flush')) {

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

            if (@file_put_contents($tmp, "<?php exit;//" . $payload) !== false) {
                if (!@rename($tmp, $file)) { @unlink($tmp); }
            }
        }
        $state['dirty'] = false;
        $state['dec'] = array();
        $state['set'] = array();
    }
}

if (!defined('TT_VIEW_FLUSH_REGISTERED')) {
    define('TT_VIEW_FLUSH_REGISTERED', true);
    register_shutdown_function('tt_view_flush');
}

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
