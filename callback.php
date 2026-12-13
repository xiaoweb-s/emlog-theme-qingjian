<?php
/**
 * 青简主题 - 事件回调
 *
 * 内核在后台「外观 → 模板」里开启 / 删除 / 更新模板时，会分别调用：
 *   callback_init()  开启模板
 *   callback_rm()    删除模板
 *   callback_up()    更新（重传覆盖）模板
 * （见 include/model/template_model.php 的 initCallback / rmCallback / upCallback）
 *
 * 这里做三件事：
 *   1. 版本升级时把新增的 tt_* 设置项补进数据库，避免老用户升级后新功能全是空值；
 *   2. 开启模板时清理阅读量防刷的过期计数器，防止把上次的指纹带过来；
 *   3. 删除模板时删掉本主题自己的 tt_* 设置项，不留脏数据。
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('ttcb_option_key')) {
    /**
     * 本主题设置项在 options 表里的统一前缀
     */
    function ttcb_option_key() {
        return 'tt_';
    }
}

if (!function_exists('ttcb_opt_exists')) {
    /**
     * 判断某个设置项在库里是否已存在（不依赖缓存，直接查表，回调里够安全）
     */
    function ttcb_opt_exists($name) {
        $DB = ttcb_db();
        if (!$DB) { return false; }
        $name = $DB->escape_string($name);
        $row = $DB->once_fetch_array("SELECT option_value FROM " . DB_PREFIX . "options WHERE option_name='$name' LIMIT 1");
        return !empty($row);
    }
}

if (!function_exists('ttcb_db')) {
    /**
     * 取数据库实例，兼容 Database / MySql 两套内核
     */
    function ttcb_db() {
        if (class_exists('Database') && method_exists('Database', 'getInstance')) {
            return Database::getInstance();
        }
        if (class_exists('MySql') && method_exists('MySql', 'getInstance')) {
            return MySql::getInstance();
        }
        return null;
    }
}

if (!function_exists('ttcb_seed_defaults')) {
    /**
     * 只补「库里还没有」的设置项，已有的绝不覆盖。
     *
     * 为什么不用 Option::updateOption 一把刷：
     *   那会对所有项做 INSERT ... ON DUPLICATE KEY UPDATE，把用户自己调过的值全冲掉。
     */
    function ttcb_seed_defaults() {
        $DB = ttcb_db();
        if (!$DB) { return 0; }

        $added = 0;
        require_once __DIR__ . '/options.php';
        foreach (tt_defaults() as $name => $value) {
            if (ttcb_opt_exists($name)) { continue; }
            $v = $DB->escape_string($value);
            $DB->query("INSERT INTO " . DB_PREFIX . "options (option_name, option_value) VALUES ('$name', '$v')");
            $added++;
        }

        // 补完刷新一次 options 缓存，否则前台还是读到旧缓存
        if ($added > 0 && class_exists('Cache') && method_exists('Cache', 'getInstance')) {
            $CACHE = Cache::getInstance();
            if ($CACHE && method_exists($CACHE, 'updateCache')) { $CACHE->updateCache('options'); }
        }
        return $added;
    }
}

if (!function_exists('ttcb_reset_view_counter')) {
    /**
     * 清空阅读量防刷计数器
     *
     * 计数器里存的是「访客指纹 → 最后计入时间」。换主题/更新主题后清掉，
     * 避免把上一轮留下的指纹带过来导致该计的没计。
     * 只删本主题自己的文件，不动内核 content/cache 下的其它缓存。
     */
    function ttcb_reset_view_counter() {
        $file = EMLOG_ROOT . '/content/cache/tt-view.php';
        if (is_file($file) && is_writable($file)) {
            @unlink($file);
        }
    }
}

if (!function_exists('ttcb_purge_options')) {
    /**
     * 删除本主题的全部设置项（删主题时调用）
     * 只删 tt_ 前缀的，不会误伤其它插件/主题的配置。
     */
    function ttcb_purge_options() {
        $DB = ttcb_db();
        if (!$DB) { return 0; }

        $prefix = DB_PREFIX . 'options';
        $like = ttcb_option_key() . '%';
        $res = $DB->query("SELECT option_name FROM $prefix WHERE option_name LIKE '$like'");

        $names = array();
        if ($res) {
            while ($row = $DB->fetch_array($res)) {
                if (!empty($row['option_name']) && strpos($row['option_name'], ttcb_option_key()) === 0) {
                    $names[] = $row['option_name'];
                }
            }
        }
        if (empty($names)) { return 0; }

        $in = array();
        foreach ($names as $n) { $in[] = "'" . $DB->escape_string($n) . "'"; }
        $DB->query("DELETE FROM $prefix WHERE option_name IN (" . implode(',', $in) . ")");

        if (class_exists('Cache') && method_exists('Cache', 'getInstance')) {
            $CACHE = Cache::getInstance();
            if ($CACHE && method_exists($CACHE, 'updateCache')) { $CACHE->updateCache('options'); }
        }
        return count($names);
    }
}

/* ============================================================
 * 内核回调入口
 * ============================================================ */

if (!function_exists('callback_init')) {
    /**
     * 开启模板
     *   · 补齐"库里还没有"的设置项（换目录名/升级后设置不会丢）
     *   · 清掉旧的阅读量指纹
     */
    function callback_init() {
        ttcb_seed_defaults();
        ttcb_reset_view_counter();
    }
}

if (!function_exists('callback_up')) {
    /**
     * 更新模板
     * 新版可能加了新的设置项，同样只补缺失的，不动用户已调好的值。
     */
    function callback_up() {
        ttcb_seed_defaults();
    }
}

if (!function_exists('callback_rm')) {
    /**
     * 删除模板
     * 清掉本主题的 tt_* 设置项与计数器文件，不留脏数据。
     * 注意：内核在 rmCallback 之后才会删目录，此时本文件还在，可以正常执行。
     */
    function callback_rm() {
        ttcb_purge_options();
        ttcb_reset_view_counter();
    }
}
