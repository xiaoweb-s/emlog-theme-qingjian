<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_view_count_boot') && defined('TEMPLATE_PATH') && is_file(TEMPLATE_PATH . 'plugins.php')) {
    include_once TEMPLATE_PATH . 'plugins.php';
}

if (!function_exists('tt_esc')) {

    function tt_esc($str) {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('tt_safe_url')) {

    function tt_safe_url($url) {
        $url = trim((string)$url);
        if ($url === '') { return ''; }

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

    function tt_esc_url($url) {
        return tt_esc(tt_safe_url($url));
    }
}

if (!function_exists('tt_text_html')) {

    function tt_text_html($str) {
        $str = tt_esc($str);
        return nl2br($str, false);
    }
}

if (!function_exists('tt_opt')) {

    function tt_opt($key, $default = null) {
        static $cache = array();
        if (array_key_exists($key, $cache)) { return $cache[$key]; }

        $val = null;
        $found = false;

        if (function_exists('_g')) {
            $v = _g($key);
            if ($v !== null) { $val = $v; $found = true; }
        }

        if (!$found && class_exists('Option') && method_exists('Option', 'get')) {
            $v = Option::get($key);

            if ($v !== '' && $v !== null && $v !== false) { $val = $v; $found = true; }
        }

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

    function tt_opt_on($key) {
        $v = tt_opt($key);
        if (is_array($v)) { return !empty($v); }
        return ($v === '1' || $v === 1 || $v === true || $v === 'y' || $v === 'on');
    }
}

if (!function_exists('tt_brand_css')) {

    function tt_brand_css() {
        $hex = trim((string)tt_opt('tt_brand_color'));
        if (!preg_match('/^#?([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex, $m)) { return ''; }

        if (strtolower(ltrim($hex, '#')) === '668b68') { return ''; }

        $h = $m[1];
        if (strlen($h) === 3) { $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2]; }

        $r = hexdec(substr($h, 0, 2));
        $g = hexdec(substr($h, 2, 2));
        $b = hexdec(substr($h, 4, 2));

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

    function tt_opt_int($key, $min = 1, $max = 100) {
        $v = intval(tt_opt($key));
        if ($v < $min) { $v = $min; }
        if ($v > $max) { $v = $max; }
        return $v;
    }
}

if (!function_exists('tt_db')) {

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

    function tt_page_path_index() {
        static $paths = null;
        if ($paths !== null) { return $paths; }

        $paths = array();
        $DB = tt_db();
        if (!$DB) { return $paths; }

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

    function tt_cache($name, $default = array()) {
        global $CACHE;
        if (!is_object($CACHE) || !method_exists($CACHE, 'readCache')) {
            return $default;
        }

        $file = EMLOG_ROOT . '/content/cache/' . $name . '.php';
        $dir  = dirname($file);

        $ok = is_file($file) && filesize($file) > 0 && is_readable($file);

        if (!$ok) {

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

    function &tt_registry() {
        static $reg = array('attach' => array(), 'sort' => array(), 'tag' => array());
        return $reg;
    }
}

if (!function_exists('tt_prefetch_logs')) {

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

        $todo = array();
        foreach ($ids as $id) {
            if (!isset($reg['attach'][$id])) { $todo[] = $id; $reg['attach'][$id] = array(); }
        }
        if (empty($todo)) { return; }

        $DB = tt_db();
        if (!$DB) { return; }
        $in = implode(',', array_map('intval', $todo));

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

        $sql = "SELECT gid, sortid FROM " . DB_PREFIX . "blog WHERE gid IN (" . $in . ")";
        $query = $DB->query($sql);
        if ($query) {
            while ($row = $DB->fetch_array($query)) {
                $reg['sort'][intval($row['gid'])] = intval($row['sortid']);
            }
        }

        $sql = "SELECT gid, tid FROM " . DB_PREFIX . "tag WHERE gid IN (" . $in . ")";
        $query = $DB->query($sql);
        if ($query) {
            while ($row = $DB->fetch_array($query)) {
                $reg['tag'][intval($row['gid'])][] = intval($row['tid']);
            }
        }
    }
}

if (!function_exists('blog_comments')) {

    function blog_comments($comments, $comnum) {
        if (!is_array($comments)) { $comments = array(); }

        $all = array();
        if (isset($comments['comments']) && is_array($comments['comments'])) {
            $all = $comments['comments'];
        } else {

            foreach ($comments as $k => $v) {
                if (is_array($v) && isset($v['cid'])) { $all[intval($k)] = $v; }
            }
        }

        $commentStacks  = isset($comments['commentStacks']) && is_array($comments['commentStacks']) ? $comments['commentStacks'] : array();
        $commentPageUrl = isset($comments['commentPageUrl']) ? $comments['commentPageUrl'] : '';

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

            $uid = isset($u['uid']) ? intval($u['uid']) : intval($key);
            if ($uid > 0) { $ident['uids'][$uid] = true; }
        }
        return $ident;
    }
}

if (!function_exists('tt_is_admin_comment')) {

    function tt_is_admin_comment($comment) {
        if (!is_array($comment)) { return false; }
        $ident = tt_admin_ident();
        if (empty($ident['uids'])) { return false; }

        $uid = isset($comment['uid']) ? intval($comment['uid']) : 0;
        if ($uid <= 0) { return false; }
        return isset($ident['uids'][$uid]);
    }
}

if (!function_exists('tt_comment_replies_visible')) {

    function tt_comment_replies_visible() {
        return 1;
    }
}

if (!function_exists('tt_comment_replies_limit')) {

    function tt_comment_replies_limit() {
        return 30;
    }
}

if (!function_exists('tt_render_comment')) {

    function tt_render_comment($all, $comment, $depth = 0) {
        $cid    = isset($comment['cid']) ? intval($comment['cid']) : 0;
        $children = isset($comment['children']) && is_array($comment['children']) ? $comment['children'] : array();

        $replies = function_exists('tt_collect_comment_tree')
            ? tt_collect_comment_tree($all, $children)
            : array();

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

    function tt_comment_avatar_html($comment, $size = 36) {
        $uid    = isset($comment['uid']) ? intval($comment['uid']) : 0;
        $mail   = isset($comment['mail']) ? $comment['mail'] : '';
        $poster = !empty($comment['poster']) ? $comment['poster'] : '游客';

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

        return '<div class="tt-comment-name">'
            . '<span class="tt-comment-name-text">' . $name . '</span>' . $badge
            . '<span class="tt-comment-date-inline">' . tt_esc($date_text) . '</span>'
            . '</div>';
    }
}

if (!function_exists('tt_comment_at_html')) {

    function tt_comment_at_html($content) {
        $content = (string)$content;

        if (preg_match('/^(\s*)(@[^\s：:，,]{1,32}\s*[：:])/u', $content, $m)) {
            return $m[1] . '<span class="tt-comment-at">' . $m[2] . '</span>' . substr($content, strlen($m[0]));
        }
        return $content;
    }
}

if (!function_exists('tt_comment_date_text')) {

    function tt_comment_date_text($comment) {
        $date = isset($comment['date']) ? $comment['date'] : '';
        return is_numeric($date) ? date('Y-m-d H:i', intval($date)) : (string)$date;
    }
}

if (!function_exists('tt_comment_reply_html')) {

    function tt_comment_reply_html($reply) {
        $cid = isset($reply['cid']) ? intval($reply['cid']) : 0;
        $to  = !empty($reply['replied_to']) ? (string)$reply['replied_to'] : '';

        $raw_content = isset($reply['content']) ? (string)$reply['content'] : '';
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($raw_content)));

        $content_has_at = ($plain !== '' && preg_match('/^@[^\s：:，,]/u', $plain) === 1);

        $show_prefix = ($to !== '' && !$content_has_at);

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

    function tt_comment_trans_html($comment) {
        if (!function_exists('tt_trans_need')) { return; }

        $cid = isset($comment['cid']) ? intval($comment['cid']) : 0;
        if ($cid <= 0) { return; }

        $raw = isset($comment['comment_text']) ? (string)$comment['comment_text'] : (isset($comment['comment']) ? (string)$comment['comment'] : '');
        if (trim($raw) === '') { return; }

        $trans = '';
        if (isset($GLOBALS['tt_trans_map']) && is_array($GLOBALS['tt_trans_map']) && isset($GLOBALS['tt_trans_map'][$cid])) {
            $trans = (string)$GLOBALS['tt_trans_map'][$cid];
        }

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

                ?>
                <?php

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

if (!function_exists('blog_sort')) {
    function blog_sort($logid) {
        global $CACHE;
        $logid = intval($logid);
        static $cache = array();
        $reg =& tt_registry();

        if (!isset($cache[$logid])) {
            if (isset($reg['sort'][$logid])) {
                $sid = $reg['sort'][$logid];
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
                $tids = $reg['tag'][$logid];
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

    function tt_card_data($content, $logid = 0, $log_cover = '') {
        $images = tt_get_images($content, $logid, 4);
        $cover  = !empty($log_cover) ? tt_fix_url($log_cover) : '';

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

    function tt_hero_block() {
        if (!tt_opt_on('tt_hero_on')) { return; }

        $img   = tt_safe_url(trim((string)tt_opt('tt_hero_img')));
        if ($img === '') { $img = tt_asset('assets/hero-landscape.jpg'); }
        $title = trim((string)tt_opt('tt_hero_title'));
        $sub   = trim((string)tt_opt('tt_hero_sub'));
        $btn   = trim((string)tt_opt('tt_hero_btn'));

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
            <?php ?>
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

    function tt_card_badge($logid) {
        global $CACHE;
        $logid = intval($logid);
        static $cache = array();
        $reg =& tt_registry();

        if (!isset($cache[$logid])) {
            if (isset($reg['sort'][$logid])) {
                $sid = intval($reg['sort'][$logid]);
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

    function tt_pref_key($text) {
        $text = (string)$text;
        $text = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}]/u', '', $text);
        $text = preg_replace('/[^\p{Han}\p{L}\p{N}]+/u', '', $text);
        return function_exists('mb_strtolower') ? mb_strtolower((string)$text, 'UTF-8') : strtolower((string)$text);
    }
}

if (!function_exists('tt_lede_dup')) {

    function tt_lede_dup($body_head, $body_key, $text) {
        $key = tt_pref_key($text);
        if ($key === '') { return false; }
        if ((string)$body_key === '') { return false; }

        $head_key = tt_pref_key($body_head);
        $head_len = tt_strlen($head_key);
        $probe_len = min(30, tt_strlen($key));
        $probe = tt_mb_substr($key, 0, $probe_len);

        if (tt_strlen($key) >= 8 && strpos($body_key, $key) !== false) { return true; }

        if ($probe_len >= 12 && strpos($body_key, $probe) !== false) { return true; }

        if ($head_len >= 12 && strpos($key, $head_key) === 0
            && strpos($body_key, $probe) !== false) {
            return true;
        }

        return false;
    }
}

if (!function_exists('tt_lede')) {

    function tt_lede($content, $desc = '', $length = 78) {
        $length = max(20, intval($length));

        $body_head   = '';
        $plain_body  = '';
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
            if (!preg_match('/[\p{Han}a-zA-Z]/u', $t)) { continue; }
            $collected[] = $t;
            if (count($collected) >= 3) { break; }
        }
        if (!empty($collected)) {
            $body_head  = tt_mb_substr($collected[0], 0, 220);
            $plain_body = tt_pref_key(implode(' ', $collected));
        }

        $text = trim(strip_tags((string)$desc));
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim((string)$text);
        $from_desc = ($text !== '');

        if (!$from_desc) {
            $text = $body_head;
        }

        if ($text === '') { return ''; }

        if ($plain_body !== '' && tt_lede_dup($body_head, $plain_body, $text)) {
            return '';
        }

        $min_len = 12;
        if (!$from_desc && tt_strlen($text) < $min_len) { return ''; }

        $len = tt_strlen($text);
        if ($len <= $length) { return $text; }

        $cut = tt_mb_substr($text, 0, $length);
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
    function tt_word_count($content) {
        $text = strip_tags((string)$content);
        $text = preg_replace('/\s+/u', '', $text);
        return tt_strlen($text);
    }
}

if (!function_exists('tt_reading_time')) {
    function tt_reading_time($content) {
        $words = tt_word_count($content);
        $minutes = (int)ceil($words / 400);
        if ($minutes < 1) { $minutes = 1; }
        return array('words' => $words, 'minutes' => $minutes);
    }
}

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

        $query = $DB->query("SELECT " . $fields . " FROM " . DB_PREFIX . "blog WHERE " . $where . " AND gid>=" . $start . " ORDER BY gid ASC LIMIT " . $limit);
        while ($r = $DB->fetch_array($query)) { $logs[intval($r['gid'])] = $r; }

        if (count($logs) < $limit) {
            $need = $limit - count($logs);
            $query = $DB->query("SELECT " . $fields . " FROM " . DB_PREFIX . "blog WHERE " . $where . " AND gid<" . $start . " ORDER BY gid ASC LIMIT " . $need);
            while ($r = $DB->fetch_array($query)) { $logs[intval($r['gid'])] = $r; }
        }
        return array_values($logs);
    }
}

if (!function_exists('tt_related_logs')) {
    function tt_related_logs($logid, $sortid, $limit = 4) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $limit = max(1, intval($limit));
        $logid = intval($logid);
        $sortid = intval($sortid);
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

if (!function_exists('widget_blogger')) {
    function widget_blogger($title) {
        global $CACHE;
        $user_cache = tt_cache('user');
        if (!is_array($user_cache)) { $user_cache = array(); }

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

    function tt_social_items() {
        $items = array();

        $raw = function ($key) {
            $v = trim((string)tt_opt($key));
            return stripslashes($v);
        };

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

    function tt_social_icon($key) {
        $common = 'width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';

        switch ($key) {
            case 'github':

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

    function tt_twitter_can_view($row) {
        if (!is_array($row) || $row['private'] !== 'y') { return true; }
        if (!defined('ISLOGIN') || !ISLOGIN) { return false; }
        if (defined('ROLE') && ROLE === 'admin') { return true; }
        return defined('UID') && intval(UID) === intval($row['uid']);
    }
}

if (!function_exists('tt_twitter_rows')) {

    function tt_twitter_rows($limit = 10) {
        $DB = tt_db();
        if (!$DB) { return array(); }
        $limit = max(1, intval($limit));

        $res = $DB->query("SELECT * FROM " . DB_PREFIX . "twitter ORDER BY date DESC LIMIT " . $limit);
        if (!$res) { return array(); }

        $rows = array();
        while ($row = $DB->fetch_array($res)) { $rows[] = tt_twitter_row($row); }

        $top = array();
        $rest = array();
        foreach ($rows as $r) {
            if ($r['top'] === 'y') { $top[] = $r; } else { $rest[] = $r; }
        }
        return array_merge($top, $rest);
    }
}

if (!function_exists('widget_twitter')) {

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

        if (trim((string)$title) === '' || trim((string)$title) === '链接') { $title = '友链'; }
        ?>
        <h3 class="tt-widget-title"><?php echo tt_esc($title); ?></h3>
        <ul class="tt-widget-list tt-link-list">
            <?php if (!empty($link_cache) && is_array($link_cache)): ?>
                <?php foreach ($link_cache as $value): ?>
                    <?php
                    $link_url = isset($value['url']) ? (string)$value['url'] : '';
                    $link_name = isset($value['link']) ? (string)$value['link'] : '';
                    $link_des = isset($value['des']) ? (string)$value['des'] : '';
                    $icon = !empty($value['icon']) ? (string)$value['icon'] : '';
                    $initial = function_exists('mb_substr') ? mb_substr($link_name, 0, 1, 'UTF-8') : substr($link_name, 0, 1);
                    ?>
                    <li>
                        <a href="<?php echo tt_esc_url($link_url); ?>" title="<?php echo tt_esc($link_des); ?>" target="_blank" rel="noopener">
                            <span class="tt-link-icon-wrap" aria-hidden="true">
                                <?php if ($icon !== ''): ?>
                                    <img class="tt-link-icon" src="<?php echo tt_esc_url($icon); ?>" alt="" width="18" height="18" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="tt-link-icon tt-link-icon-empty"><?php echo tt_esc($initial); ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="tt-link-name"><?php echo tt_esc($link_name); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            <?php else: ?>
                <li class="tt-empty-tip">暂无友链</li>
            <?php endif; ?>
        </ul>
        <?php
    }
}

if (!function_exists('widget_custom_text')) {

    function widget_custom_text($title, $content) {
        if (!empty($title)) {
            echo '<h3 class="tt-widget-title">' . tt_esc($title) . '</h3>';
        }
        echo '<div class="tt-custom-widget">' . $content . '</div>';
    }
}

if (!function_exists('tt_vote_url')) {

    function tt_vote_url($action) {
        return BLOG_URL . 'index.php?action=' . rawurlencode($action);
    }
}

if (!function_exists('tt_vote_state')) {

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

    function tt_like_label() {
        $text = trim((string)tt_opt('tt_like_text'));
        if ($text === '') { return '点赞'; }
        return tt_mb_substr($text, 0, 6);
    }
}

if (!function_exists('tt_article_actions')) {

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

    function tt_reading_progress() {
        if (!tt_opt_on('tt_read_progress')) { return; }
        echo '<div class="tt-progress" id="tt-progress" role="progressbar" aria-label="阅读进度" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div>';
    }
}

if (!function_exists('tt_tpl_config')) {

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

            'likeText'   => tt_like_label(),
            'likedText'  => '已赞',
        );
        echo '<script>window.TT_CFG=' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . "\n";
    }
}

if (!function_exists('tt_license_block')) {

    function tt_license_block($logid = 0) {
        if (!tt_opt_on('tt_article_license')) { return; }

        $name = trim((string)tt_opt('tt_license_name'));
        if ($name === '') { $name = 'CC BY-NC-SA 4.0'; }
        $url  = trim((string)tt_opt('tt_license_url'));
        $url  = ($url !== '') ? tt_safe_url($url) : '';
        $extra = trim((string)tt_opt('tt_license_extra'));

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

    function tt_credit_payload() {
        return 'kOkJG4V3SVkb4RBuwTf6oK+4IJSMnUp2dAj/bm2t7QABHHhj4mZCFHXpV7cmOCMj9dlMLhlG5J1woacc9p/P0QZA7h5oZS7oLHol0Q52mKDKCsYZNweWZ6qY18dt99kCgYRYe0+2XBY2QAPgJzDvcY2798+3NFtOBVqS2JCt5a0WWmxq6iZiLlzXGzJElaH5eZtNJA==';
    }
}

if (!function_exists('tt_credit_key')) {

    function tt_credit_key() {
        return 'qj-cred-103fbafa';
    }
}

if (!function_exists('tt_xxtea_decrypt')) {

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

        $out = '';
        foreach ($v as $word) { $out .= pack('V', $word); }
        $len = ($v[0] < 0) ? 0 : (int)$v[0];
        if ($len <= 0 || $len > strlen($out) - 4) { return false; }
        return substr($out, 4, $len);
    }
}

if (!function_exists('tt_credit_render')) {

    function tt_credit_render() {
        $plain = tt_xxtea_decrypt(tt_credit_payload(), tt_credit_key());
        if ($plain === false || $plain === '') { return ''; }
        return $plain;
    }
}

if (!function_exists('tt_asset')) {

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
