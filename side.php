<?php

if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

global $CACHE;
$options_cache = tt_cache('options');

$widgets = !empty($options_cache['widgets1']) ? @unserialize($options_cache['widgets1']) : array();
if (empty($widgets) && !empty($options_cache['widgets'])) {
    $widgets = @unserialize($options_cache['widgets']);
}
if (!is_array($widgets)) { $widgets = array(); }

$widget_title = !empty($options_cache['widget_title']) ? @unserialize($options_cache['widget_title']) : array();
if (!is_array($widget_title)) { $widget_title = array(); }

$custom_widget = !empty($options_cache['custom_widget']) ? @unserialize($options_cache['custom_widget']) : array();
if (!is_array($custom_widget)) { $custom_widget = array(); }

$tt_mobile_raw = function_exists('tt_opt') ? trim((string)tt_opt('tt_side_mobile')) : 'blogger';
$tt_mobile_types = array();
if ($tt_mobile_raw !== '') {
    foreach (preg_split('/[,，\s]+/u', $tt_mobile_raw) as $_t) {
        $_t = strtolower(trim($_t));
        if ($_t !== '') { $tt_mobile_types[] = $_t; }
    }
}
$tt_mobile_on = function ($type) use ($tt_mobile_types) {
    return in_array(strtolower((string)$type), $tt_mobile_types, true);
};
?>
<aside class="tt-sidebar<?php echo tt_opt_on('tt_side_sticky') ? ' tt-sidebar-sticky' : ''; ?>" aria-label="侧边栏">
<?php
doAction('diff_side');

$has_widget = false;

foreach ($widgets as $val) {

    if (!is_string($val)) {
        if (is_array($val) && isset($val['type'])) {
            $val = $val['type'];
        } else {
            continue;
        }
    }
    $val = (string)$val;
    if ($val === '') { continue; }

    $mcls = $tt_mobile_on($val) ? ' tt-widget-mobile' : '';

    if (strpos($val, 'custom_wg_') === 0) {
        if (function_exists('widget_custom_text') && isset($custom_widget[$val])) {
            $cw_title   = isset($custom_widget[$val]['title']) ? $custom_widget[$val]['title'] : '';
            $cw_content = isset($custom_widget[$val]['content']) ? $custom_widget[$val]['content'] : '';
            echo '<div class="tt-widget' . $mcls . '">';

            widget_custom_text($cw_title, $cw_content);
            echo '</div>';
            $has_widget = true;
        }
        continue;
    }

    if (!preg_match('/^[a-z0-9_]+$/i', $val)) { continue; }
    $callback = 'widget_' . $val;
    if (!function_exists($callback)) { continue; }

    $wgTitle = $val;
    if (!empty($widget_title[$val])) {
        $raw = (string)$widget_title[$val];
        if (preg_match('/^.*\s\((.*)\)$/', $raw, $m)) {
            $wgTitle = $m[1];
        } else {
            $wgTitle = $raw;
        }
    }

    ob_start();
    call_user_func($callback, $wgTitle);
    $wg_out = ob_get_clean();
    if ($wg_out === false) { $wg_out = ''; }

    $wg_plain = trim(strip_tags($wg_out));

    $wg_empty = ($wg_plain === '')
        || strpos($wg_out, 'tt-empty-tip') !== false
        || strpos($wg_out, 'tt-twitter-empty') !== false
        || (strpos($wg_out, '<a') === false && preg_match('/暂无|没有/', $wg_plain));
    if ($wg_empty) { continue; }

    echo '<div class="tt-widget tt-widget-' . $val . $mcls . '">' . $wg_out . '</div>';
    $has_widget = true;
}

if (!$has_widget) {
    echo '<div class="tt-widget tt-widget-blogger' . ($tt_mobile_on('blogger') ? ' tt-widget-mobile' : '') . '">';
    widget_blogger('个人资料');
    echo '</div>';
    echo '<div class="tt-widget tt-widget-calendar' . ($tt_mobile_on('calendar') ? ' tt-widget-mobile' : '') . '">';
    widget_calendar('日历');
    echo '</div>';
    if (!empty(tt_cache('sort'))) {
        echo '<div class="tt-widget tt-widget-sort' . ($tt_mobile_on('sort') ? ' tt-widget-mobile' : '') . '">';
        widget_sort('分类');
        echo '</div>';
    }
}
?>
</aside>
