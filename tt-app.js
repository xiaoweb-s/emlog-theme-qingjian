/**
 * 青简主题 - 交互脚本
 * 依赖：无（原生 JS，defer 加载）
 *
 * 模块：
 *   1. 深色 / 浅色模式切换
 *   2. 卡片整块可点击
 *   3. 回到顶部
 *   4. 评论楼中楼回复
 *   5. 代码块一键复制
 *   6. 移动端导航横向滚动提示
 *   7. 手机端搜索面板
 *   8. 文章目录（TOC）
 *   9. 顶部阅读进度条
 *  10. 点赞 / 收藏 / 分享
 *  11. 评论区回填后滚动到评论框
 *
 * 配置来自 PHP 内联的 window.TT_CFG（见 module.php: tt_tpl_config()），
 * 开关全部能在后台「外观 → 模板 → 齿轮」里改，这里不写死。
 */
(function () {
    'use strict';

    var CFG = window.TT_CFG || {};
    var root = document.documentElement;
    var body = document.body;

    function on(el, type, fn, opts) {
        if (el && el.addEventListener) { el.addEventListener(type, fn, opts); }
    }

    /* ========== 0. 轻提示 ========== */
    var toastTimer = null;
    /**
     * @param {string} msg   提示文字
     * @param {string} type  'info' | 'error' | 'ok'，只影响配色
     * @param {number} ms    停留时长，缺省按文字长度估算
     *
     * 【时长按长度估算】
     *   固定 2 秒对「已复制」够用，但长句两秒读不完，刚看到就消失等于没提示。
     *   下限 1800 而不是 2000：短提示（已发表 / 已复制）两秒显得拖沓，
     *   人眼 1.8 秒足够读完四个字，再多就是在挡视线。
     */
    function toast(msg, type, ms) {
        var box = document.getElementById('tt-toast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'tt-toast';
            box.className = 'tt-toast';
            box.setAttribute('role', 'status');
            box.setAttribute('aria-live', 'polite');
            body.appendChild(box);
        }
        box.textContent = msg;
        box.className = 'tt-toast' + (type && type !== 'info' ? ' is-' + type : '');
        // 触发重排，保证连续两次 toast 的过渡动画都会播放
        void box.offsetWidth;
        box.classList.add('is-show');

        if (toastTimer) { clearTimeout(toastTimer); }
        var text = String(msg || '');
        // 短提示 1.8 秒，长提示按字数递增，上限 5 秒（再长用户会烦）
        var dur = ms || Math.max(1800, Math.min(5000, text.length * 300));
        toastTimer = setTimeout(function () { box.classList.remove('is-show'); }, dur);
    }

    /* ========== 1. 深色 / 浅色模式切换 ========== */
    function initTheme() {
        var btn = document.getElementById('tt-theme-toggle');
        if (!btn) { return; }

        function currentTheme() {
            var explicit = root.getAttribute('data-theme');
            if (explicit === 'dark' || explicit === 'light') { return explicit; }
            return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        }

        function apply(theme) {
            root.setAttribute('data-theme', theme);
            try { localStorage.setItem('tt-theme', theme); } catch (e) {}
        }

        on(btn, 'click', function () {
            apply(currentTheme() === 'dark' ? 'light' : 'dark');
        });

        // 用户没手动选过时，跟随系统切换
        if (window.matchMedia) {
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            var onChange = function () {
                if (!root.getAttribute('data-theme')) { root.setAttribute('data-theme', mq.matches ? 'dark' : 'light'); }
            };
            if (mq.addEventListener) { mq.addEventListener('change', onChange); }
            else if (mq.addListener) { mq.addListener(onChange); }
        }
    }

    /* ========== 2. 卡片整块可点击（保留中间键/新标签页行为） ========== */
    function initCards() {
        on(document, 'click', function (e) {
            var card = e.target.closest ? e.target.closest('.tt-card[data-href]') : null;
            if (!card) { return; }
            if (e.target.closest('a, button, input, textarea, select, label')) { return; }
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
            window.location.href = card.getAttribute('data-href');
        });

    }

    /* ========== 3. 回到顶部 ========== */
    function initBackTop() {
        var btn = document.getElementById('tt-backtop');
        if (!btn) { return; }

        // 【显隐用 class 而不是 hidden 属性】
        // 原来靠 hidden 属性 + .tt-backtop[hidden]{display:none!important} 硬切，
        // 手机上会出现「突然弹出/消失」的跳变，也做不了淡入。
        // 现在交给 .is-on 控制 opacity/visibility/transform，桌面端仍是常驻显示。
        function onScroll() {
            var on = window.scrollY > 400;
            btn.classList.toggle('is-on', on);
            btn.setAttribute('aria-hidden', on ? 'false' : 'true');
        }
        on(window, 'scroll', onScroll, { passive: true });
        onScroll();

        on(btn, 'click', function () {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
        });
    }

    /* ========== 4. 评论楼中楼回复 ========== */
    /**
     * 评论表单改 ajax 提交
     *
     * 【为什么改】
     *   内核的 emDirect()/emMsg() 是「整页替换或整页跳走」，
     *   用户填完评论被甩到另一个页面，输入内容还可能丢 —— 体验很硬。
     *   ajax 提交后用 toast 提示，停留原页，输入内容不丢。
     *
     * 【单一呈现：永远是 toast，永远不停在裸 JSON 页】
     *   内核 Log_Controller::addComment() 只看 $resp 是否等于 'json' 分流。
     *   这个字段由本函数在接管提交时注入（不进 HTML），保证：
     *     · 正常情况 → fetch 拿 JSON → toast；
     *     · fetch 被拦 / CSP / 网络抽风 → 提交到隐藏 iframe，同一表单、同一后端，
     *       iframe 里就算出现 JSON 文本也看不见，页面不会离开文章页。
     *   所以用户视角只有一种结果：留在当前页，右下角 toast。
     *
     * 【绝对不能做的事：form.submit() 兜底】
     *   上一版在「回包不是 JSON」时执行 form.submit()，等同把同一条评论再 POST 一次：
     *   第一次已入库（comment_saved 已跑完、comnum 已 +1），第二次撞上
     *   isCommentTooFast()，emMsg('评论太快') —— 白卡片页就是这么来的。
     */
    function initCommentSubmit() {
        var form = document.getElementById('commentform');
        if (!form) { return; }

        var submitting = false;

        // 让内核按 JSON 回包：Log_Controller::addComment 认这个字段。
        // 只在 JS 接管时才注入 —— JS 挂了就让内核自己走 emDirect() 跳转，
        // 评论照常发布，用户回到文章页，不会卡在一段 JSON 文本上。
        var respInput = form.querySelector('input[name="resp"]');
        if (!respInput) {
            respInput = document.createElement('input');
            respInput.type = 'hidden';
            respInput.name = 'resp';
            form.appendChild(respInput);
        }
        respInput.value = 'json';

        form.addEventListener('submit', function (e) {
            // 浏览器原生校验没过就不接管，让浏览器自己提示
            if (form.checkValidity && !form.checkValidity()) { return; }
            e.preventDefault();
            if (submitting) { return; }

            submitting = true;
            respInput.value = 'json';

            var btn = document.getElementById('comment_submit');
            var label = btn ? btn.textContent : '';
            if (btn) { btn.disabled = true; btn.textContent = '提交中…'; }

            function restore() {
                submitting = false;
                if (btn) { btn.disabled = false; btn.textContent = label; }
            }

            /* 【结果分发】只有三种：发布成功 / 待审核 / 被拒收（+ 拿不到结果）
             *   都走 toast，区别只在配色与是否清空输入框。 */
            function handle(json) {
                var mode = (json.data && typeof json.data === 'object' && json.data.mode) ? json.data.mode : '';

                // 被拒收：评论没入库，保留用户输入，让用户改
                if (json.code !== 0 && mode !== 'review') {
                    restore();
                    toast(json.msg || '提交失败，请稍后再试', 'error');
                    return;
                }

                // 成功 or 待审核：评论都已入库，清空输入框、退出回复态
                var textarea = document.getElementById('comment');
                if (textarea) { textarea.value = ''; }
                var pidInput = document.getElementById('comment-pid');
                if (pidInput) { pidInput.value = 0; }
                var cancelBtn = document.getElementById('cancel-reply');
                if (cancelBtn) { cancelBtn.setAttribute('hidden', ''); }

                if (mode === 'review') {
                    restore();
                    toast('已提交，待审核', 'ok');
                    return;
                }
                if (json.data && typeof json.data === 'object' && json.data.cid) {
                    restore();
                    toast('已发表', 'ok');
                } else {
                    // 内核自己的待审核回包：data 是 lang 字符串
                    restore();
                    toast(typeof json.data === 'string' && json.data
                        ? json.data
                        : '评论已提交，等待审核后显示', 'ok');
                }

                // 刷新列表而不整页跳转：刷新后新评论才在 DOM 里
                var list = document.querySelector('.tt-comment-list');
                if (!list || !window.fetch) { return; }
                setTimeout(function () {
                    var url = window.location.href.split('#')[0];
                    url += (url.indexOf('?') === -1 ? '?' : '&') + '_tt=' + Date.now();
                    fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                        .then(function (r2) { return r2.text(); })
                        .then(function (html) {
                            var doc = new DOMParser().parseFromString(html, 'text/html');
                            var fresh = doc.querySelector('.tt-comment-list');
                            var freshForm = doc.querySelector('.tt-comment-form');
                            if (fresh) { list.innerHTML = fresh.innerHTML; }
                            if (freshForm && document.querySelector('.tt-comment-form')) {
                                document.querySelector('.tt-comment-form').innerHTML = freshForm.innerHTML;
                            }
                            if (window.ttRebindComments) { window.ttRebindComments(); }
                        })
                        .catch(function () { /* 列表刷新失败不影响，用户手动刷新即可 */ });
                }, 400);
            }

            /* 【降级通道：隐藏 iframe 提交】
             *   只有 fetch 本身失败才走这里，不是"回包不合法"。
             *   同一个表单投到隐藏 iframe：后端照常处理，浏览器不会离开当前页，
             *   用户在 iframe 里看到的任何内容都不可见，因此不会出现裸 JSON 页。
             *   代价是拿不到精确结果，只能提示「已提交」并刷新列表——但形态统一。 */
            function submitViaIframe() {
                var name = 'tt-comment-sink';
                var sink = document.querySelector('iframe[name="' + name + '"]');
                if (!sink) {
                    sink = document.createElement('iframe');
                    sink.name = name;
                    sink.id = name;
                    sink.style.cssText = 'position:absolute;width:0;height:0;border:0;left:-9999px;';
                    sink.setAttribute('aria-hidden', 'true');
                    sink.setAttribute('tabindex', '-1');
                    body.appendChild(sink);
                }
                var oldTarget = form.getAttribute('target');
                var oldDisplay = form.style.display;
                form.setAttribute('target', name);
                // iOS Safari 对 display:none 的表单不执行提交，用定位移出视口代替
                form.style.display = 'block';
                form.style.position = 'absolute';
                form.style.left = '-9999px';

                var called = false;
                function done() {
                    if (called) { return; }
                    called = true;
                    form.removeAttribute('target');
                    if (oldTarget !== null) { form.setAttribute('target', oldTarget); }
                    form.style.display = oldDisplay;
                    form.style.position = '';
                    restore();

                    var textarea = document.getElementById('comment');
                    if (textarea) { textarea.value = ''; }
                    var pidInput = document.getElementById('comment-pid');
                    if (pidInput) { pidInput.value = 0; }
                    var cancelBtn = document.getElementById('cancel-reply');
                    if (cancelBtn) { cancelBtn.setAttribute('hidden', ''); }

                    toast('已提交，如未显示请刷新页面', 'ok');
                }

                sink.addEventListener('load', function (ev) {
                    // 首次加载（about:blank）不算，避免秒判成功
                    if (!ev.target || !ev.target.contentWindow) { return; }
                    var doc = null;
                    try { doc = ev.target.contentWindow.document; } catch (err) { doc = null; }
                    if (!doc || !doc.body) { return; }
                    var txt = (doc.body.textContent || '').trim();
                    if (txt === '') { return; }   // 还在导航中
                    done();

                    // 万一服务端确实回了 JSON，能解析就按真实结果处理
                    try {
                        var j = JSON.parse(txt);
                        if (j && typeof j.code === 'number') { handle(j); }
                    } catch (err2) { /* 非 JSON：保持上面那条通用提示 */ }
                });

                form.submit();
                // 网络彻底断掉时 load 不会触发，兜底解锁按钮
                setTimeout(function () { if (!called) { restore(); toast('网络异常，请刷新页面确认是否已发表', 'error'); } }, 15000);
            }

            if (!window.fetch) { submitViaIframe(); return; }

            fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: new URLSearchParams(new FormData(form)).toString()
            }).then(function (r) {
                return r.text();
            }).then(function (text) {
                var json = null;
                try { json = JSON.parse(text); } catch (err) { json = null; }
                if (!json || typeof json.code !== 'number') {
                    // 回包不是 JSON：说明有别的输出混进来（BOM / notice / 别的插件 emMsg）。
                    // 不重发！只提示，让用户刷新确认，避免生成第二条评论。
                    restore();
                    toast('提交结果确认失败，请刷新页面确认是否已发表', 'error');
                    return;
                }
                handle(json);
            }).catch(function () {
                // 真正的网络层失败（断网 / CSP 拦截）才走 iframe，保证形态仍是一致的
                submitViaIframe();
            });
        });
    }

    function initReply() {
        var pidInput = document.getElementById('comment-pid');
        var cancelBtn = document.getElementById('cancel-reply');
        var textarea = document.getElementById('comment');
        if (!pidInput || !textarea) { return; }

        on(document, 'click', function (e) {
            var btn = e.target.closest ? e.target.closest('.com-reply') : null;
            if (!btn) { return; }
            /* 无条件阻止默认行为：
             *   .com-reply 在回复列表里曾经是 <a href="...?action=addcom#commentform">，
             *   响应逻辑只设置 pid 不跳转，浏览器却照常执行 href —— 点回复就跳页。
             *   模板已改成 <button>，这里再挡一层：插件、旧缓存页面、第三方模板
             *   只要用了 .com-reply 且带 href，都不会跳走。 */
            e.preventDefault();
            pidInput.value = btn.getAttribute('data-pid') || 0;
            if (cancelBtn) { cancelBtn.removeAttribute('hidden'); }
            textarea.focus();
        });

        if (cancelBtn) {
            on(cancelBtn, 'click', function () {
                pidInput.value = 0;
                cancelBtn.setAttribute('hidden', '');
            });
        }
    }

    /* ========== 4b. 楼中楼「展开 / 收起」 ==========
     *
     * 结构说明（见 module.php: tt_render_comment）：
     *   收起状态 = 1 条回复 + <details><summary>＋ 展开 N 条回复</summary>…</details>
     *   展开状态 = 1 条回复 + 其余回复 + 末尾按钮「− 收起回复」
     *
     * 原生 details 的 content 必须排在 summary 之后，做不到「展开后把入口
     * 挪到整楼最下面」，所以入口写了两份：
     *   · summary  —— 负责展开（默认行为，不需要 JS）；
     *   · .com-more-toggle[data-cid] —— 负责收起，点击后按 data-cid 找到
     *     同一楼的 details 并关闭。
     * 用按 cid 查找而不是 closest('details')，是为了不依赖按钮的 DOM 层级；
     * 外面再套一层 details 的老写法也能正确收起。
     */
    function initCommentMore() {
        on(document, 'click', function (e) {
            var btn = e.target.closest ? e.target.closest('.com-more-toggle') : null;
            if (!btn) { return; }
            var cid = btn.getAttribute('data-cid');
            var box = cid
                ? document.querySelector('.tt-comment-more[data-cid="' + cid + '"]')
                : (btn.closest ? btn.closest('details') : null);
            if (box) {
                box.open = false;
                btn.blur();
            }
            e.preventDefault();
        });
    }

    /* ========== 5. 代码块：语言角标 + 一键复制 ========== */
    /**
     * 语言角标不依赖剪贴板能力，所以先单独跑一遍：
     * 从 <code class="language-xxx">（或 pre 自己的 class）里取出语言名，
     * 写到 pre 的 data-lang，CSS 用 ::before 画在左上角。
     *
     * 常见别名统一收敛一下：js→JavaScript、sh/bash/zsh→Shell、yml→YAML，
     * 免得同一个语言在正文里出现三种写法。
     */
    var LANG_ALIAS = {
        js: 'JavaScript', jsx: 'JSX', ts: 'TypeScript', tsx: 'TSX',
        sh: 'Shell', bash: 'Shell', shell: 'Shell', zsh: 'Shell', console: 'Shell',
        yml: 'YAML', yaml: 'YAML',
        py: 'Python', php: 'PHP', html: 'HTML', css: 'CSS', scss: 'SCSS', less: 'LESS',
        json: 'JSON', sql: 'SQL', md: 'Markdown', markdown: 'Markdown',
        text: '', plain: '', plaintext: '', nolang: '', none: ''
    };

    function initCodeLang() {
        var blocks = document.querySelectorAll('.tt-article-content pre');
        Array.prototype.forEach.call(blocks, function (pre) {
            var code = pre.querySelector('code');
            var raw = '';
            var src = code ? code.className : pre.className;
            var m = /(?:^|\s)(?:language|lang)-([\w+#.-]+)/i.exec(src || '');
            if (m) {
                raw = m[1].toLowerCase();
            } else if (code && code.getAttribute('data-lang')) {
                raw = String(code.getAttribute('data-lang')).toLowerCase();
            }
            if (!raw) { return; }

            var label = Object.prototype.hasOwnProperty.call(LANG_ALIAS, raw) ? LANG_ALIAS[raw] : raw.toUpperCase();
            if (label) { pre.setAttribute('data-lang', label); }
        });
    }

    function initCodeCopy() {
        initCodeLang();
        if (CFG.codeCopy === false) { return; }
        var blocks = document.querySelectorAll('.tt-article-content pre');
        if (!blocks.length || !navigator.clipboard) { return; }

        Array.prototype.forEach.call(blocks, function (pre) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'tt-code-copy';
            btn.textContent = '复制';
            btn.setAttribute('aria-label', '复制代码');

            on(btn, 'click', function () {
                var code = pre.querySelector('code');
                var source = code || pre.cloneNode(true);
                if (!code) { source.querySelector('.tt-code-copy').remove(); }
                var text = source.textContent;
                navigator.clipboard.writeText(text).then(function () {
                    btn.textContent = '已复制';
                    setTimeout(function () { btn.textContent = '复制'; }, 1600);
                }).catch(function () {
                    btn.textContent = '失败';
                    setTimeout(function () { btn.textContent = '复制'; }, 1600);
                });
            });

            pre.appendChild(btn);
        });
    }

    /* ========== 6. 移动端导航横向滚动时隐藏渐隐提示 ========== */
    function initNavScroll() {
        var nav = document.querySelector('.tt-nav');
        if (!nav) { return; }
        function update() {
            nav.classList.toggle('is-scrollable', nav.scrollWidth > nav.clientWidth + 4);
        }
        on(window, 'resize', update, { passive: true });
        update();
    }

    /* ========== 6.5 页头滚动状态（配合玻璃拟态页头） ==========
     * 静止时页头底线几乎看不见，滚动超过 8px 后再显出来一点，
     * 让「内容从页头下面穿过」这件事有明确的层次提示。
     */
    function initHeaderState() {
        var header = document.querySelector('.tt-header');
        if (!header) { return; }
        var ticking = false;
        function apply() {
            ticking = false;
            header.classList.toggle('is-scrolled', window.scrollY > 8);
        }
        on(window, 'scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(apply); }
        }, { passive: true });
        apply();
    }

    /* ========== 7. 手机端搜索面板展开 / 收起 ========== */
    function initMobileSearch() {
        var btn = document.getElementById('tt-search-toggle');
        var panel = document.getElementById('tt-search-panel');
        if (!btn || !panel) { return; }
        var input = panel.querySelector('input[type="search"]');

        function setOpen(open) {
            if (open) { panel.removeAttribute('hidden'); }
            else { panel.setAttribute('hidden', ''); }
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open && input) { setTimeout(function () { input.focus(); }, 30); }
        }

        function isOpen() { return !panel.hasAttribute('hidden'); }

        on(btn, 'click', function (e) {
            e.stopPropagation();
            var menu = document.getElementById('tt-site-nav');
            var menuButton = document.getElementById('tt-menu-toggle');
            if (!isOpen() && menu && menu.classList.contains('is-open') && menuButton) { menuButton.click(); }
            setOpen(!isOpen());
        });

        on(document, 'click', function (e) {
            if (!isOpen()) { return; }
            if (panel.contains(e.target) || btn.contains(e.target)) { return; }
            setOpen(false);
        });

        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) { setOpen(false); btn.focus(); }
        });
    }

    /* ========== 8. 文章目录（TOC） ==========
     *
     * v4 结构（对齐 test/index.html）：
     *   · 桌面：目录是「左侧 190px 白卡」（echo_log.php 里已有 .tt-toc-panel#tt-toc 空壳），
     *     这里只负责扫标题、生成 <a>、填进 #tt-toc-list，并做滚动高亮。
     *   · 手机（≤760px）：同一份 DOM 由 CSS 变成底部抽屉（.tt-toc.is-open + 遮罩 + #tt-toc-toggle）。
     *
     * 为什么改成「复用模板里的空壳」而不是自己造 aside：
     *   上一版 JS 动态 createElement 一个 .tt-toc 再 absolute 定位到正文右边，
     *   手机端与桌面端两套定位互相打架，遮罩残留过一次。现在结构由模板静态给出，
     *   JS 只填空，桌面和三栏栅格天然对齐，抽屉只是同一节点的另一种 CSS 形态。
     *
     * 步骤：扫 h2~h6 → 生成稳定 slug（优先用作者手写的 id）→ 填列表 →
     *       绑定点击滚动 + 滚动高亮 + 抽屉开合。
     */
    function initToc() {
        if (CFG.toc === false) { return; }

        var content = document.getElementById('tt-article-content');
        if (!content) { return; }

        var panel = document.getElementById('tt-toc');
        var list = document.getElementById('tt-toc-list');
        if (!panel || !list) { return; }

        var closeBtn = document.getElementById('tt-toc-close');
        var toggle = document.getElementById('tt-toc-toggle');
        var mask = document.getElementById('tt-toc-mask');

        var minLevel = parseInt(CFG.tocMin, 10);
        if (!(minLevel >= 2 && minLevel <= 6)) { minLevel = 2; }

        var selector = [];
        for (var lv = minLevel; lv <= 6; lv++) { selector.push('h' + lv); }
        var heads = content.querySelectorAll(selector.join(', '));

        var items = [];
        var used = Object.create(null);

        function slugify(text, fallback) {
            var s = String(text || '').trim()
                .replace(/[\s\u3000]+/g, '-')
                .replace(/[^\w\u4e00-\u9fa5\-]/g, '')
                .replace(/-+/g, '-')
                .replace(/^-|-$/g, '');
            if (!s) { s = fallback; }
            if (s.length > 60) { s = s.slice(0, 60); }
            return s;
        }

        Array.prototype.forEach.call(heads, function (h, i) {
            var level = parseInt(h.tagName.substring(1), 10);

            // 已有 id 就沿用（作者手写的锚点不该被覆盖）
            var id = h.getAttribute('id');
            if (!id) {
                id = slugify(h.textContent, 'section-' + (i + 1));
                var base = id, n = 2;
                while (used[id] || document.getElementById(id)) {
                    id = base + '-' + n;
                    n++;
                }
                h.setAttribute('id', id);
            }
            used[id] = true;

            items.push({ el: h, id: id, level: level, text: (h.textContent || '').trim() });
        });

        // 少于 2 个标题不做目录：左栏会变成一张只有标题的空卡，占位难看
        if (items.length < 2) { return; }
        panel.hidden = false;

        var baseLevel = items.reduce(function (m, it) { return Math.min(m, it.level); }, 6);
        var links = [];

        items.forEach(function (it) {
            var a = document.createElement('a');
            var fragment = '#' + encodeURIComponent(it.id);
            a.href = fragment;
            a.className = 'tt-toc-item tt-toc-lv' + (it.level - baseLevel);
            a.textContent = it.text || '(无标题)';
            a.setAttribute('data-toc-id', it.id);

            on(a, 'click', function (e) {
                e.preventDefault();
                var headerH = parseInt(getComputedStyle(root).getPropertyValue('--tt-header-h'), 10) || 68;
                var top = it.el.getBoundingClientRect().top + window.scrollY - headerH - 16;
                var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                setOpen(false);
                window.scrollTo({ top: top, behavior: reduce ? 'auto' : 'smooth' });
                if (history.replaceState) { history.replaceState(null, '', fragment); }
                // 手机端点了目录必须顺手关抽屉：上一版这里漏了遮罩复位，
                // 表现为「点了目录，文章上蒙了一层灰色点不掉」。
            });

            list.appendChild(a);
            links.push(a);
        });

        // 手机上目录可作为抽屉使用：没有目录的页面就不显示这个球
        if (toggle) {
            toggle.hidden = false;
        }

        function setOpen(open) {
            panel.classList.toggle('is-open', open);
            if (mask) { mask.classList.toggle('is-show', open); }
            if (toggle) {
                toggle.classList.toggle('is-active', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? '关闭目录' : '打开文章目录');
            }
            // 抽屉打开时锁住页面滚动，避免手指滑到底下的正文
            document.documentElement.classList.toggle('tt-toc-lock', open);
        }
        setOpen(false);

        if (toggle) {
            on(toggle, 'click', function (e) {
                e.stopPropagation();
                setOpen(!panel.classList.contains('is-open'));
            });
        }
        if (closeBtn) { on(closeBtn, 'click', function () { setOpen(false); }); }
        if (mask) { on(mask, 'click', function () { setOpen(false); }); }
        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && panel.classList.contains('is-open')) {
                setOpen(false);
                if (toggle) { toggle.focus(); }
            }
        });
        // 视口变宽、抽屉恢复成桌面常驻左栏时，必须把遮罩和锁滚一起撤掉
        on(window, 'resize', function () {
            if (!window.matchMedia('(max-width: 760px)').matches && panel.classList.contains('is-open')) { setOpen(false); }
        }, { passive: true });

        // ---- 高亮当前章节 ----
        var activeIdx = -1;
        function setActive(idx) {
            if (idx === activeIdx) { return; }
            if (links[activeIdx]) {
                links[activeIdx].classList.remove('is-active');
                links[activeIdx].removeAttribute('aria-current');
            }
            activeIdx = idx;
            if (!links[idx]) { return; }

            links[idx].classList.add('is-active');
            links[idx].setAttribute('aria-current', 'true');

            // 目录比一屏还长时，让高亮项滚进可视区（用 rect 差值算相对偏移）
            var l = links[idx];
            var offsetInList = l.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
            if (offsetInList < list.scrollTop || offsetInList + l.offsetHeight > list.scrollTop + list.clientHeight) {
                list.scrollTop = offsetInList - list.clientHeight / 2 + l.offsetHeight / 2;
            }
        }

        var headerH = parseInt(getComputedStyle(root).getPropertyValue('--tt-header-h'), 10) || 68;
        var ticking = false;

        function calcActive() {
            ticking = false;
            var mark = window.scrollY + headerH + 120;   // 视口上部往下 120px 判定
            var idx = 0;
            for (var i = 0; i < items.length; i++) {
                var top = items[i].el.getBoundingClientRect().top + window.scrollY;
                if (top <= mark) { idx = i; } else { break; }
            }
            setActive(idx);
        }

        on(window, 'scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(calcActive); }
        }, { passive: true });
        on(window, 'resize', calcActive, { passive: true });

        // 首次定位：带 hash 的话先对齐到对应章节
        if (location.hash && location.hash.length > 1) {
            var targetId = location.hash.substring(1);
            try { targetId = decodeURIComponent(targetId); } catch (_) { /* 保留原锚点 */ }
            var hit = items.filter(function (it) { return it.id === targetId; })[0];
            if (hit) {
                setTimeout(function () {
                    var top = hit.el.getBoundingClientRect().top + window.scrollY - headerH - 16;
                    window.scrollTo({ top: top, behavior: 'auto' });
                    calcActive();
                }, 0);
            } else {
                calcActive();
            }
        } else {
            calcActive();
        }
    }

    /* ========== 9. 顶部阅读进度条 ========== */
    function initProgress() {
        if (CFG.progress === false) { return; }

        var bar = document.getElementById('tt-progress');
        if (!bar) { return; }
        var fill = bar.querySelector('i');
        if (!fill) { return; }

        var content = document.getElementById('tt-article-content');
        var ticking = false;

        function calc() {
            ticking = false;
            var doc = document.documentElement;
            var max = (doc.scrollHeight || 0) - (window.innerHeight || 0);
            var pct;

            if (content) {
                // 文章页：按「正文」算，而不是整页（评论区很长时会失真）。
                // 起点取正文卡片顶部：还没滚到正文时就是 0，不会一进页面就显示一小截进度。
                var rect = content.getBoundingClientRect();
                var start = rect.top + window.scrollY;
                var end = start + content.offsetHeight;
                // 终点留出视口底部高度，滚到正文末尾时刚好 100%
                var span = Math.max(1, (end - start) - (window.innerHeight * 0.5));
                pct = (window.scrollY - start) / span;
            } else {
                pct = max > 0 ? window.scrollY / max : 0;
            }

            pct = Math.max(0, Math.min(1, pct));
            fill.style.transform = 'scaleX(' + pct + ')';
            bar.setAttribute('aria-valuenow', Math.round(pct * 100));

            // 顶部吸顶：滚过一点才显示，否则首屏一条线很突兀
            bar.classList.toggle('is-on', window.scrollY > 40);
        }

        on(window, 'scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(calc); }
        }, { passive: true });
        on(window, 'resize', calc, { passive: true });
        calc();
    }

    /* ========== 10. 点赞 / 收藏 / 分享 ========== */
    function initActions() {
        var box = document.querySelector('.tt-actions');
        if (!box) { return; }

        var gid = box.getAttribute('data-gid');
        var isLogin = box.getAttribute('data-login') === '1';

        function post(url, payload, themeVote) {
            var data = new URLSearchParams();
            data.append('gid', gid);
            Object.keys(payload || {}).forEach(function (k) { data.append(k, payload[k]); });
            var headers = { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' };
            if (themeVote) { headers['X-TT-Vote'] = '1'; }
            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: headers,
                body: data.toString()
            }).then(function (r) {
                return r.json().then(function (result) {
                    if (!result || typeof result.code !== 'number' || (!r.ok && result.code === 0)) {
                        return { code: 1, msg: '接口响应异常，请稍后再试' };
                    }
                    return result;
                }, function () {
                    return { code: 1, msg: '接口响应异常，请稍后再试' };
                });
            });
        }

        /* ---- 点赞 ---- */
        var likeBtn = document.getElementById('tt-like-btn');
        var likeCountEl = document.getElementById('tt-like-count');

        if (likeBtn) {
            var busy = false;
            var stateUrl = box.getAttribute('data-like-state-url');

            function setBusy(value) {
                busy = value;
                likeBtn.setAttribute('aria-busy', String(value));
            }

            function applyState(res) {
                var state = res && res.code === 0 && res.data;
                if (!state || typeof state.liked !== 'boolean' || !Number.isInteger(state.count) || state.count < 0) { return false; }
                likeBtn.classList.toggle('is-active', state.liked);
                likeBtn.setAttribute('aria-pressed', String(state.liked));
                if (likeCountEl) { likeCountEl.textContent = state.count; }
                setLikeLabel(state.liked);
                return true;
            }

            /* 按钮文案跟着状态走：后台「点赞按钮文案」留空时是「点赞 → 已赞」。
             * 之前服务端已经把这个串给了 TT_CFG，但没人用，切换状态时文字纹丝不动，
             * 用户只能靠颜色判断自己点没点上（色弱用户等于没有反馈）。 */
            var likeTextEl = likeBtn.querySelector('.tt-action-text');
            function setLikeLabel(liked) {
                if (!likeTextEl) { return; }
                var onText = (CFG.likedText || '已赞');
                var offText = (CFG.likeText || '点赞');
                likeTextEl.textContent = liked ? onText : offText;
                likeBtn.setAttribute('aria-label', liked ? ('取消' + offText) : offText);
            }
            setLikeLabel(likeBtn.classList.contains('is-active'));

            function syncLike() {
                if (!stateUrl) { return Promise.resolve(false); }
                return post(stateUrl, null, true).then(applyState, function () { return false; });
            }

            function refreshLike() {
                if (busy) { return; }
                setBusy(true);
                syncLike().finally(function () { setBusy(false); });
            }
            refreshLike();
            on(window, 'pageshow', function (event) { if (event.persisted) { refreshLike(); } });

            on(likeBtn, 'click', function () {
                if (busy) { return; }
                setBusy(true);
                var active = likeBtn.classList.contains('is-active');
                var url = box.getAttribute(active ? 'data-unlike-url' : 'data-like-url');
                post(url, null, active && !isLogin).then(function (res) {
                    var updated = applyState(res);
                    return (updated ? Promise.resolve(true) : syncLike()).then(function (confirmed) {
                        if (res.code === 0 && confirmed && likeBtn.classList.contains('is-active') !== active) {
                            toast(active ? '已取消点赞' : '感谢点赞');
                        } else if (res.code !== 0) {
                            toast(res.msg || '操作失败，请稍后再试');
                        } else {
                            toast('状态待确认，请刷新');
                        }
                    });
                }).catch(function () {
                    return syncLike().then(function () { toast('网络异常，请重试'); });
                }).finally(function () {
                    setBusy(false);
                });
            });
        }

        /* ---- 收藏（内核要求登录） ---- */
        var collectBtn = document.getElementById('tt-collect-btn');
        if (collectBtn) {
            var cbusy = false;

            on(collectBtn, 'click', function () {
                if (cbusy) { return; }

                if (!isLogin) {
                    toast('请先登录');
                    setTimeout(function () {
                        window.location.href = box.getAttribute('data-login-url') || (location.origin + '/admin/');
                    }, 900);
                    return;
                }

                cbusy = true;
                var active = collectBtn.classList.contains('is-active');
                var url = box.getAttribute(active ? 'data-uncollect-url' : 'data-collect-url');

                post(url).then(function (res) {
                    if (res && res.code === 0) {
                        collectBtn.classList.toggle('is-active', !active);
                        collectBtn.setAttribute('aria-pressed', active ? 'false' : 'true');
                        toast(active ? '已取消收藏' : '已加入收藏');
                    } else {
                        toast((res && res.msg) ? res.msg : '操作失败，请稍后再试');
                    }
                }).catch(function () {
                    toast('网络异常，请重试');
                }).then(function () {
                    cbusy = false;
                });
            });
        }

        /* ---- 分享 ---- */
        var shareBtn = document.getElementById('tt-share-btn');
        if (shareBtn) {
            on(shareBtn, 'click', function () {
                var data = {
                    title: document.title,
                    url: location.href.split('#')[0]
                };

                if (navigator.share) {
                    navigator.share(data).catch(function () { /* 用户取消，不提示 */ });
                    return;
                }

                // 桌面端：复制链接
                var done = function () { toast('已复制'); };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(data.url).then(done).catch(function () {
                        window.prompt('复制下面的链接分享：', data.url);
                    });
                } else {
                    window.prompt('复制下面的链接分享：', data.url);
                }
            });
        }
    }

    /* ========== 11. 图片灯箱 ==========
     *
     * 覆盖三处图片：
     *   · 正文 .tt-article-content img（文章 / 独立页面）
     *   · 图集卡片 .tt-gallery img（首页三图）
     *   · 微语 .tt-twitter-img img
     *
     * 关键点：
     *   · 只接管「同一组」内的图片切换（正文只切正文的图，不会把头像也带进来）
     *   · 图片链接如果指向大图（a[href] 是图片），优先用 a 的地址，正文常放缩略图
     *   · 懒加载图 src 可能还是占位图，优先取 data-src / data-original
     *   · 支持键盘左右/Esc、点击遮罩关闭；移动端支持左右滑动
     *   · 打开时锁滚动（body 加 class），关闭还原到原位置
     */
    function initLightbox() {
        if (CFG.lightbox === false) { return; }

        var groups = [
            { sel: '#tt-article-content img', root: '#tt-article-content' },
            { sel: '.tt-gallery img', root: '.tt-gallery' },
            { sel: '.tt-twitter-img img', root: '.tt-twitter-img' }
        ];

        var box = null;      // 遮罩层
        var imgEl = null;    // 当前大图
        var idxEl = null;
        var list = [];       // 当前组的图地址数组
        var cur = 0;
        var scrollY = 0;
        var lastFocus = null;  // 打开前的焦点元素，关闭时还回去

        function realSrc(img) {
            // 懒加载：真实地址常在 data-* 上，src 可能还是占位
            var cands = ['data-src', 'data-original', 'data-lazy-src', 'data-actualsrc', 'src'];
            for (var i = 0; i < cands.length; i++) {
                var v = img.getAttribute(cands[i]);
                if (v && String(v).trim() !== '') { return String(v).trim(); }
            }
            return '';
        }

        function resolveSrc(img) {
            // 外面套了 <a> 且指向图片，用大图
            var a = img.closest ? img.closest('a') : null;
            if (a) {
                var href = a.getAttribute('href') || '';
                if (/\.(jpe?g|png|gif|webp|avif|bmp|svg)(\?|#|$)/i.test(href)) { return href; }
            }
            return realSrc(img);
        }

        function build() {
            if (box) { return; }

            box = document.createElement('div');
            box.className = 'tt-lightbox';
            box.id = 'tt-lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.setAttribute('aria-label', '图片预览');
            box.hidden = true;

            box.innerHTML =
                '<div class="tt-lb-stage">' +
                    '<img class="tt-lb-img" alt="">' +
                '</div>' +
                '<button type="button" class="tt-lb-btn tt-lb-prev" aria-label="上一张">' +
                    '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>' +
                '</button>' +
                '<button type="button" class="tt-lb-btn tt-lb-next" aria-label="下一张">' +
                    '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>' +
                '</button>' +
                '<button type="button" class="tt-lb-btn tt-lb-close" aria-label="关闭">&times;</button>' +
                '<div class="tt-lb-idx" aria-hidden="true"></div>';

            body.appendChild(box);

            imgEl = box.querySelector('.tt-lb-img');
            idxEl = box.querySelector('.tt-lb-idx');

            on(box.querySelector('.tt-lb-close'), 'click', close);
            on(box.querySelector('.tt-lb-prev'), 'click', function (e) { e.stopPropagation(); go(-1); });
            on(box.querySelector('.tt-lb-next'), 'click', function (e) { e.stopPropagation(); go(1); });

            // 点空白处关闭（点图片本身不关）
            on(box, 'click', function (e) {
                if (e.target === box || e.target.classList.contains('tt-lb-stage')) { close(); }
            });

            // 键盘
            on(document, 'keydown', function (e) {
                if (box.hidden) { return; }
                if (e.key === 'Escape') { close(); }
                else if (e.key === 'ArrowLeft') { go(-1); }
                else if (e.key === 'ArrowRight') { go(1); }
            });

            // 触摸滑动
            var startX = 0, startY = 0, moved = false;
            on(box, 'touchstart', function (e) {
                if (e.touches.length !== 1) { return; }
                startX = e.touches[0].clientX;
                startY = e.touches[0].clientY;
                moved = false;
            }, { passive: true });

            on(box, 'touchmove', function (e) {
                if (e.touches.length !== 1) { return; }
                var dx = e.touches[0].clientX - startX;
                var dy = e.touches[0].clientY - startY;
                if (Math.abs(dx) > 10 && Math.abs(dx) > Math.abs(dy)) { moved = true; }
            }, { passive: true });

            on(box, 'touchend', function (e) {
                if (!moved || !e.changedTouches.length) { return; }
                var dx = e.changedTouches[0].clientX - startX;
                if (Math.abs(dx) < 40) { return; }
                go(dx > 0 ? -1 : 1);
            }, { passive: true });
        }

        function render() {
            if (!list.length) { return; }
            imgEl.src = list[cur];
            imgEl.alt = '图片 ' + (cur + 1) + ' / ' + list.length;
            idxEl.textContent = (cur + 1) + ' / ' + list.length;

            var multi = list.length > 1;
            box.classList.toggle('is-multi', multi);
            idxEl.hidden = !multi;
        }

        function go(step) {
            if (list.length < 2) { return; }
            cur = (cur + step + list.length) % list.length;
            render();
        }

        function open(urls, start) {
            build();
            list = urls;
            cur = Math.max(0, Math.min(start, urls.length - 1));

            // 记下触发元素，关闭时把焦点还回去（否则焦点丢到 body，键盘用户迷失位置）
            lastFocus = document.activeElement;
            scrollY = window.scrollY;
            root.classList.add('tt-lb-open');
            box.hidden = false;
            render();

            // 焦点移进弹层，读屏和键盘都能用
            box.querySelector('.tt-lb-close').focus();
        }

        function close() {
            if (!box || box.hidden) { return; }
            box.hidden = true;
            root.classList.remove('tt-lb-open');
            imgEl.removeAttribute('src');
            // 关闭后回到打开前的位置，避免锁滚动时页面跳顶
            window.scrollTo(0, scrollY);
            if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
            lastFocus = null;
        }

        // ---- 绑定 ----
        groups.forEach(function (g) {
            var imgs = document.querySelectorAll(g.sel);
            if (!imgs.length) { return; }

            Array.prototype.forEach.call(imgs, function (img) {
                // 头像、表情、小图标不接管
                if (img.closest && img.closest('.tt-avatar-fallback, .tt-comment-avatar, .tt-twitter-avatar')) { return; }
                var w = parseInt(img.getAttribute('width'), 10);
                var h = parseInt(img.getAttribute('height'), 10);
                if ((w > 0 && w <= 40) || (h > 0 && h <= 40)) { return; }

                img.classList.add('tt-zoomable');
                on(img, 'click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

                    // 同组内的图按 DOM 顺序排，跳过空地址
                    var urls = [];
                    var start = 0;
                    Array.prototype.forEach.call(imgs, function (item) {
                        var u = resolveSrc(item);
                        if (!u) { return; }
                        if (item === img) { start = urls.length; }
                        urls.push(u);
                    });
                    if (!urls.length) { return; }
                    open(urls, start);
                });
            });
        });
    }

    /* 手机端复用桌面导航，由菜单按钮控制展开状态。 */
    function initMobileMenu() {
        var btn = document.getElementById('tt-menu-toggle');
        var nav = document.getElementById('tt-site-nav');
        if (!btn || !nav) { return; }

        function setOpen(open) {
            nav.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.setAttribute('aria-label', open ? '关闭导航菜单' : '打开导航菜单');
        }
        setOpen(false);

        on(btn, 'click', function (e) {
            e.stopPropagation();
            setOpen(!nav.classList.contains('is-open'));
            // 打开菜单时把搜索面板收起，两个面板不同时占用屏幕
            var sp = document.getElementById('tt-search-panel');
            var sb = document.getElementById('tt-search-toggle');
            if (sp && !sp.hasAttribute('hidden')) {
                sp.hidden = true;
                if (sb) { sb.setAttribute('aria-expanded', 'false'); }
            }
        });

        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && nav.classList.contains('is-open')) { setOpen(false); btn.focus(); }
        });
        var mobile = window.matchMedia('(max-width: 760px)');
        on(window, 'resize', function () { if (!mobile.matches) { setOpen(false); } });
        on(nav, 'click', function (e) {
            if (mobile.matches && e.target.closest('a')) { setOpen(false); }
        });
    }

    /* ========== 11. 评论翻译 ========== */
    /**
     * 事件委托，因为评论列表支持「展开更多回复」，新出现的按钮也要能点。
     * 请求走 POST ?tt_trans=1，body 带 cid。
     */
    function initCommentTrans() {
        if (!document.querySelector('.tt-trans-btn')) { return; }

        var endpoint = window.location.pathname;
        endpoint += (endpoint.indexOf('?') >= 0 ? '&' : '?') + 'tt_trans=1';

        on(document, 'click', function (e) {
            var btn = e.target.closest ? e.target.closest('.tt-trans-btn') : null;
            if (!btn || btn.classList.contains('is-loading')) { return; }
            e.preventDefault();

            var cid = btn.getAttribute('data-cid');
            if (!cid) { return; }

            var label = btn.querySelector('span');
            var original = label ? label.textContent : '翻译';
            btn.classList.add('is-loading');
            if (label) { label.textContent = '翻译中'; }

            var data = new URLSearchParams();
            data.append('cid', cid);

            fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: data.toString()
            }).then(function (r) {
                return r.json();
            }).then(function (res) {
                if (!res || res.code !== 0 || !res.data || !res.data.text) {
                    throw new Error((res && res.msg) || '翻译失败');
                }
                // 原地把按钮换成译文块，不重排整条评论
                var box = document.createElement('div');
                box.className = 'tt-comment-trans';
                box.setAttribute('data-cid', cid);
                var tag = document.createElement('span');
                tag.className = 'tt-trans-tag';
                tag.textContent = '译文';
                var txt = document.createElement('span');
                txt.className = 'tt-trans-text';
                txt.textContent = res.data.text;
                box.appendChild(tag);
                box.appendChild(txt);
                btn.parentNode.replaceChild(box, btn);
            }).catch(function (err) {
                btn.classList.remove('is-loading');
                if (label) { label.textContent = original; }
                // 失败就用按钮本身的 tooltip 提示，不弹 alert 打断阅读
                btn.setAttribute('title', (err && err.message) || '翻译失败，请稍后重试');
            });
        });
    }

    /* ========== 12. 联系方式图标行 ========== */
    /**
     * [[联系方式图标行]]
     *
     * 两件事：
     *   1. 邮箱反爬还原：模板里 data-m 存的是**反转后的地址**，
     *      爬虫抓到的是 "moc.361@xxx" 这种乱码，这里反转回来设成 mailto。
     *      为什么不在服务端直接输出？因为任何直接出现在源码里的明文邮箱
     *      都会被采集；反转是成本最低、效果最直接的混淆。
     *   2. QQ / 微信号点击复制：这类账号没有可跳转的 URL，
     *      复制是唯一合理的交互。复制完用主题已有的 toast 提示。
     */
    function initSocial() {
        var links = document.querySelectorAll('.tt-social-link');
        if (!links.length) { return; }

        Array.prototype.forEach.call(links, function (el) {
            /* 邮箱：反转还原 → 走复制
             *
             * 为什么不再设 mailto:
             *   模板里 data-m 存的是反转后的地址（反爬），这里还原成明文。
             *   但还原后不写进 href —— 手机端 mailto: 会拉系统邮件 App，
             *   没配账户的人点了就是白跳转；iOS / Gmail 对 mailto: 的解析也不一致。
             *   统一改成复制，手机和桌面行为一致，还能直接粘到已有草稿里。
             *
             * 为什么用 execCommand 优先而不是 clipboard API：
             *   很多博客站是 http 访问的（尤其是内网 / 测试环境），
             *   navigator.clipboard 需要安全上下文，那里会直接 reject。
             *   所以先试 clipboard，失败立刻退回 execCommand，两条路都留着。
             */
            if (el.classList.contains('tt-social-mail')) {
                var rev = el.getAttribute('data-m') || '';
                if (!rev) { return; }
                var addr = rev.split('').reverse().join('');
                el.setAttribute('title', '点击复制：' + addr);
                el.setAttribute('aria-label', '复制邮箱 ' + addr);

                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    copyText(addr);
                });
                return;
            }

            // 复制
            if (el.classList.contains('tt-social-copy')) {
                el.addEventListener('click', function (e) {
                    e.preventDefault();
                    var text = el.getAttribute('data-copy') || '';
                    if (!text) { return; }
                    copyText(text);
                });
            }
        });
    }

    /**
     * 复制文本 + toast 反馈（邮箱 / QQ / 微信共用）
     */
    function copyText(text) {
        var done = function () { toast('已复制：' + text); };
        var fail = function () { toast('复制失败，请手动选择：' + text, 'error'); };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(function () {
                legacyCopy(text) ? done() : fail();
            });
        } else {
            legacyCopy(text) ? done() : fail();
        }
    }

    /**
     * 老浏览器 / 非 https 环境下的复制兜底
     * navigator.clipboard 需要安全上下文（https 或 localhost），
     * 用 http 访问后台/前台的站点会拿不到，只能退回 execCommand。
     */
    function legacyCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:absolute;left:-9999px;top:0;';
        body.appendChild(ta);
        ta.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        body.removeChild(ta);
        return ok;
    }

    function boot() {
        // 遮罩要在 initToc 绑定之前存在：initToc 会读 #tt-toc-mask 挂点击关闭。
        // 模板里只在文章页输出 #tt-toc 空壳，遮罩由这里按需补一个。
        if (document.getElementById('tt-toc') && !document.getElementById('tt-toc-mask')) {
            var mask = document.createElement('div');
            mask.className = 'tt-toc-mask';
            mask.id = 'tt-toc-mask';
            (document.querySelector('.tt-main') || body).appendChild(mask);
        }

        initTheme();
        initCards();
        initBackTop();
        initReply();
        initCommentSubmit();
        document.querySelectorAll('.tt-article-content table').forEach(function (table) {
            var wrap = document.createElement('div');
            wrap.className = 'tt-table-scroll';
            table.parentNode.insertBefore(wrap, table);
            wrap.appendChild(table);
        });
        initCodeCopy();
        initNavScroll();
        initHeaderState();
        initMobileSearch();
        initMobileMenu();
        initToc();
        initProgress();
        initActions();
        initLightbox();
        initCommentMore();
        initCommentTrans();
        initSocial();
    }

    if (document.readyState === 'loading') {
        on(document, 'DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
