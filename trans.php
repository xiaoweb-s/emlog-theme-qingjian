<?php
!defined('EMLOG_ROOT') && exit('access denied!');

/**
 * ============================================================
 * 评论自动翻译 —— 核心逻辑
 * ============================================================
 *
 * 【为什么不改 comment 表】
 *   翻译结果属于「派生数据」，写进 comment.comment 会：
 *     · 覆盖原文，管理员再也看不到用户到底写了什么；
 *     · 评论编辑、审核、搜索全部受影响；
 *     · 卸载插件后脏数据留在核心表里。
 *   所以单独建 aig_trans 表，按 cid 索引。
 *
 * 【为什么翻译必须异步】
 *   AI::chat() 是同步阻塞的，一次几百毫秒到几秒。
 *   如果在渲染评论列表时同步翻译，一页 20 条评论会串行调 20 次模型 —— 页面直接卡死。
 *   所以：
 *     · 渲染时只查本地表，有译文就显示，没有就显示「翻译」按钮；
 *     · 点击按钮走 ajax，按需翻译那一条，结果写库。
 *   这样列表渲染永远是零额外延迟。
 *
 * 【语言判定】
 *   这里不引入语言检测库（体积大、准确率也就那样），用字符区间粗判：
 *   统计中日韩字符占比，占比高判为中文，否则判为外文需要翻译。
 *   对「中文评论需要译成英文」的场景用同一套逻辑的反向配置。
 */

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
    /**
     * 探测译文表是否存在
     *
     * 【为什么要自动建表】
     *   trans.php 是主题文件，主题没有 Emlog 插件的 callback_init 生命周期，
     *   没人会替我们建表。如果只在回调里建，结果就是：翻译能出结果、但永远存不进去，
     *   刷新页面后译文全部消失 —— 表现就是「每次都要点翻译」。
     *
     *   所以这里做成「首次使用即建表」，用 CREATE TABLE IF NOT EXISTS 保证幂等。
     *   建表失败时返回 false，翻译功能降级为「不缓存但仍可用」。
     */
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

        // 表不存在 → 尝试建一次
        $DB->query(tt_trans_table_sql(), true);

        // 建完再探一次，这次的结果才是可信的
        $res = $DB->query("SHOW TABLES LIKE '$name'", true);
        if ($res && !is_bool($res) && $DB->fetch_array($res)) {
            return $ok = true;
        }

        // 建表失败（无 CREATE 权限等）：本轮请求不再重试，避免每次查询都撞一次错误
        return $ok = false;
    }
}

if (!function_exists('tt_trans_normalize')) {
    /**
     * 归一化：用来判断「原文是否变过」。
     * 评论被编辑后 hash 变化，旧译文自动失效。
     */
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
    /**
     * 中文字符占比（0~1）
     *
     * 只看汉字（4E00-9FFF 及扩展 A），不算日文假名与韩文 ——
     * 假名/谚文同样属于「需要翻译的外文」，不该被算作中文。
     */
    function tt_trans_cjk_ratio($text) {
        $s = preg_replace('/[\s\x{3000}]+/u', '', strip_tags((string)$text));
        $total = mb_strlen($s, 'UTF-8');
        if ($total <= 0) { return 0.0; }
        $cjk = preg_match_all('/[\x{4E00}-\x{9FFF}\x{3400}-\x{4DBF}]/u', $s);
        return $cjk / $total;
    }
}

if (!function_exists('tt_trans_strip_at')) {
    /**
     * 剥掉楼中楼的「@昵称：」前缀
     *
     * 【为什么必须剥】
     *   内核在 Comment_Model::addComment() 里对回复做了这个拼接：
     *     $content = '@' . $comment['poster_raw'] . '：' . $content;
     *   所以楼中楼存的原文永远带一个中文昵称前缀。
     *
     *   直接整段丢给模型会出两种错：
     *     1. 模型看到中文昵称，判定「这段有中文成分」→ 触发「本身就是中文就原样输出」→ 不译；
     *     2. 或者把昵称也一起翻了，译文变成「@胖鸡：」这种改名的灾难。
     *   两者都是错的。正确做法：前缀不动，只译它后面的正文。
     *
     * 【定义位置】
     *   必须放在 tt_trans_need() 之前 —— 后者用 function_exists() 守卫调用它，
     *   虽然 PHP 文件级函数会整体预声明，但靠这个隐含规则太脆，显式放前更稳。
     *
     * @return array [前缀, 正文]；没有前缀时前缀为空串
     */
    function tt_trans_strip_at($text) {
        $text = (string)$text;
        // 匹配开头 @某人 后跟全角/半角冒号（内核固定用全角：，半角容错）
        if (preg_match('/^(@[^\s：:]{1,40}\s*[：:]\s*)([\s\S]*)$/u', $text, $m)) {
            return array($m[1], $m[2]);
        }
        return array('', $text);
    }
}

if (!function_exists('tt_trans_is_reverse')) {
    /**
     * 是否反向模式（把中文译成外文）
     *
     * 译文语言不是「中文/简体/繁体」时视为反向，判定逻辑整体对调。
     */
    function tt_trans_is_reverse() {
        $target = function_exists('tt_opt') ? trim((string)tt_opt('tt_trans_target')) : '中文';
        if ($target === '') { return false; }
        return !preg_match('/中文|简体|繁體|繁体/iu', $target);
    }
}

if (!function_exists('tt_trans_has_kana_hangul')) {
    /**
     * 是否含假名（日文）或谚文（韩文）
     *
     * 【为什么单列这一项】
     *   日文大量使用汉字（日本語、記事、役に立つ），如果只按「汉字占比」判断，
     *   一段日文可能算到 30%~50% 的「中文」占比，正好卡在 40% 阈值附近 ——
     *   长一点的日文评论会被误判成中文而不翻译。
     *   假名与谚文是日/韩的强信号，出现即说明不是中文。
     */
    function tt_trans_has_kana_hangul($text) {
        return preg_match('/[\x{3040}-\x{30FF}\x{31F0}-\x{31FF}\x{AC00}-\x{D7AF}\x{1100}-\x{11FF}]/u', (string)$text) === 1;
    }
}

if (!function_exists('tt_trans_need')) {
    /**
     * 这条评论是否需要翻译
     *
     * 正向模式（默认）：非中文 → 需要翻译
     *   判定顺序：
     *     1) 含假名/谚文 → 一定是外文，需要翻
     *     2) 否则汉字占比 < 40% → 视为外文，需要翻
     *     3) 汉字占比 >= 40% 且无假名 → 视为中文，不翻
     *
     * 反向模式（译文语言非中文）：中文评论才需要译
     */
    function tt_trans_need($text) {
        $plain = trim(strip_tags((string)$text));
        // 先剥 @昵称： 前缀再判断 —— 昵称是中文不代表正文是中文
        if (function_exists('tt_trans_strip_at')) {
            $parts = tt_trans_strip_at($plain);
            if ($parts[1] !== '') { $plain = trim($parts[1]); }
        }
        $len = mb_strlen($plain, 'UTF-8');
        $min = function_exists('tt_opt_int') ? tt_opt_int('tt_trans_min_len', 1, 200) : 8;
        if ($len < $min) { return false; }

        // 纯数字 / 纯标点 / 纯表情，不译
        if (preg_match('#^[\s\d\p{P}\p{S}]+$#u', $plain)) { return false; }

        // 日文 / 韩文的强信号：有假名或谚文就不是中文
        $is_cjk_other = tt_trans_has_kana_hangul($plain);
        $cjk = tt_trans_cjk_ratio($plain);
        $looks_chinese = (!$is_cjk_other) && $cjk >= 0.4;

        if (tt_trans_is_reverse()) {
            // 反向：中文评论才需要译
            return $looks_chinese;
        }
        // 正向：非中文评论才需要译
        return !$looks_chinese;
    }
}

if (!function_exists('tt_trans_get')) {
    /**
     * 取已缓存的译文
     *
     * 【必须校验 src_hash】
     *   评论是可以在后台编辑的。如果只按 cid 取译文，
     *   管理员改过原文之后，页面还会显示旧译文 —— 那是错的，而且很难发现。
     *   hash 不符一律视为未翻译，等用户重新点「翻译」。
     */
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

        // 调用方给了原文就校验 hash；没给就信任缓存
        if ($raw_text !== null) {
            if ((string)$row['src_hash'] !== tt_trans_text_hash($raw_text)) {
                return '';
            }
        }
        return $text;
    }
}

if (!function_exists('tt_trans_get_map')) {
    /**
     * 一次查出整页评论的译文，避免逐条查库
     *
     * 【必须校验 src_hash】
     *   预取是批量拿的，如果不按当前原文校验 hash，
     *   评论被后台编辑后这里会给出过期译文 —— 比不显示更糟。
     *
     * @param array $cids      评论 ID 列表
     * @param array $raws_map  cid => 当前原文（用于校验；不传则信任缓存）
     * @return array cid => text
     */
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
            // 传了原文就校验 hash，原文改过则丢弃这条缓存
            if (isset($raws_map[$cid])) {
                if ((string)$row['src_hash'] !== tt_trans_text_hash($raws_map[$cid])) { continue; }
            }
            $out[$cid] = $text;
        }
        return $out;
    }
}

if (!function_exists('tt_trans_prompt')) {
    /**
     * 翻译提示词
     *
     * 关键约束：
     *   · 明确「只输出译文」，不要解释、不要引号、不要重复原文；
     *   · 保留代码、链接不动；
     *   · 语气自然口语化，不要书面翻译腔。
     *
     * 【第 4 条必须写清「整段都是」，不能只写「有中文」】
     *   原来写的是「如果内容本身就是中文，原样输出」。
     *   楼中楼的 @昵称： 前缀带中文，模型会误判成「有中文成分」而不译 ——
     *   这就是「层主能译、楼里不译」的根因。
     *   改成「整段几乎全是中文时才原样输出」，并把前缀在调用处剥掉，
     *   两道保险叠加。
     */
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
    /**
     * 真正调 AI 翻译一条评论并入库
     *
     * 返回 array('ok' => bool, 'text' => 译文, 'msg' => 错误信息)
     */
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

        // 楼中楼原文形如 "@肥鸡： Powered by Android"。
        // 前缀原样保留，只把后面的正文送去翻译 —— 否则模型会把昵称一起翻掉，
        // 或者因为「含中文」而触发「原样输出」。
        list($at_prefix, $body) = tt_trans_strip_at($raw_text);
        $body = trim($body);
        if ($body === '') {
            // 除了 @某人 什么都没说，没什么可译的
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

        // 模型偶尔会自作多情加引号或前缀，剥掉
        //
        // 【正则写法注意】
        //   不能写成 /^(翻译[:：]\s*)/ ——  字符类里紧跟方括号后的 "[:"
        //   会被 PCRE 当成 POSIX 字符类（如 [:alpha:]）的开头，
        //   整个模式会匹配异常，轻则剥不掉前缀，重则把正文吃成空串。
        //   这里用 (?:...) 分组明确列出两种冒号。
        $resp = preg_replace('/^(?:翻译|译文|Translation)\s*(?:：|:)\s*/u', '', $resp);
        // 如果模型自己也回了个 @前缀，去掉，避免「@肥鸡： @肥鸡： xxx」双层
        if ($at_prefix !== '') {
            $tmp = tt_trans_strip_at($resp);
            $resp = trim($tmp[1]);
        }
        $resp = trim($resp, " \t\n\r\0\x0B\"'“”‘’");
        if ($resp === '') {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 返回内容为空');
        }

        // 【译文与原文一模一样 = 没翻译】
        //   模型有时候会「原样输出」偷懒（尤其短句、专有名词多的句子）。
        //   这种情况必须当成失败处理，否则会把没译的内容当译文缓存下来，
        //   页面显示「译文 @肥鸡： Powered by Android」——就是截图里那个现象。
        $norm_src = tt_trans_normalize($body);
        $norm_out = tt_trans_normalize($resp);
        if ($norm_src === $norm_out) {
            return array('ok' => false, 'text' => '', 'msg' => 'AI 未产生译文，请稍后重试');
        }

        // 拼回 @前缀
        $final = $at_prefix . $resp;

        // 入库
        $DB = tt_trans_db();
        if (!$DB) {
            return array('ok' => false, 'text' => $final, 'msg' => '数据库不可用，译文无法缓存');
        }
        if (!tt_trans_table_exists()) {
            // 建表失败时仍然把译文返回给用户（至少这次能看），
            // 但明确告知没缓存，否则又是「下次还得点」的静默失效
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
    /**
     * 批量预翻译（后台用，或页面首次加载时异步触发）
     *
     * @param int $limit 本次最多翻译几条
     * @return array 结果统计
     */
    function tt_trans_batch($limit = 10) {
        $limit = max(1, intval($limit));
        $DB = tt_trans_db();
        if (!$DB || !tt_trans_table_exists()) {
            return array('done' => 0, 'fail' => 0, 'msg' => '数据表未建立');
        }

        // 找「没译文且原文不是中文」的评论
        $hashes = array();
        $t = tt_trans_table();
        $res = $DB->query("SELECT cid FROM `$t`", true);
        if ($res && !is_bool($res)) {
            while ($r = $DB->fetch_array($res)) {
                if ($r) { $hashes[intval($r['cid'])] = true; }
            }
        }

        // 只取最近 200 条评论做候选，避免一次扫全表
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
