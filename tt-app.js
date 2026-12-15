(function () {
    'use strict';

    var CFG = window.TT_CFG || {};
    var root = document.documentElement;
    var body = document.body;

    function on(el, type, fn, opts) {
        if (el && el.addEventListener) { el.addEventListener(type, fn, opts); }
    }

    var toastTimer = null;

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

        void box.offsetWidth;
        box.classList.add('is-show');

        if (toastTimer) { clearTimeout(toastTimer); }
        var text = String(msg || '');

        var dur = ms || Math.max(1800, Math.min(5000, text.length * 300));
        toastTimer = setTimeout(function () { box.classList.remove('is-show'); }, dur);
    }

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

        function switchTheme(theme) {
            var reduce = window.matchMedia
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (reduce || typeof document.startViewTransition !== 'function') {
                apply(theme);
                return;
            }
            var r = btn.getBoundingClientRect();
            var cx = r.left + r.width / 2;
            var cy = r.top + r.height / 2;
            var dx = Math.max(cx, window.innerWidth - cx);
            var dy = Math.max(cy, window.innerHeight - cy);
            var radius = Math.ceil(Math.sqrt(dx * dx + dy * dy));
            var vt = document.startViewTransition(function () {
                apply(theme);
            });
            vt.ready.then(function () {
                root.animate(
                    {
                        clipPath: [
                            'circle(0px at ' + cx + 'px ' + cy + 'px)',
                            'circle(' + radius + 'px at ' + cx + 'px ' + cy + 'px)'
                        ]
                    },
                    {
                        duration: 520,
                        easing: 'cubic-bezier(.4, 0, .2, 1)',
                        pseudoElement: '::view-transition-new(root)'
                    }
                );
            }).catch(function () {});
        }

        on(btn, 'click', function () {
            switchTheme(currentTheme() === 'dark' ? 'light' : 'dark');
        });

        if (window.matchMedia) {
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            var onChange = function () {
                if (!root.getAttribute('data-theme')) { root.setAttribute('data-theme', mq.matches ? 'dark' : 'light'); }
            };
            if (mq.addEventListener) { mq.addEventListener('change', onChange); }
            else if (mq.addListener) { mq.addListener(onChange); }
        }
    }

    function initCards() {
        on(document, 'click', function (e) {
            var card = e.target.closest ? e.target.closest('.tt-card[data-href]') : null;
            if (!card) { return; }
            if (e.target.closest('a, button, input, textarea, select, label')) { return; }
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
            window.location.href = card.getAttribute('data-href');
        });

        document.addEventListener('pointerdown', function (e) {
            if (!('startViewTransition' in document)) { return; }
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) { return; }

            var card = e.target.closest ? e.target.closest('.tt-card[data-href]') : null;
            if (!card) { return; }

            var titleEl = card.querySelector('.tt-card-title a') || card.querySelector('.tt-card-title');
            if (!titleEl) { return; }

            titleEl.style.viewTransitionName = 'tt-article-title';
        }, true);

        document.addEventListener('pointerup', function () {
            var named = document.querySelectorAll('[style*="view-transition-name"]');
            Array.prototype.forEach.call(named, function (el) {
                el.style.viewTransitionName = '';
            });
        }, { passive: true, capture: true });
    }

    function initBackTop() {
        var btn = document.getElementById('tt-backtop');
        if (!btn) { return; }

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

    function initCommentSubmit() {
        var form = document.getElementById('commentform');
        if (!form) { return; }

        var submitting = false;

        var respInput = form.querySelector('input[name="resp"]');
        if (!respInput) {
            respInput = document.createElement('input');
            respInput.type = 'hidden';
            respInput.name = 'resp';
            form.appendChild(respInput);
        }
        respInput.value = 'json';

        form.addEventListener('submit', function (e) {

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

            function handle(json) {
                var mode = (json.data && typeof json.data === 'object' && json.data.mode) ? json.data.mode : '';

                if (json.code !== 0 && mode !== 'review') {
                    restore();
                    toast(json.msg || '提交失败，请稍后再试', 'error');
                    return;
                }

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

                    restore();
                    toast(typeof json.data === 'string' && json.data
                        ? json.data
                        : '评论已提交，等待审核后显示', 'ok');
                }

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

                            var first = list.querySelector('.tt-comment-item');
                            if (first) {
                                requestAnimationFrame(function () {
                                    first.classList.add('is-new');
                                    setTimeout(function () { first.classList.remove('is-new'); }, 420);
                                });
                            }
                        })
                        .catch(function () {  });
                }, 400);
            }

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

                    if (!ev.target || !ev.target.contentWindow) { return; }
                    var doc = null;
                    try { doc = ev.target.contentWindow.document; } catch (err) { doc = null; }
                    if (!doc || !doc.body) { return; }
                    var txt = (doc.body.textContent || '').trim();
                    if (txt === '') { return; }
                    done();

                    try {
                        var j = JSON.parse(txt);
                        if (j && typeof j.code === 'number') { handle(j); }
                    } catch (err2) {  }
                });

                form.submit();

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

                    restore();
                    toast('提交结果确认失败，请刷新页面确认是否已发表', 'error');
                    return;
                }
                handle(json);
            }).catch(function () {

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

    function initNavScroll() {
        var nav = document.querySelector('.tt-nav');
        if (!nav) { return; }
        function update() {
            nav.classList.toggle('is-scrollable', nav.scrollWidth > nav.clientWidth + 4);
        }
        on(window, 'resize', update, { passive: true });
        update();
    }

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

        var lastScrollY = 0;
        var isLocked = false;

        function lockScroll() {
            if (isLocked) { return; }
            var sw = window.innerWidth - root.clientWidth;
            if (sw > 0) { body.style.paddingRight = sw + 'px'; }
            root.style.overflow = 'hidden';
            isLocked = true;
        }

        function unlockScroll() {
            if (!isLocked) { return; }
            root.style.overflow = '';
            body.style.paddingRight = '';
            isLocked = false;

            var cur = window.scrollY || window.pageYOffset || 0;
            if (Math.abs(cur - lastScrollY) > 1) {
                window.scrollTo({ top: lastScrollY, left: 0, behavior: 'auto' });
            }
        }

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
                goToItem(it, fragment);
            });

            list.appendChild(a);
            links.push(a);
        });

        if (toggle) {
            toggle.hidden = false;
        }

        function goToItem(it, fragment) {
            var headerH = parseInt(getComputedStyle(root).getPropertyValue('--tt-header-h'), 10) || 68;

            var dest = it.el.getBoundingClientRect().top + (window.scrollY || window.pageYOffset || 0) - headerH - 16;
            dest = Math.max(0, Math.round(dest));

            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            setOpen(false);
            openIntent(reduce ? 260 : 1100);

            var cur = window.scrollY || window.pageYOffset || 0;
            var jump = reduce ? 'auto' : 'smooth';

            requestAnimationFrame(function () {
                if (Math.abs(cur - dest) < 4) {

                    window.scrollTo({ top: Math.max(0, dest - 1), left: 0, behavior: 'auto' });
                    requestAnimationFrame(function () {
                        window.scrollTo({ top: dest, left: 0, behavior: jump });
                    });
                } else {
                    window.scrollTo({ top: dest, left: 0, behavior: jump });
                }
            });

            if (history.replaceState) {
                try { history.replaceState(null, '', fragment); } catch (_) {  }
            }
        }

        function setOpen(open) {
            panel.classList.toggle('is-open', open);
            if (mask) { mask.classList.toggle('is-show', open); }
            if (toggle) {
                toggle.classList.toggle('is-active', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                toggle.setAttribute('aria-label', open ? '关闭目录' : '打开文章目录');
            }

            if (open) {
                lastScrollY = window.scrollY || window.pageYOffset || 0;
                root.style.setProperty('--tt-scroll-y', lastScrollY + 'px');
                lockScroll();
                root.classList.add('tt-toc-lock');
            } else {
                var wasLocked = root.classList.contains('tt-toc-lock');
                root.classList.remove('tt-toc-lock');
                if (wasLocked) { unlockScroll(); }
            }

            if (!open) {
                requestAnimationFrame(function () {
                    panel.style.transform = '';
                    panel.style.transition = '';
                    if (mask) { mask.style.opacity = ''; mask.style.transition = ''; }
                });
            }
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

        var drag = null;
        var HANDLE = 90;

        function onTouchStart(e) {
            if (!window.matchMedia('(max-width: 760px)').matches) { return; }
            if (!panel.classList.contains('is-open')) { return; }
            if (e.touches.length !== 1) { return; }

            var inHead = !!(e.target.closest && e.target.closest('.tt-toc-head'));

            if (!inHead && list.scrollTop > 0) { return; }

            drag = {
                y: e.touches[0].clientY,
                t: Date.now(),
                moved: false,
                active: true
            };
            panel.style.transition = 'none';
            if (mask) { mask.style.transition = 'none'; }
        }

        function onTouchMove(e) {
            if (!drag || !drag.active) { return; }
            var dy = e.touches[0].clientY - drag.y;
            if (dy <= 0) {

                panel.style.transform = '';
                drag.active = false;
                return;
            }
            drag.moved = true;
            var offset = Math.min(dy, panel.offsetHeight);
            panel.style.transform = 'translateY(' + offset + 'px)';
            if (mask) {
                mask.style.opacity = String(Math.max(0, 1 - offset / panel.offsetHeight));
            }
            e.preventDefault();
        }

        function onTouchEnd(e) {
            if (!drag) { return; }
            var wasActive = drag.active;
            var dy = (e.changedTouches[0] ? e.changedTouches[0].clientY : 0) - drag.y;
            var dt = Math.max(1, Date.now() - drag.t);
            var speed = dy / dt;

            drag = null;
            panel.style.transition = '';
            if (mask) { mask.style.transition = ''; }
            panel.style.transform = '';
            if (mask) { mask.style.opacity = ''; }

            if (!wasActive || dy <= 8) { return; }

            if (dy > HANDLE || speed > 0.5) {
                setOpen(false);
            }
        }

        panel.addEventListener('touchstart', onTouchStart, { passive: true });
        panel.addEventListener('touchmove', onTouchMove, { passive: false });
        panel.addEventListener('touchend', onTouchEnd, { passive: true });
        panel.addEventListener('touchcancel', onTouchEnd, { passive: true });

        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && panel.classList.contains('is-open')) {
                setOpen(false);
                if (toggle) { toggle.focus(); }
            }
        });

        on(window, 'resize', function () {
            if (!window.matchMedia('(max-width: 760px)').matches && panel.classList.contains('is-open')) { setOpen(false); }
        }, { passive: true });

        var activeIdx = -1;

        var scrollIntent = false;
        var intentTimer = null;

        function openIntent(ms) {
            scrollIntent = true;
            if (intentTimer) { clearTimeout(intentTimer); }
            intentTimer = setTimeout(function () { scrollIntent = false; }, ms || 900);
        }

        function closeIntent() {
            scrollIntent = false;
            if (intentTimer) { clearTimeout(intentTimer); intentTimer = null; }
        }

        on(window, 'wheel', closeIntent, { passive: true });
        on(window, 'touchstart', function (e) {

            if (panel.contains(e.target)) { return; }
            closeIntent();
        }, { passive: true });
        on(window, 'keydown', function (e) {
            if (e.key === 'PageDown' || e.key === 'PageUp' || e.key === 'Home' || e.key === 'End' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                closeIntent();
            }
        });

        var indicator = document.createElement('span');
        indicator.className = 'tt-toc-indicator';
        indicator.setAttribute('aria-hidden', 'true');
        list.appendChild(indicator);

        function moveIndicator() {
            var l = links[activeIdx];
            if (!l) {
                indicator.style.opacity = '0';
                return;
            }
            var top = l.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
            indicator.style.transform = 'translateY(' + top + 'px)';
            indicator.style.height = l.offsetHeight + 'px';
            indicator.style.opacity = '1';
        }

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
            moveIndicator();

            var l = links[idx];
            var listRect = list.getBoundingClientRect();
            var lRect = l.getBoundingClientRect();
            var pad = 8;

            if (scrollIntent) { return; }

            var maxTop = Math.max(0, (list.scrollHeight || 0) - (list.clientHeight || 0));
            var next = null;

            if (lRect.top - listRect.top - pad < 0) {
                next = list.scrollTop + (lRect.top - listRect.top - pad);
            } else if (lRect.bottom - listRect.bottom + pad > 0) {
                next = list.scrollTop + (lRect.bottom - listRect.bottom + pad);
            }

            if (next === null) { return; }
            next = Math.max(0, Math.min(maxTop, next));
            if (Math.abs(next - list.scrollTop) < 0.5) { return; }

            list.scrollTop = next;

            moveIndicator();
        }

        var headerH = parseInt(getComputedStyle(root).getPropertyValue('--tt-header-h'), 10) || 68;
        var ticking = false;

        function calcActive() {
            ticking = false;
            var mark = window.scrollY + headerH + 120;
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

        if (location.hash && location.hash.length > 1) {
            var targetId = location.hash.substring(1);
            try { targetId = decodeURIComponent(targetId); } catch (_) {  }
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

                var rect = content.getBoundingClientRect();
                var start = rect.top + window.scrollY;
                var end = start + content.offsetHeight;

                var span = Math.max(1, (end - start) - (window.innerHeight * 0.5));
                pct = (window.scrollY - start) / span;
            } else {
                pct = max > 0 ? window.scrollY / max : 0;
            }

            pct = Math.max(0, Math.min(1, pct));
            fill.style.transform = 'scaleX(' + pct + ')';
            bar.setAttribute('aria-valuenow', Math.round(pct * 100));

            bar.classList.toggle('is-on', window.scrollY > 40);
        }

        on(window, 'scroll', function () {
            if (!ticking) { ticking = true; requestAnimationFrame(calc); }
        }, { passive: true });
        on(window, 'resize', calc, { passive: true });
        calc();
    }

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

        var shareBtn = document.getElementById('tt-share-btn');
        if (shareBtn) {
            on(shareBtn, 'click', function () {
                var data = {
                    title: document.title,
                    url: location.href.split('#')[0]
                };

                if (navigator.share) {
                    navigator.share(data).catch(function () {  });
                    return;
                }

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

    function initLightbox() {
        if (CFG.lightbox === false) { return; }

        var groups = [
            { sel: '#tt-article-content img', root: '#tt-article-content' },
            { sel: '.tt-gallery img', root: '.tt-gallery' },
            { sel: '.tt-twitter-img img', root: '.tt-twitter-img' }
        ];

        var box = null;
        var imgEl = null;
        var idxEl = null;
        var list = [];
        var cur = 0;
        var scrollY = 0;
        var lastFocus = null;

        function realSrc(img) {

            var cands = ['data-src', 'data-original', 'data-lazy-src', 'data-actualsrc', 'src'];
            for (var i = 0; i < cands.length; i++) {
                var v = img.getAttribute(cands[i]);
                if (v && String(v).trim() !== '') { return String(v).trim(); }
            }
            return '';
        }

        function resolveSrc(img) {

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

            on(box, 'click', function (e) {
                if (e.target === box || e.target.classList.contains('tt-lb-stage')) { close(); }
            });

            on(document, 'keydown', function (e) {
                if (box.hidden) { return; }
                if (e.key === 'Escape') { close(); }
                else if (e.key === 'ArrowLeft') { go(-1); }
                else if (e.key === 'ArrowRight') { go(1); }
            });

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

            lastFocus = document.activeElement;
            scrollY = window.scrollY;
            root.classList.add('tt-lb-open');
            box.hidden = false;
            render();

            box.querySelector('.tt-lb-close').focus();
        }

        function close() {
            if (!box || box.hidden) { return; }
            box.hidden = true;
            root.classList.remove('tt-lb-open');
            imgEl.removeAttribute('src');

            window.scrollTo(0, scrollY);
            if (lastFocus && lastFocus.focus) { lastFocus.focus(); }
            lastFocus = null;
        }

        groups.forEach(function (g) {
            var imgs = document.querySelectorAll(g.sel);
            if (!imgs.length) { return; }

            Array.prototype.forEach.call(imgs, function (img) {

                if (img.closest && img.closest('.tt-avatar-fallback, .tt-comment-avatar, .tt-twitter-avatar')) { return; }
                var w = parseInt(img.getAttribute('width'), 10);
                var h = parseInt(img.getAttribute('height'), 10);
                if ((w > 0 && w <= 40) || (h > 0 && h <= 40)) { return; }

                img.classList.add('tt-zoomable');
                on(img, 'click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();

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

    function initMobileMenu() {
        var btn = document.getElementById('tt-menu-toggle');
        var nav = document.getElementById('tt-site-nav');
        if (!btn || !nav) { return; }

        function isOpen() { return nav.classList.contains('is-open'); }

        function setOpen(open) {
            nav.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.setAttribute('aria-label', open ? '关闭导航菜单' : '打开导航菜单');

            btn.classList.toggle('is-active', open);
        }
        setOpen(false);

        on(btn, 'click', function (e) {

            e.stopPropagation();
            var next = !isOpen();
            setOpen(next);
            if (next) {

                var sp = document.getElementById('tt-search-panel');
                var sb = document.getElementById('tt-search-toggle');
                if (sp && !sp.hasAttribute('hidden')) {
                    sp.hidden = true;
                    if (sb) { sb.setAttribute('aria-expanded', 'false'); }
                }
            }
        });

        function isInside(e) {
            var path = (typeof e.composedPath === 'function') ? e.composedPath() : null;
            if (path && path.length) {
                for (var i = 0; i < path.length; i++) {
                    var n = path[i];
                    if (n === nav || n === btn) { return true; }

                    if (n === document || n === window) { break; }
                }
                return false;
            }

            var t = e.target;
            if (t && t.nodeType === 3) { t = t.parentNode; }
            if (!t || !t.closest) { return false; }
            return !!(t.closest('#tt-site-nav') || t.closest('#tt-menu-toggle'));
        }

        on(document, 'pointerdown', function (e) {
            if (!isOpen()) { return; }
            if (isInside(e)) { return; }
            setOpen(false);
        }, { passive: true });

        on(document, 'click', function (e) {
            if (!isOpen()) { return; }
            if (isInside(e)) { return; }
            setOpen(false);
        });

        on(document, 'keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) { setOpen(false); btn.focus(); }
        });

        var mobile = window.matchMedia('(max-width: 760px)');
        on(window, 'resize', function () { if (!mobile.matches && isOpen()) { setOpen(false); } });

        on(nav, 'click', function (e) {
            if (mobile.matches && e.target.closest && e.target.closest('a')) { setOpen(false); }
        });
    }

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

                btn.setAttribute('title', (err && err.message) || '翻译失败，请稍后重试');
            });
        });
    }

    function initSocial() {
        var links = document.querySelectorAll('.tt-social-link');
        if (!links.length) { return; }

        Array.prototype.forEach.call(links, function (el) {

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

    function initNavScrollSpy() {

        if (!document.body.classList.contains('tt-page-home')) { return; }

        var feed = document.getElementById('tt-feed-anchor');
        var nav  = document.getElementById('tt-site-nav');
        if (!feed || !nav) { return; }

        var homeLink = null, docLink = null;
        var links = nav.querySelectorAll('a');
        Array.prototype.forEach.call(links, function (a) {
            var href = a.getAttribute('href') || '';
            if (href.indexOf('#tt-feed-anchor') !== -1) { docLink = a; }
            else if (homeLink === null && a.className.indexOf('tt-nav-account') === -1) { homeLink = a; }
        });
        if (!docLink || !homeLink) { return; }

        if (!('IntersectionObserver' in window)) { return; }

        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                var onList = en.isIntersecting;
                docLink.classList.toggle('active', onList);
                homeLink.classList.toggle('active', !onList);

                if (onList) {
                    docLink.setAttribute('aria-current', 'true');
                    homeLink.removeAttribute('aria-current');
                } else {
                    homeLink.setAttribute('aria-current', 'page');
                    docLink.removeAttribute('aria-current');
                }
            });
        }, { rootMargin: '-20% 0px -60% 0px', threshold: 0 });

        io.observe(feed);
    }

    function initPageTransition() {
        var supportsViewTransition = 'startViewTransition' in document;

        function isSamePageLink(a) {
            var href = a.getAttribute('href');
            if (!href) { return false; }
            if (href.charAt(0) === '#') { return false; }
            if (/^(mailto:|tel:|javascript:)/i.test(href)) { return false; }
            if (a.target === '_blank' || a.hasAttribute('download')) { return false; }
            if (a.hostname && a.hostname !== location.hostname) { return false; }

            var u = new URL(a.href, location.href);
            if (u.pathname !== location.pathname) { return false; }
            return u.search === location.search;
        }

        document.addEventListener('pointerdown', function (e) {
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (!a) { return; }

            if (!isSamePageLink(a) && !supportsViewTransition) {
                body.classList.add('tt-leaving');
            }
        }, { passive: true });

        document.addEventListener('click', function (e) {
            if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (!a) { return; }

            var href = a.getAttribute('href') || '';
            if (href.charAt(0) === '#') { return; }
            if (!isSamePageLink(a)) { return; }
            if (new URL(a.href, location.href).hash) { return; }

            e.preventDefault();

            if (window.scrollY <= 2) { return; }

            var reduce = window.matchMedia
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });

            if (location.hash !== '#' && location.hash !== '') {
                if (history.replaceState) { history.replaceState(null, '', location.pathname + location.search); }
            }
        }, { passive: false });

        function clear() { body.classList.remove('tt-leaving'); }
        document.addEventListener('pointerup', clear, { passive: true });
        document.addEventListener('pointercancel', clear, { passive: true });
        document.addEventListener('dragstart', clear, { passive: true });

        window.addEventListener('pageshow', function (ev) {
            if (ev.persisted) { clear(); }
        });
    }

    function boot() {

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
        initNavScrollSpy();
        initPageTransition();
    }

    if (document.readyState === 'loading') {
        on(document, 'DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
