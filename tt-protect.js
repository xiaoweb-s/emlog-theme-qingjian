/**
 * 青简主题 - 内容保护脚本
 *
 * 原版把站点名和域名写死在 JS 里，换站点就得改代码。
 * 现在改为运行时从页面读取：优先 body[data-site-name] / [data-site-url]，
 * 都没有时退化为 document.title + location.origin。
 *
 * 行为：复制时追加版权信息（仅文章详情页），禁止拖拽图片。
 * 开关：后台「外观 → 模板 → 齿轮 → 互动与统计 → 复制时追加版权信息」，
 *       由 module.php: tt_tpl_config() 内联进 window.TT_CFG.copyProtect。
 * 注意：这是「防君子」手段，截屏/查看源码都拦不住，别指望它做版权保护。
 */
(function () {
    'use strict';

    var body = document.body;
    if (!body) { return; }

    var CFG = window.TT_CFG || {};
    if (CFG.copyProtect === false) { return; }   // 后台关掉就整套不挂

    var siteName = body.getAttribute('data-site-name') || document.title.split(' - ')[0] || '';
    var siteUrl = body.getAttribute('data-site-url') || location.origin + '/';

    var copyright = '\n\n—— 原文出自「' + siteName + '」\n' + siteUrl;

    // 是否文章详情页：由模板通过 body class 标记，比判断 URL 里的 gid= 更可靠
    function isArticlePage() {
        return body.classList.contains('tt-page-article');
    }

    // 代码块里的内容不追加版权，避免破坏可用性
    function isCodeSelection(sel) {
        if (!sel || !sel.anchorNode) { return false; }
        var node = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentNode;
        return !!(node && node.closest && node.closest('pre, code'));
    }

    document.addEventListener('copy', function (e) {
        if (!isArticlePage()) { return; }

        var sel = window.getSelection ? window.getSelection() : null;
        var text = sel ? sel.toString() : '';
        if (!text) { return; }
        if (isCodeSelection(sel)) { return; }

        e.preventDefault();
        if (e.clipboardData) {
            e.clipboardData.setData('text/plain', text + copyright);
        }
    });

    document.addEventListener('dragstart', function (e) {
        if (e.target && e.target.tagName === 'IMG') {
            e.preventDefault();
        }
    });
})();
