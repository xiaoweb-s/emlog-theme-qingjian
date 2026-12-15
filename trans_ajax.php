<?php

if (!function_exists('tt_trans_handle_request')) {
    function tt_trans_handle_request() {
        if (!isset($_GET['tt_trans'])) { return; }

        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper($_SERVER['REQUEST_METHOD']) !== 'POST') {
            if (class_exists('Output') && method_exists('Output', 'error')) {
                Output::error('请求方式不正确');
            }
            exit;
        }

        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : '';
        $ref  = isset($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : '';
        if ($ref !== '' && $host !== '') {
            $ref_host = parse_url($ref, PHP_URL_HOST);
            $host_only = preg_replace('/:\d+$/', '', $host);
            if ($ref_host && strcasecmp($ref_host, $host_only) !== 0) {
                Output::error('来源校验失败');
                exit;
            }
        }

        $cid = class_exists('Input') && method_exists('Input', 'postIntVar')
            ? Input::postIntVar('cid')
            : (isset($_POST['cid']) ? intval($_POST['cid']) : 0);

        if ($cid <= 0) {
            Output::error('参数不合法');
            exit;
        }

        if (!function_exists('tt_trans_do')) {
            Output::error('翻译功能未启用');
            exit;
        }

        $DB = tt_trans_db();
        if (!$DB) {
            Output::error('数据库不可用');
            exit;
        }

        $row = null;
        $res = $DB->query("SELECT cid, comment, hide FROM " . DB_PREFIX . "comment WHERE cid=" . $cid . " LIMIT 1", true);
        if ($res && !is_bool($res)) { $row = $DB->fetch_array($res); }

        if (!$row) {
            Output::error('评论不存在');
            exit;
        }

        $is_admin = (defined('UID') && intval(UID) > 0)
            && ((class_exists('User') && method_exists('User', 'haveEditPermission') && User::haveEditPermission())
                || (defined('ROLE') && in_array(ROLE, array('admin', 'editor'), true)));
        if (isset($row['hide']) && $row['hide'] === 'y' && !$is_admin) {
            Output::error('评论不存在');
            exit;
        }

        $raw = (string)$row['comment'];
        if (trim($raw) === '') {
            Output::error('评论内容为空');
            exit;
        }

        $cached = tt_trans_get($cid, $raw);
        if ($cached !== '') {
            Output::ok(array('text' => $cached, 'cached' => 1));
            exit;
        }

        $r = tt_trans_do($cid, $raw);
        if (!$r['ok']) {
            Output::error($r['msg'] !== '' ? $r['msg'] : '翻译失败，请稍后重试');
            exit;
        }

        Output::ok(array('text' => $r['text'], 'cached' => 0));
        exit;
    }
}
