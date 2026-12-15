<?php
!defined('EMLOG_ROOT') && exit('access denied!');

if (!function_exists('tt_trans_db')) {
    function tt_trans_db() {
        if (class_exists('Database') && method_exists('Database', 'getInstance')) {
            return Database::getInstance();
        }
        if (class_exists('MySql') && method_exists('MySql', 'getInstance')) {
            return MySql::getInstance();
        }
        return null;
    }
}

if (!function_exists('tt_trans_table')) {
    function tt_trans_table() {
        return DB_PREFIX . 'aig_trans';
    }
}

if (!function_exists('tt_trans_table_sql')) {
    function tt_trans_table_sql() {
        $t = tt_trans_table();
        return "CREATE TABLE IF NOT EXISTS `$t` (
            `cid` int(11) unsigned NOT NULL,
            `src_hash` char(32) NOT NULL DEFAULT '',
            `lang` varchar(12) NOT NULL DEFAULT '',
            `text` text NOT NULL,
            `created` int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (`cid`),
            KEY `created` (`created`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    }
}

if (!function_exists('tt_trans_table_exists')) {

    function tt_trans_table_exists() {
        static $ok = null;
        if ($ok !== null) { return $ok; }

        $DB = tt_trans_db();
        if (!$DB) { return $ok = false; }

        $name = $DB->escape_string(tt_trans_table());
        $res = $DB->query("SHOW TABLES LIKE '$name'", true);
        if ($res && !is_bool($res) && $DB->fetch_array($res)) {
            return $ok = true;
        }

        $DB->query(tt_trans_table_sql(), true);

        $res = $DB->query("SHOW TABLES LIKE '$name'", true);
        if ($res && !is_bool($res) && $DB->fetch_array($res)) {
            return $ok = true;
        }

        return $ok = false;
    }
}

if (!function_exists('tt_trans_normalize')) {

    function tt_trans_normalize($text) {
        $s = strip_tags((string)$text);
        $s = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $s);
        $s = preg_replace('/[\s\x{3000}\x{00A0}]+/u', '', $s);
        return trim((string)$s);
    }
}

if (!function_exists('tt_trans_text_hash')) {
    function tt_trans_text_hash($text) {
        return md5(tt_trans_normalize($text));
    }
}

if (!function_exists('tt_trans_cjk_ratio')) {

    function tt_trans_cjk_ratio($text) {
        $s = preg_replace('/[\s\x{3000}]+/u', '', strip_tags((string)$text));
        $total = mb_strlen($s, 'UTF-8');
        if ($total <= 0) { return 0.0; }
        $cjk = preg_match_all('/[\x{4E00}-\x{9FFF}\x{3400}-\x{4DBF}]/u', $s);
        return $cjk / $total;
    }
}

if (!function_exists('tt_trans_strip_at')) {

    function tt_trans_strip_at($text) {
        $text = (string)$text;

        if (preg_match('/^(@[^\s：:]{1,40}\s*[：:]\s*)([\s\S]*)$/u', $text, $m)) {
            return array($m[1], $m[2]);
        }
        return array('', $text);
    }
}

if (!function_exists('tt_trans_is_reverse')) {

    function tt_trans_is_reverse() {
        $target = function_exists('tt_opt') ? trim((string)tt_opt('tt_trans_target')) : '中文';
        if ($target === '') { return false; }
        return !preg_match('/中文|简体|繁體|繁体/iu', $target);
    }
}

if (!function_exists('tt_trans_has_kana_hangul')) {

    function tt_trans_has_kana_hangul($text) {
        return preg_match('/[\x{3040}-\x{30FF}\x{31F0}-\x{31FF}\x{AC00}-\x{D7AF}\x{1100}-\x{11FF}]/u', (string)$text) === 1;
    }
}

if (!function_exists('tt_trans_need')) {

    function tt_trans_need($text) {
        $plain = trim(strip_tags((string)$text));

        if (function_exists('tt_trans_strip_at')) {
            $parts = tt_trans_strip_at($plain);
            if ($parts[1] !== '') { $plain = trim($parts[1]); }
        }
        $len = mb_strlen($plain, 'UTF-8');
        $min = function_exists('tt_opt_int') ? tt_opt_int('tt_trans_min_len', 1, 200) : 8;
        if ($len < $min) { return false; }

        if (preg_match('#^[\s\d\p{P}\p{S}]+$#u', $plain)) { return false; }

        $is_cjk_other = tt_trans_has_kana_hangul($plain);
        $cjk = tt_trans_cjk_ratio($plain);
        $looks_chinese = (!$is_cjk_other) && $cjk >= 0.4;

        if (tt_trans_is_reverse()) {

            return $looks_chinese;
        }

        return !$looks_chinese;
    }
}

if (!function_exists('tt_trans_get')) {

    function tt_trans_get($cid, $raw_text = null) {
        $cid = intval($cid);
        if ($cid <= 0) { return ''; }
        if (!tt_trans_table_exists()) { return ''; }

        $DB = tt_trans_db();
        if (!$DB) { return ''; }

        $t = tt_trans_table();
        $res = $DB->query("SELECT src_hash, text FROM `$t` WHERE cid=$cid LIMIT 1", true);
        if (!$res || is_bool($res)) { return ''; }
        $row = $DB->fetch_array($res);
        if (!$row) { return ''; }

        $text = (string)$row['text'];
        if ($text === '') { return ''; }

        if ($raw_text !== null) {
            if ((string)$row['src_hash'] !== tt_trans_text_hash($raw_text)) {
                return '';
            }
        }
        return $text;
    }
}

if (!function_exists('tt_trans_get_map')) {

    function tt_trans_get_map($cids, $raws_map = array()) {
        $out = array();
        if (empty($cids)) { return $out; }
        if (!tt_trans_table_exists()) { return $out; }

        $DB = tt_trans_db();
        if (!$DB) { return $out; }

        $in = array();
        foreach ($cids as $c) {
            $c = intval($c);
            if ($c > 0) { $in[] = $c; }
        }
        if (empty($in)) { return $out; }

        $t = tt_trans_table();
        $res = $DB->query("SELECT cid, src_hash, text FROM `$t` WHERE cid IN (" . implode(',', $in) . ")", true);
        if (!$res || is_bool($res)) { return $out; }
        while ($row = $DB->fetch_array($res)) {
            if (!$row) { continue; }
            $cid = intval($row['cid']);
            $text = (string)$row['text'];
            if ($text === '') { continue; }

            if (isset($raws_map[$cid])) {
                if ((string)$row['src_hash'] !== tt_trans_text_hash($raws_map[$cid])) { continue; }
            }
            $out[$cid] = $text;
        }
        return $out;
    }
}

if (!function_exists('tt_trans_prompt')) {

    function tt_trans_prompt($text, $target_lang = '中文') {
        return "把下面这段评论翻译成{$target_lang}。要求：\n"
            . "1. 只输出译文本身，不要加引号、不要写「翻译：」、不要解释。\n"
            . "2. 保留原文里出现的代码片段、网址不变。\n"
            . "3. 语气口语化，像博客评论区里说话，不要书面翻译腔。\n"
            . "4. 只有当整段几乎全是{$target_lang}时才原样输出；夹杂少量其他语言或少量专有名词时，仍然照常翻译。\n\n"
            . "原文：\n" . $text;
    }
}

if (!function_exists('tt_trans_system_prompt')) {
    function tt_trans_system_prompt() {
        return '你是一个专业的翻译，只做翻译，只输出译文。不添加任何解释、前言、引号或 markdown 标记。';
    }
}

if (!function_exists('tt_trans_ai_ready')) {
    function tt_trans_ai_ready() {
        if (!class_exists('AI') || !method_exists('AI', 'chat')) { return false; }
        if (class_exists('Option') && method_exists('Option', 'get')) {
            if ((string)Option::get('ai_model') === '') { return false; }
        }
        return true;
    }
}

if (!function_exists('tt_trans_do')) {

    function tt_trans_do($cid, $raw_text) {
        $cid = intval($cid);
        $raw_text = trim((string)$raw_text);
        if ($cid <= 0 || $raw_text === '') {
            return array('ok' => false, 'text' => '', 'msg' => '参数不合法');
        }
        if (!tt_trans_ai_ready()) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 模型未配置，请到「设置 → AI」选择模型');
        }

        $target = function_exists('tt_opt') ? (string)tt_opt('tt_trans_target') : '中文';
        if ($target === '') { $target = '中文'; }

        list($at_prefix, $body) = tt_trans_strip_at($raw_text);
        $body = trim($body);
        if ($body === '') {

            return array('ok' => false, 'text' => '', 'msg' => '内容只有 @ 昵称，无需翻译');
        }

        try {
            $resp = AI::chat(tt_trans_prompt($body, $target), tt_trans_system_prompt(), false);
        } catch (Throwable $e) {
            return array('ok' => false, 'text' => '', 'msg' => '翻译请求异常');
        }

        $resp = trim((string)$resp);
        if ($resp === '') {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 返回空内容');
        }
        if (strpos($resp, 'AI 模型未配置') === 0) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 模型未配置');
        }
        if (strpos($resp, '大模型处理异常') === 0) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 处理异常，请稍后重试');
        }
        if (preg_match('/^(\d{3})\./', $resp, $m)) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 请求失败（HTTP ' . $m[1] . '）');
        }

        $resp = preg_replace('/^(?:翻译|译文|Translation)\s*(?:：|:)\s*/u', '', $resp);

        if ($at_prefix !== '') {
            $tmp = tt_trans_strip_at($resp);
            $resp = trim($tmp[1]);
        }
        $resp = trim($resp, " \t\n\r\0\x0B\"'“”‘’");
        if ($resp === '') {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 返回内容为空');
        }

        $norm_src = tt_trans_normalize($body);
        $norm_out = tt_trans_normalize($resp);
        if ($norm_src === $norm_out) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 未产生译文，请稍后重试');
        }

        $final = $at_prefix . $resp;

        $DB = tt_trans_db();
        if (!$DB) {
            return array('ok' => false, 'text' => $final, 'msg' => '数据库不可用，译文无法缓存');
        }
        if (!tt_trans_table_exists()) {

            return array('ok' => true, 'text' => $final, 'msg' => '译文未能缓存：请给数据库 CREATE 权限');
        }

        $t = tt_trans_table();
        $h = $DB->escape_string(tt_trans_text_hash($raw_text));
        $txt = $DB->escape_string($final);
        $lang = $DB->escape_string($target);
        $now = time();
        $DB->query("REPLACE INTO `$t` (cid, src_hash, lang, text, created) VALUES ($cid, '$h', '$lang', '$txt', $now)", true);

        return array('ok' => true, 'text' => $final, 'msg' => '');
    }
}

if (!function_exists('tt_trans_batch')) {

    function tt_trans_batch($limit = 10) {
        $limit = max(1, intval($limit));
        $DB = tt_trans_db();
        if (!$DB || !tt_trans_table_exists()) {
            return array('done' => 0, 'fail' => 0, 'msg' => '数据表未建立');
        }

        $hashes = array();
        $t = tt_trans_table();
        $res = $DB->query("SELECT cid FROM `$t`", true);
        if ($res && !is_bool($res)) {
            while ($r = $DB->fetch_array($res)) {
                if ($r) { $hashes[intval($r['cid'])] = true; }
            }
        }

        $cand = array();
        $res = $DB->query("SELECT cid, comment FROM " . DB_PREFIX . "comment WHERE hide='n' ORDER BY cid DESC LIMIT 200", true);
        if ($res && !is_bool($res)) {
            while ($r = $DB->fetch_array($res)) {
                if (!$r) { continue; }
                $cid = intval($r['cid']);
                if (isset($hashes[$cid])) { continue; }
                if (!tt_trans_need($r['comment'])) { continue; }
                $cand[] = array('cid' => $cid, 'comment' => (string)$r['comment']);
                if (count($cand) >= $limit) { break; }
            }
        }

        $done = 0; $fail = 0;
        foreach ($cand as $c) {
            $r = tt_trans_do($c['cid'], $c['comment']);
            if ($r['ok']) { $done++; } else { $fail++; }
        }
        return array('done' => $done, 'fail' => $fail, 'msg' => '');
    }
}
