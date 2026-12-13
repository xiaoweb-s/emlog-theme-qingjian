<?php
/**
 * 青简主题 - 入口文件
 * 首页实际模板为 log_list.php（emlog规范）
 */
if (!defined('EMLOG_ROOT')) { exit('error!'); }
include View::getView('log_list');
?>
