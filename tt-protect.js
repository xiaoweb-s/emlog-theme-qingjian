(function () {
    'use strict';

    var body = document.body;
    if (!body) { return; }

    var CFG = window.TT_CFG || {};
    if (CFG.copyProtect === false) { return; }

    var siteName = body.getAttribute('data-site-name') || document.title.split(' - ')[0] || '';
    var siteUrl = body.getAttribute('data-site-url') || location.origin + '/';

    var copyright = '\n\n—— 原文出自「' + siteName + '」\n' + siteUrl;

    function isArticlePage() {
        return body.classList.contains('tt-page-article');
    }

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
