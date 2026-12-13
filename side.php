<?php
/**
 * 青简主题 - 侧边栏
 * 读取后台「小工具」页面配置的组件并渲染，兼容 Emlog / Emlog Pro
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }

if (!function_exists('tt_esc')) {
    require_once View::getView('module');
}

global $CACHE;
$options_cache = tt_cache('options');

// 小工具列表（Emlog 标准：widgets1，1 表示第 1 个侧边栏）
$widgets = !empty($options_cache['widgets1']) ? @unserialize($options_cache['widgets1']) : array();
if (empty($widgets) && !empty($options_cache['widgets'])) {
    $widgets = @unserialize($options_cache['widgets']);
}
if (!is_array($widgets)) { $widgets = array(); }

// 小工具标题：格式可能是 "日历" 或 "日历 (自定义标题)"
$widget_title = !empty($options_cache['widget_title']) ? @unserialize($options_cache['widget_title']) : array();
if (!is_array($widget_title)) { $widget_title = array(); }

// 自定义组件内容
$custom_widget = !empty($options_cache['custom_widget']) ? @unserialize($options_cache['custom_widget']) : array();
if (!is_array($custom_widget)) { $custom_widget = array(); }
?>
<aside class="tt-sidebar<?php echo tt_opt_on('tt_side_sticky') ? ' tt-sidebar-sticky' : ''; ?>" aria-label="侧边栏">
<?php
doAction('diff_side');

$has_widget = false;

foreach ($widgets as $val) {
    // 兼容：$val 可能是数组（Pro 格式），取出 type
    if (!is_string($val)) {
        if (is_array($val) && isset($val['type'])) {
            $val = $val['type'];
        } else {
            continue;
        }
    }
    $val = (string)$val;
    if ($val === '') { continue; }

    // ===== 自定义组件：type 以 custom_wg_ 开头 =====
    if (strpos($val, 'custom_wg_') === 0) {
        if (function_exists('widget_custom_text') && isset($custom_widget[$val])) {
            $cw_title   = isset($custom_widget[$val]['title']) ? $custom_widget[$val]['title'] : '';
            $cw_content = isset($custom_widget[$val]['content']) ? $custom_widget[$val]['content'] : '';
            echo '<div class="tt-widget">';
            // 渲染函数负责转义标题，并保留管理员填写的 HTML。
            widget_custom_text($cw_title, $cw_content);
            echo '</div>';
            $has_widget = true;
        }
        continue;
    }

    // ===== 标准小工具：函数名 widget_{type} =====
    // 白名单校验，避免把任意字符串拼进函数名
    if (!preg_match('/^[a-z0-9_]+$/i', $val)) { continue; }
    $callback = 'widget_' . $val;
    if (!function_exists($callback)) { continue; }

    // 解析标题："日历 (自定义标题)" → "自定义标题"
    $wgTitle = $val;
    if (!empty($widget_title[$val])) {
        $raw = (string)$widget_title[$val];
        if (preg_match('/^.*\s\((.*)\)$/', $raw, $m)) {
            $wgTitle = $m[1];
        } else {
            $wgTitle = $raw;
        }
    }
    // 缓冲输出以跳过空组件。标题由小工具渲染函数转义。
    ob_start();
    call_user_func($callback, $wgTitle);
    $wg_out = ob_get_clean();
    if ($wg_out === false) { $wg_out = ''; }

    $wg_plain = trim(strip_tags($wg_out));
    // 判定「空壳」：主题所有小工具的空状态都走 tt-empty-tip / tt-twitter-empty 这两个类；
    // 再兜底一层「整段没有任何链接且文案是暂无/没有」，防止个别小工具没套类。
    $wg_empty = ($wg_plain === '')
        || strpos($wg_out, 'tt-empty-tip') !== false
        || strpos($wg_out, 'tt-twitter-empty') !== false
        || (strpos($wg_out, '<a') === false && preg_match('/暂无|没有/', $wg_plain));
    if ($wg_empty) { continue; }

    // class 里带上类型名，方便按类型做样式（例如隐藏与页头重复的搜索框）
    echo '<div class="tt-widget tt-widget-' . $val . '">' . $wg_out . '</div>';
    $has_widget = true;
}
// ===== 兜底：后台未配置小工具时显示主题默认侧边栏 =====
if (!$has_widget) {
    echo '<div class="tt-widget tt-widget-blogger">';
    widget_blogger('个人资料');
    echo '</div><div class="tt-widget tt-widget-calendar">';
    widget_calendar('日历');
    echo '</div>';
    if (!empty(tt_cache('sort'))) {
        echo '<div class="tt-widget tt-widget-sort">';
        widget_sort('分类');
        echo '</div>';
    }
}
?>
</aside>
