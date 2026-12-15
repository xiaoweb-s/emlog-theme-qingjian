<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('ttcb_option_key')) {

    function ttcb_option_key() {
        return 'tt_';
    }
}

if (!function_exists('ttcb_opt_exists')) {

    function ttcb_opt_exists($name) {
        $DB = ttcb_db();
        if (!$DB) { return false; }
        $name = $DB->escape_string($name);
        $row = $DB->once_fetch_array("SELECT option_value FROM " . DB_PREFIX . "options WHERE option_name='$name' LIMIT 1");
        return !empty($row);
    }
}

if (!function_exists('ttcb_db')) {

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

        if ($added > 0 && class_exists('Cache') && method_exists('Cache', 'getInstance')) {
            $CACHE = Cache::getInstance();
            if ($CACHE && method_exists($CACHE, 'updateCache')) { $CACHE->updateCache('options'); }
        }
        return $added;
    }
}

if (!function_exists('ttcb_reset_view_counter')) {

    function ttcb_reset_view_counter() {
        $file = EMLOG_ROOT . '/content/cache/tt-view.php';
        if (is_file($file) && is_writable($file)) {
            @unlink($file);
        }
    }
}

if (!function_exists('ttcb_purge_options')) {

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

if (!function_exists('callback_init')) {

    function callback_init() {
        ttcb_seed_defaults();
        ttcb_reset_view_counter();
    }
}

if (!function_exists('callback_up')) {

    function callback_up() {
        ttcb_seed_defaults();
    }
}

if (!function_exists('callback_rm')) {

    function callback_rm() {
        ttcb_purge_options();
        ttcb_reset_view_counter();
    }
}
