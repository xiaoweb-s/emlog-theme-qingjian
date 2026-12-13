<?php
/*@support tpl_options*/

/**
 * 青简主题 - 模板设置
 *
 * 在后台「外观 → 模板」页面，点击当前主题卡片右侧的齿轮图标即可打开本设置面板。
 * 读取方式：tt_opt('键名') / tt_opt_on('键名')（定义在 module.php）。
 *
 * 注意：这里只用 Emlog Pro 内置支持的 4 种类型（radio / image / text / checkon）。
 * number、slider、border 等扩展类型需要额外的主题选项框架插件，未使用。
 */

defined('EMLOG_ROOT') || exit('access denied!');

if (!function_exists('tt_theme_options')) {
    function tt_theme_options() {
        return [
            // 分组导航：key 会被下面各配置项的 labels 引用
            'TplOptionsNavi' => [
                'name'        => '青简主题设置',
                'values'      => [
                    'tpl-home'    => '首页列表',
                    'tpl-side'    => '侧边栏',
                    'tpl-look'    => '外观',
                    'tpl-article' => '文章页',
                    'tpl-interact'=> '互动与统计',
                ],
                'description' => '所有选项保存后刷新前台即可生效。热门文章数量、页脚文案等通用项请在 Emlog 自带的后台设置里改，不在这里重复。',
            ],
            /* ================= 首页列表 ================= */

            'tt_hero_on' => [
                'labels'      => 'tpl-home',
                'type'        => 'checkon',
                'name'        => '显示首页 Hero 区',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '首页顶部的主视觉区：背景图 + 一句话标题 + 副标题 + 主按钮。只在首页显示，分类页 / 搜索页不显示。',
            ],

            'tt_hero_img' => [
                'labels'      => 'tpl-home',
                'type'        => 'text',
                'name'        => 'Hero 背景图地址',
                'default'     => '',
                'description' => '留空则使用主题内置的风景图。建议 1600×520 以上的横图。',
            ],

            'tt_hero_title' => [
                'labels'      => 'tpl-home',
                'type'        => 'text',
                'name'        => 'Hero 主标题',
                'default'     => '记录所思，分享所见',
                'description' => '留空则用站点副标题（后台设置的博客描述）。',
            ],

            'tt_hero_sub' => [
                'labels'      => 'tpl-home',
                'type'        => 'text',
                'name'        => 'Hero 副标题',
                'default'     => '把日常灵感与技术笔记，慢慢整理成自己的知识角落。',
                'description' => '主标题下面那一行说明文字，可留空。',
            ],

            'tt_hero_btn' => [
                'labels'      => 'tpl-home',
                'type'        => 'text',
                'name'        => 'Hero 按钮文字',
                'default'     => '开始阅读',
                'description' => '按钮跳转到页面下方文章列表。留空则不显示按钮。',
            ],


            'tt_home_cover' => [
                'labels'      => 'tpl-home',
                'type'        => 'checkon',
                'name'        => '列表显示封面图',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '关闭后列表卡片只显示标题和摘要，不显示缩略图。',
            ],

            'tt_home_excerpt' => [
                'labels'      => 'tpl-home',
                'type'        => 'checkon',
                'name'        => '显示文章摘要',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '关闭后卡片更紧凑，一屏能看更多文章。',
            ],

            'tt_home_excerpt_len' => [
                'labels'      => 'tpl-home',
                'type'        => 'text',
                'name'        => '摘要字数',
                'default'     => '120',
                'description' => '建议 60 ~ 200。超出部分自动截断并加省略号。',
            ],

            'tt_home_meta' => [
                'labels'      => 'tpl-home',
                'type'        => 'checkon',
                'name'        => '显示日期 / 分类 / 阅读 / 评论数',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '卡片底部那行灰色元信息。',
            ],

            /* ================= 侧边栏 ================= */

            'tt_side_sticky' => [
                'labels'      => 'tpl-side',
                'type'        => 'checkon',
                'name'        => '侧边栏跟随滚动',
                'values'      => ['1' => '开启'],
                'default'     => '0',
                'description' => '开启后侧边栏会吸附在视口顶部，长文章阅读时不用反复滚回顶部。',
            ],

            /* ---- 个人资料卡：联系方式 ---- */

            'tt_social_on' => [
                'labels'      => 'tpl-side',
                'type'        => 'checkon',
                'name'        => '个人资料卡显示联系方式',
                'values'      => ['1' => '开启'],
                'default'     => '0',
                'description' => '开一排小图标：GitHub、微博、X、Telegram、B站、邮箱、RSS。下面每一项留空就自动隐藏，不占位。',
            ],

            'tt_social_github' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => 'GitHub',
                'default'     => '',
                'description' => '填用户名（如 emlog）或完整地址（https://github.com/emlog），两种都认。',
            ],

            'tt_social_weibo' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => '微博',
                'default'     => '',
                'description' => '填 UID、昵称或完整主页地址。UID 会拼成 weibo.com/u/{UID}。',
            ],

            'tt_social_x' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => 'X / Twitter',
                'default'     => '',
                'description' => '填 @handle 或完整地址。',
            ],

            'tt_social_telegram' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => 'Telegram',
                'default'     => '',
                'description' => '填频道 / 用户名（不含 @），或完整 t.me 地址。',
            ],

            'tt_social_bilibili' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => '哔哩哔哩',
                'default'     => '',
                'description' => '填 UID 或完整空间地址。',
            ],

            'tt_social_mail' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => '邮箱',
                'default'     => '',
                'description' => '默认启用反爬混淆：页面源码里是反转后的字符串，由脚本还原，爬到的是乱码。',
            ],

            'tt_social_rss' => [
                'labels'      => 'tpl-side',
                'type'        => 'checkon',
                'name'        => '显示 RSS 订阅',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => 'RSS 地址由内核生成（?rss），不需要手填。',
            ],

            'tt_social_qq' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => 'QQ（可选）',
                'default'     => '',
                'description' => '只填号码。做成「点击复制」，不跳转。留空则隐藏。',
            ],

            'tt_social_wechat' => [
                'labels'      => 'tpl-side',
                'type'        => 'text',
                'name'        => '微信号（可选）',
                'default'     => '',
                'description' => '只填 ID。做成「点击复制」，不跳转。留空则隐藏。',
            ],

            /* ================= 外观 ================= */

            'tt_brand_color' => [
                'labels'      => 'tpl-look',
                'type'        => 'text',
                'name'        => '品牌主色',
                'default'     => '#668b68',
                'description' => '十六进制颜色值，如 #668b68。用于按钮、链接高亮、选中态等。改完刷新即可看到效果。',
            ],

            'tt_theme_mode' => [
                'labels'      => 'tpl-look',
                'type'        => 'radio',
                'name'        => '默认配色模式',
                'values'      => [
                    'auto'  => '跟随系统（推荐）',
                    'light' => '始终浅色',
                    'dark'  => '始终深色',
                ],
                'default'     => 'auto',
                'description' => '访客仍可通过右上角按钮手动切换，手动选择会优先于这里。',
            ],

            'tt_logo_img' => [
                'labels'      => 'tpl-look',
                'type'        => 'image',
                'name'        => '站点 Logo 图片',
                'description' => '留空则显示站点文字名称。建议高度 40px 以内。注意：这里是页头 Logo，不是浏览器标签页图标。',
            ],

            'tt_favicon_img' => [
                'labels'      => 'tpl-look',
                'type'        => 'image',
                'name'        => '浏览器标签图标（favicon）',
                'description' => '显示在浏览器标签页上的小图标，建议正方形的 .ico 或 .png（32×32 / 64×64）。留空则使用 Emlog 后台「系统 → 设置 → 站点图标」里设置的图标。',
            ],

            'tt_foot_nav_show' => [
                'labels'      => 'tpl-look',
                'type'        => 'text',
                'name'        => '页脚导航白名单',
                'default'     => '',
                'description' => '只显示这里列出的导航名，用逗号分隔，如「关于,友链」。留空则走默认规则：一级分类全部输出，自定义导航排除「登录 / 注册 / 后台 / 关于」等入口项（想放回页脚就把名字填到这里）。',
            ],

            /* ================= 文章页 ================= */

            'tt_article_lede' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示文章导语',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '在标题和作者行之间显示一句导语，告诉读者这篇在讲什么。优先用 Emlog 自带的摘要字段，没有摘要就自动从正文第一段取前 78 字（在标点处收口）。给想要手动控制的文章写摘要即可。',
            ],

            'tt_article_cover' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示文章封面大图',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '文章有封面时，在正文上方显示一张大图。',
            ],

            'tt_article_readtime' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示预计阅读时长',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '按中文约 400 字/分钟估算。',
            ],

            'tt_article_related' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示相关推荐',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '优先推荐同分类最新文章，不足时用全站最新补齐。',
            ],

            'tt_article_related_num' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '相关推荐数量',
                'default'     => '4',
                'description' => '建议 2 ~ 8。',
            ],

            /* ================= 评论翻译 ================= */

            'tt_trans_on' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '评论自动翻译',
                'values'      => ['1' => '开启'],
                'default'     => '0',
                'description' => '外文评论旁显示「翻译」按钮，点击由 AI 翻译成中文并永久缓存。译文单独存表，不改动评论原文。需先在「设置 → AI」配置模型。',
            ],

            'tt_trans_target' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '译文语言',
                'default'     => '中文',
                'description' => '留空默认中文。想反向使用（中文评论译成英文）就填「English」，此时判定逻辑也会对调。',
            ],

            'tt_trans_min_len' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '翻译最短长度',
                'default'     => '8',
                'description' => '少于这个字数的评论不提供翻译，避免「ok」「thanks」这类无意义翻译。建议 5 ~ 15。',
            ],

            /* ================= 版权声明 ================= */

            'tt_article_license' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示版权声明块',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '在文章正文结束后显示一张卡片式版权声明，含许可协议、署名要求与本文原文链接。默认开启。',
            ],

            'tt_license_name' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '许可协议名称',
                'default'     => 'CC BY-NC-SA 4.0',
                'description' => '显示在声明块标题处，例如 CC BY-NC-SA 4.0、CC BY 4.0、保留所有权利。',
            ],

            'tt_license_url' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '许可协议链接',
                'default'     => 'https://creativecommons.org/licenses/by-nc-sa/4.0/deed.zh',
                'description' => '点协议名跳转到协议原文。留空则只显示文字、不可点击。',
            ],

            'tt_license_extra' => [
                'labels'      => 'tpl-article',
                'type'        => 'text',
                'name'        => '补充说明',
                'default'     => '',
                'description' => '可选。显示在声明末尾的一行小字，例如「文中代码示例采用 MIT 协议」。留空不显示。',
            ],

            /* ================= 互动与统计 ================= */

            'tt_article_toc' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '显示文章目录（TOC）',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '自动抓取正文里的 h2 / h3 生成左侧目录，滚动时高亮当前章节；手机端使用悬浮按钮打开目录。关闭后正文里书写的锚点 id 也会保留。',
            ],

            'tt_toc_min' => [
                'labels'      => 'tpl-article',
                'type'        => 'radio',
                'name'        => '目录最小层级',
                'values'      => [
                    '2' => '从 h2 开始',
                    '3' => '从 h3 开始',
                    '4' => '从 h4 开始',
                ],
                'default'     => '2',
                'description' => '文章标题层级比较深时（h1 当大标题用），选「从 h2 开始」更合适。',
            ],

            'tt_read_progress' => [
                'labels'      => 'tpl-article',
                'type'        => 'checkon',
                'name'        => '顶部阅读进度条',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '页面最顶端一条 3px 的进度线，跟随滚动显示阅读百分比。',
            ],

            'tt_article_like' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '显示点赞按钮',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '使用 Emlog 内核的投票表（blog.like_count），同一个人按 IP 只计一次，刷新也不会重复计数。',
            ],

            'tt_like_text' => [
                'labels'      => 'tpl-interact',
                'type'        => 'text',
                'name'        => '点赞按钮文案',
                'default'     => '',
                'description' => '留空则用默认的「点赞」。想换个说法（如「有用」「喜欢」）填这里，已点赞状态固定显示「已赞」。',
            ],

            'tt_image_lightbox' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '点击图片放大预览',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '正文、图集、微语里的大图点开是全屏灯箱，支持左右切换与滑动。头像和表情图不参与。',
            ],

            'tt_article_collect' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '显示收藏按钮',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '收藏必须登录（内核限制）。未登录点击会提示去登录。',
            ],

            'tt_article_share' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '显示分享按钮',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '优先调用系统分享面板（手机端），桌面端自动复制链接并提示。',
            ],

            'tt_view_guard' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '阅读量防刷',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '同一访客（IP + 浏览器）在下方时间窗口内只计 1 次阅读，爬虫与管理员预览不计。关闭则退回 Emlog 原生行为（每次刷新 +1）。',
            ],

            'tt_view_window' => [
                'labels'      => 'tpl-interact',
                'type'        => 'radio',
                'name'        => '防刷时间窗口',
                'values'      => [
                    '1' => '1 小时',
                    '6' => '6 小时',
                    '24'=> '24 小时',
                    '72'=> '3 天',
                ],
                'default'     => '6',
                'description' => '窗口内重复访问不重复计数。想统计得更严格就选长一点。',
            ],

            'tt_copy_protect' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '复制时追加版权信息',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '在文章页复制正文时自动在末尾附上原文链接（代码块不追加）。纯前端行为，拦不住截屏与查看源码。',
            ],

            'tt_code_copy' => [
                'labels'      => 'tpl-interact',
                'type'        => 'checkon',
                'name'        => '代码块一键复制',
                'values'      => ['1' => '开启'],
                'default'     => '1',
                'description' => '正文里的 <pre> 代码块右上角显示「复制」按钮。',
            ],
        ];
    }
}

if (!function_exists('tt_defaults')) {
    function tt_defaults() {
        $defaults = array();
        foreach (tt_theme_options() as $key => $field) {
            if (strpos($key, 'tt_') === 0) { $defaults[$key] = $field['default'] ?? ''; }
        }
        return $defaults;
    }
}

$options = tt_theme_options();
