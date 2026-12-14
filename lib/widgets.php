<?php
defined('TS_ROOT') or exit;
// Widgets: small blocks the owner places in the areas a theme offers (a sidebar, a footer, below posts).
//
// A theme lists its areas in theme.json and calls ts_widgets('sidebar') where the block should appear.
// What is placed where is kept in data/widgets.php, so switching to another theme that has an area with the
// same name keeps the widgets. Widgets in the special "site" area have no place on the page: they add
// something to every page, such as the Google Analytics tag.

final class TSWidgets
{
    public const SHOW = ['all' => 'Everywhere', 'home' => 'Home page and lists', 'posts' => 'Posts only', 'pages' => 'Pages only'];
    public const SITE = 'site';
    public const NETWORKS = ['x' => 'X', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'github' => 'GitHub',
        'linkedin' => 'LinkedIn', 'mastodon' => 'Mastodon', 'bluesky' => 'Bluesky', 'tiktok' => 'TikTok', 'website' => 'Website'];
    public const SHARE = ['x' => 'X', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'reddit' => 'Reddit', 'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram', 'bluesky' => 'Bluesky', 'email' => 'Email', 'copy' => 'Copy link'];

    // The kinds of widget. Each has a label, a short description, the fields the admin shows, and how it renders.
    // Field types: text, textarea, markdown, code, number, select, checks, lines, check.
    public static function types(): array
    {
        $f = fn(string $k, string $l, string $t = 'text', array $o = []) => ['k' => $k, 'l' => $l, 't' => $t] + $o;
        return [
            'text' => ['label' => 'Text', 'desc' => 'Write anything, with formatting, links and pictures.', 'icon' => 'fa-align-left',
                'fields' => [$f('body', 'Content', 'markdown', ['d' => '', 'help' => 'Markdown. HTML is allowed here.'])]],
            'html' => ['label' => 'Custom HTML', 'desc' => 'Paste your own HTML, such as a badge or a form.', 'icon' => 'fa-code',
                'fields' => [$f('code', 'HTML', 'code', ['d' => '', 'help' => 'Shown exactly as typed. Scripts and inline styles are blocked by the blog’s security rules; use pictures, links and plain HTML.'])]],
            'about' => ['label' => 'About me', 'desc' => 'Your picture, name and a short bio.', 'icon' => 'fa-user',
                'fields' => [$f('name', 'Name', 'text', ['d' => '', 'help' => 'Leave empty to use your name from Settings.']),
                    $f('bio', 'Short bio', 'textarea', ['d' => '', 'help' => 'Leave empty to use the blog description.']),
                    $f('picture', 'Show my picture', 'check', ['d' => true, 'help' => 'Upload it under Appearance.'])]],
            'newsletter' => ['label' => 'Newsletter', 'desc' => 'Collects email addresses. See and export them under Audience.', 'icon' => 'fa-envelope', 'js' => true,
                'fields' => [$f('intro', 'Text', 'textarea', ['d' => 'New posts, straight to your inbox.']),
                    $f('button', 'Button', 'text', ['d' => 'Subscribe']),
                    $f('rss', 'Also offer the RSS feed', 'check', ['d' => true])]],
            'share' => ['label' => 'Share', 'desc' => 'Buttons to share the page the reader is on.', 'icon' => 'fa-share-nodes', 'js' => true,
                'fields' => [$f('networks', 'Networks', 'checks', ['d' => ['x', 'facebook', 'linkedin', 'reddit', 'email', 'copy'], 'opts' => self::SHARE])]],
            'follow' => ['label' => 'Follow me', 'desc' => 'Links to your profiles elsewhere.', 'icon' => 'fa-at',
                'fields' => array_merge(array_map(fn($k, $v) => $f($k, $v . ' address', 'text', ['d' => '', 'ph' => 'https://']), array_keys(self::NETWORKS), self::NETWORKS),
                    [$f('email', 'Email address', 'text', ['d' => '']), $f('rss', 'Show the RSS feed', 'check', ['d' => true])])],
            'search' => ['label' => 'Search', 'desc' => 'A search box.', 'icon' => 'fa-magnifying-glass',
                'fields' => [$f('placeholder', 'Placeholder', 'text', ['d' => 'Search posts'])]],
            'recent' => ['label' => 'Recent posts', 'desc' => 'The newest posts.', 'icon' => 'fa-clock',
                'fields' => [$f('count', 'How many', 'number', ['d' => 5, 'min' => 1, 'max' => 20]), $f('dates', 'Show dates', 'check', ['d' => true]), $f('thumbs', 'Show small pictures', 'check', ['d' => false])]],
            'popular' => ['label' => 'Popular posts', 'desc' => 'Most read posts. Needs analytics turned on; otherwise shows the newest.', 'icon' => 'fa-fire',
                'fields' => [$f('count', 'How many', 'number', ['d' => 5, 'min' => 1, 'max' => 20]),
                    $f('days', 'Looking back', 'select', ['d' => '30', 'opts' => ['7' => 'a week', '30' => 'a month', '90' => 'three months', '365' => 'a year']]),
                    $f('thumbs', 'Show small pictures', 'check', ['d' => false])]],
            'tags' => ['label' => 'Topics', 'desc' => 'Your tags as a cloud or a list.', 'icon' => 'fa-hashtag',
                'fields' => [$f('style', 'Style', 'select', ['d' => 'cloud', 'opts' => ['cloud' => 'Cloud', 'list' => 'List', 'badges' => 'Square badges']]),
                    $f('counts', 'Show counts', 'check', ['d' => false]), $f('count', 'At most', 'number', ['d' => 20, 'min' => 1, 'max' => 100])]],
            'related' => ['label' => 'Related posts', 'desc' => 'Posts that share a topic with the one being read. Shows on posts only.', 'icon' => 'fa-link',
                'fields' => [$f('count', 'How many', 'number', ['d' => 4, 'min' => 1, 'max' => 10]), $f('thumbs', 'Show small pictures', 'check', ['d' => false])]],
            'toc' => ['label' => 'Contents', 'desc' => 'A list of the headings in the post being read. Shows on posts only.', 'icon' => 'fa-list-ol', 'js' => true,
                'fields' => [$f('depth', 'Headings', 'select', ['d' => '3', 'opts' => ['2' => 'Main headings only', '3' => 'Main and sub headings']])]],
            'comments' => ['label' => 'Recent comments', 'desc' => 'The latest approved comments. Needs comments turned on.', 'icon' => 'fa-comments',
                'fields' => [$f('count', 'How many', 'number', ['d' => 5, 'min' => 1, 'max' => 20])]],
            'links' => ['label' => 'Link list', 'desc' => 'A list of links, such as favorite blogs.', 'icon' => 'fa-list',
                'fields' => [$f('items', 'Links', 'lines', ['d' => '', 'help' => 'One per line: Name | https://address', 'ph' => 'Example | https://example.com'])]],
            'cta' => ['label' => 'Button', 'desc' => 'A message with a button, to point readers somewhere.', 'icon' => 'fa-hand-pointer',
                'fields' => [$f('text', 'Message', 'textarea', ['d' => '']), $f('button', 'Button text', 'text', ['d' => 'Learn more']),
                    $f('url', 'Button address', 'text', ['d' => '', 'ph' => 'https://']), $f('newtab', 'Open in a new tab', 'check', ['d' => false])]],
            'account' => ['label' => 'Reader account', 'desc' => 'Sign in, sign up and profile for readers. Turn on accounts under Settings.', 'icon' => 'fa-right-to-bracket', 'js' => true,
                'fields' => [$f('admin', 'Show a small “Owner sign in” link', 'check', ['d' => false])]],
            'tabs' => ['label' => 'Recent and updated', 'desc' => 'Two tabs: the newest posts and the ones changed lately, with small pictures.', 'icon' => 'fa-table-list', 'js' => true,
                'fields' => [$f('count', 'How many in each tab', 'number', ['d' => 5, 'min' => 1, 'max' => 10]), $f('thumbs', 'Show small pictures', 'check', ['d' => true]),
                    $f('first', 'First tab', 'text', ['d' => 'Recent']), $f('second', 'Second tab', 'text', ['d' => 'Updated'])]],
            'crumbs' => ['label' => 'Breadcrumbs', 'desc' => 'A trail showing where the reader is: Home, then the page.', 'icon' => 'fa-chevron-right',
                'fields' => [$f('home', 'First step', 'text', ['d' => 'Home'])]],
            'postinfo' => ['label' => 'Post details', 'desc' => 'Date badge, author, topics, reading time and last update. Shows on posts only.', 'icon' => 'fa-circle-info',
                'fields' => [$f('badge', 'Date badge', 'check', ['d' => true]), $f('author', 'Author', 'check', ['d' => true]), $f('topics', 'Topics', 'check', ['d' => true]),
                    $f('reading', 'Reading time', 'check', ['d' => true]), $f('updated', 'Last updated', 'check', ['d' => false])]],
            'postnav' => ['label' => 'Older and newer', 'desc' => 'Links to the posts before and after the one being read. Shows on posts only.', 'icon' => 'fa-arrows-left-right',
                'fields' => [$f('older', 'Older label', 'text', ['d' => 'Older']), $f('newer', 'Newer label', 'text', ['d' => 'Newer'])]],
            'pages' => ['label' => 'Pages menu', 'desc' => 'Your pages and links as a list, the same as the main menu.', 'icon' => 'fa-bars',
                'fields' => [$f('home', 'Start with a Home link', 'check', ['d' => true]), $f('topics', 'Include the Topics page', 'check', ['d' => true]),
                    $f('all', 'Include links that are not in the menu', 'check', ['d' => false])]],
            'brand' => ['label' => 'Site info', 'desc' => 'Your logo or name, with the blog description and a copyright line.', 'icon' => 'fa-id-card',
                'fields' => [$f('description', 'Show the description', 'check', ['d' => true]), $f('copyright', 'Show a copyright line', 'check', ['d' => false])]],
            'theme' => ['label' => 'Dark mode', 'desc' => 'A button readers use to switch between light and dark.', 'icon' => 'fa-circle-half-stroke', 'js' => true,
                'fields' => [$f('label', 'Button text', 'text', ['d' => 'Dark mode'])]],
            'notice' => ['label' => 'Notice', 'desc' => 'A colored box for news, a warning or a tip.', 'icon' => 'fa-bullhorn',
                'fields' => [$f('kind', 'Kind', 'select', ['d' => 'info', 'opts' => ['info' => 'Information', 'success' => 'Good news', 'warning' => 'Warning', 'danger' => 'Important']]),
                    $f('text', 'Message', 'textarea', ['d' => ''])]],
            'progress' => ['label' => 'Reading progress bar', 'desc' => 'A thin bar across the top that fills as readers scroll through a post. Nothing else shows.', 'icon' => 'fa-bars-progress', 'site' => true, 'js' => true,
                'fields' => [$f('where', 'Position', 'select', ['d' => 'top', 'opts' => ['top' => 'Top of the screen', 'bottom' => 'Bottom of the screen']])]],
            'ga' => ['label' => 'Google Analytics', 'desc' => 'Adds Google Analytics 4 to every page. Nothing shows to readers.', 'icon' => 'fa-chart-line', 'site' => true,
                'fields' => [$f('id', 'Measurement ID', 'text', ['d' => '', 'ph' => 'G-XXXXXXXXXX', 'help' => 'Find it in Google Analytics under Admin, Data streams.']),
                    $f('anonymize', 'Shorten visitor IP addresses', 'check', ['d' => true]),
                    $f('dnt', 'Respect “Do Not Track”', 'check', ['d' => true]),
                    $f('skip_admin', 'Do not count me when I am signed in', 'check', ['d' => true])]],
        ];
    }

    // Storage

    public static function load(): array
    {
        $d = ts_data_read('widgets');
        $areas = [];
        foreach ((array) ($d['areas'] ?? []) as $name => $list) {
            if (!is_string($name) || !is_array($list)) continue;
            $areas[$name] = array_values(array_filter($list, fn($w) => is_array($w) && isset($w['type'], $w['id'])));
        }
        return ['areas' => $areas];
    }

    public static function save(array $d): bool { return ts_data_write('widgets', $d); }

    // The areas the admin can fill: the theme's own, plus the invisible site area
    public static function areas(): array
    {
        return ts_theme_manifest()['areas'] + [self::SITE => 'Every page (nothing shows)'];
    }

    // Settings for a widget with defaults filled in
    public static function settings(array $w): array
    {
        $type = self::types()[$w['type']] ?? null;
        $s = (array) ($w['s'] ?? []);
        if (!$type) return $s;
        foreach ($type['fields'] as $f) if (!array_key_exists($f['k'], $s)) $s[$f['k']] = $f['d'] ?? '';
        return $s;
    }

    // Checks the list of areas the admin sent. Returns [areas, errors].
    public static function clean(array $in): array
    {
        $types = self::types();
        $allowed = self::areas();
        $out = []; $err = []; $ids = [];
        foreach ($in as $area => $list) {
            if (!isset($allowed[$area]) || !is_array($list)) continue;
            foreach (array_slice($list, 0, 30) as $w) {
                $t = (string) ($w['type'] ?? '');
                if (!isset($types[$t])) continue;
                if (!empty($types[$t]['site']) !== ($area === self::SITE)) { $err[] = $types[$t]['label'] . ' cannot be placed there.'; continue; }
                $id = preg_replace('/[^a-z0-9]/', '', (string) ($w['id'] ?? ''));
                if ($id === '' || isset($ids[$id])) $id = bin2hex(random_bytes(4));
                $ids[$id] = 1;
                $s = [];
                foreach ($types[$t]['fields'] as $f) {
                    $v = $w['s'][$f['k']] ?? ($f['d'] ?? '');
                    switch ($f['t']) {
                        case 'check': $v = !empty($v) && $v !== 'false'; break;
                        case 'number': $v = max($f['min'] ?? 0, min($f['max'] ?? 100, (int) $v)); break;
                        case 'select': $v = isset($f['opts'][(string) $v]) ? (string) $v : (string) $f['d']; break;
                        case 'checks': $v = array_values(array_intersect(array_keys($f['opts']), (array) $v)); break;
                        case 'markdown': $v = mb_substr(str_replace("\r\n", "\n", (string) $v), 0, 8000); break;
                        case 'code': $v = mb_substr(str_replace("\r\n", "\n", (string) $v), 0, 8000); break;
                        case 'lines': $v = mb_substr(str_replace("\r\n", "\n", (string) $v), 0, 3000); break;
                        case 'textarea': $v = mb_substr(trim((string) $v), 0, 600); break;
                        default: $v = mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)), 0, 200);
                    }
                    $s[$f['k']] = $v;
                }
                if ($t === 'ga' && $s['id'] !== '' && !preg_match('/^G-[A-Z0-9]{4,16}$/i', $s['id'])) { $err[] = 'The Google Analytics ID looks like G-XXXXXXXXXX.'; $s['id'] = ''; }
                if ($t === 'ga') $s['id'] = strtoupper($s['id']);
                $show = isset(self::SHOW[$w['show'] ?? '']) ? $w['show'] : 'all';
                $out[$area][] = ['id' => $id, 'type' => $t, 'title' => mb_substr(trim(strip_tags((string) ($w['title'] ?? ''))), 0, 60), 'show' => $show, 's' => $s];
            }
        }
        return [$out, $err];
    }

    // Rendering

    public static function context(): array
    {
        return $GLOBALS['ts_ctx'] ?? ['kind' => 'other', 'url' => ts_abs(), 'title' => (string) ts_cfg('title'), 'post' => null];
    }

    private static function visible(array $w, string $kind): bool
    {
        $show = $w['show'] ?? 'all';
        return $show === 'all' || ($show === 'home' && $kind === 'home') || ($show === 'posts' && $kind === 'post') || ($show === 'pages' && $kind === 'page');
    }

    // One widget by type with its default settings (plus any $over), for themes that want a built in block such as
    // a newsletter form when the admin has placed nothing. '' when the widget does not apply to this page.
    public static function inline(string $type, array $over = [], string $title = ''): string
    {
        $t = self::types()[$type] ?? null;
        if (!$t || !empty($t['site'])) return '';
        $w = ['id' => 'in-' . $type, 'type' => $type, 's' => $over];
        $body = (string) ($t['render'] ?? self::renderer($type))(self::settings($w), self::context(), $w);
        if (trim($body) === '') return '';
        if (!empty($t['js'])) $GLOBALS['ts_need_js'] = true;
        $GLOBALS['ts_need_css'] = true;
        return '<section class="ts-widget ts-w-' . e($type) . '" id="w-in-' . e($type) . '">' . ($title !== '' ? '<h3 class="ts-w-title">' . e($title) . '</h3>' : '') . '<div class="ts-w-body">' . $body . '</div></section>' . "\n";
    }

    // The HTML of one area. '' when nothing is placed there or nothing applies to this page.
    public static function area(string $name): string
    {
        $list = self::load()['areas'][$name] ?? [];
        if (!$list || $name === self::SITE) return '';
        $ctx = self::context();
        $types = self::types();
        $h = '';
        foreach ($list as $w) {
            $t = $types[$w['type']] ?? null;
            if (!$t || !empty($t['site']) || !self::visible($w, $ctx['kind'])) continue;
            $body = (string) ($t['render'] ?? self::renderer($w['type']))(self::settings($w), $ctx, $w);
            if (trim($body) === '') continue;
            if (!empty($t['js'])) $GLOBALS['ts_need_js'] = true;
            $title = (string) ($w['title'] ?? '');
            $h .= '<section class="ts-widget ts-w-' . e($w['type']) . '" id="w-' . e($w['id']) . '">'
                . ($title !== '' ? '<h3 class="ts-w-title">' . e($title) . '</h3>' : '') . '<div class="ts-w-body">' . $body . '</div></section>' . "\n";
        }
        if ($h === '') return '';
        $GLOBALS['ts_need_css'] = true;
        return '<div class="ts-widgets ts-area-' . e($name) . '">' . "\n" . $h . '</div>' . "\n";
    }

    private static function posts(): array { return ($GLOBALS['ts_store'] ?? null) ? $GLOBALS['ts_store']->published() : []; }

    private static function postList(array $posts, bool $dates = false, bool $thumbs = false, string $dateKey = 'date'): string
    {
        $o = '<ul class="ts-w-list' . ($thumbs ? ' ts-w-thumbs' : '') . '">';
        foreach ($posts as $p) {
            $d = (string) (($dateKey === 'updated' ? ($p['updated'] ?? '') : '') ?: $p['date']);
            $link = '<a href="' . e(ts_url($p['slug'])) . '">' . e($p['title']) . '</a>';
            $time = $dates ? '<time datetime="' . e(date('c', strtotime($d))) . '">' . e(ts_date($d)) . '</time>' : '';
            if ($thumbs) {
                $img = class_exists('TSMedia') ? TSMedia::firstImage($p) : '';
                $pic = $img !== '' ? '<img class="ts-w-sq" src="' . e($img) . '" alt="" width="48" height="48" loading="lazy">'
                    : '<span class="ts-w-sq ts-w-sq-ph" aria-hidden="true">' . e(mb_strtoupper(mb_substr((string) $p['title'], 0, 1))) . '</span>';
                $o .= '<li><a class="ts-w-thumb" href="' . e(ts_url($p['slug'])) . '" tabindex="-1" aria-hidden="true">' . $pic . '</a><div class="ts-w-info">' . $link . $time . '</div></li>';
            } else {
                $o .= '<li>' . $link . $time . '</li>';
            }
        }
        return $o . '</ul>';
    }

    // Small cache for things that are slow to work out
    private static function cached(string $key, int $ttl, callable $fn)
    {
        $c = ts_data_read('wcache');
        if (isset($c[$key]) && ($c[$key]['t'] ?? 0) > time() - $ttl) return $c[$key]['v'];
        $v = $fn();
        $c[$key] = ['t' => time(), 'v' => $v];
        ts_data_write('wcache', $c);
        return $v;
    }

    private static function safeLink(string $u): string
    {
        $u = trim($u);
        if (preg_match('#^https?://[^\s<>"]+$#i', $u)) return $u;
        if (preg_match('#^/(?!/)[^\s<>"]*$#', $u)) return $u;
        return '';
    }

    private static function renderer(string $type): callable
    {
        switch ($type) {
            case 'text': return fn($s) => trim((string) $s['body']) === '' ? '' : '<div class="ts-w-text">' . TSMarkdown::render((string) $s['body'], true, 'plain') . '</div>';
            case 'html': return fn($s) => preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', '', (string) $s['code']);
            case 'about': return function ($s) {
                $name = (string) ($s['name'] ?: (ts_cfg('author') ?: ts_cfg('title')));
                $bio = (string) ($s['bio'] ?: ts_cfg('description'));
                $pic = !empty($s['picture']) ? ts_avatar('ts-w-av', '<span class="ts-w-av">' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>') : '';
                return $pic . '<p class="ts-w-name">' . e($name) . '</p>' . ($bio !== '' ? '<p class="ts-w-bio">' . e($bio) . '</p>' : '');
            };
            case 'newsletter': return function ($s, $c, $w) {
                $id = 'nl-' . $w['id'];
                $o = ($s['intro'] !== '' ? '<p class="ts-w-note">' . e($s['intro']) . '</p>' : '')
                    . '<form class="ts-form" method="post" action="' . e(ts_url('subscribe')) . '" data-ts-ajax data-ts-kind="subscribe">'
                    . '<input type="hidden" name="token" value="' . e(ts_form_token('subscribe')) . '"><input type="hidden" name="source" value="' . e($w['id']) . '">'
                    . '<div class="ts-trap" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>'
                    . '<label class="ts-sr" for="' . e($id) . '">Email address</label>'
                    . '<div class="ts-field"><input id="' . e($id) . '" type="email" name="email" placeholder="you@example.com" required maxlength="120" autocomplete="email">'
                    . '<button type="submit" class="ts-btn">' . e($s['button'] ?: 'Subscribe') . '</button></div>'
                    . '<p class="ts-msg" role="status" aria-live="polite">' . (($_GET['sub'] ?? '') === 'ok' ? 'Thank you, you are on the list.' : '') . '</p></form>';
                if (!empty($s['rss'])) $o .= '<p class="ts-w-note"><a href="' . e(ts_url('feed.xml')) . '">Or follow by RSS</a></p>';
                return $o;
            };
            case 'share': return function ($s, $c) {
                $u = rawurlencode($c['url']); $t = rawurlencode($c['title']);
                $links = [
                    'x' => 'https://x.com/intent/post?url=' . $u . '&text=' . $t,
                    'facebook' => 'https://www.facebook.com/sharer/sharer.php?u=' . $u,
                    'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u,
                    'reddit' => 'https://www.reddit.com/submit?url=' . $u . '&title=' . $t,
                    'whatsapp' => 'https://wa.me/?text=' . $t . '%20' . $u,
                    'telegram' => 'https://t.me/share/url?url=' . $u . '&text=' . $t,
                    'bluesky' => 'https://bsky.app/intent/compose?text=' . $t . '%20' . $u,
                    'email' => 'mailto:?subject=' . $t . '&body=' . $u,
                ];
                $o = '<ul class="ts-pills">';
                foreach ((array) $s['networks'] as $n) {
                    if ($n === 'copy') $o .= '<li><button type="button" class="ts-pill" data-ts-copy="' . e($c['url']) . '">Copy link</button></li>';
                    elseif (isset($links[$n])) $o .= '<li><a class="ts-pill" href="' . e($links[$n]) . '" target="_blank" rel="noopener noreferrer">' . e(self::SHARE[$n]) . '</a></li>';
                }
                return $o . '</ul>';
            };
            case 'follow': return function ($s) {
                $o = '';
                foreach (self::NETWORKS as $k => $label) if (($u = self::safeLink((string) $s[$k])) !== '' && $u[0] !== '/') $o .= '<li><a class="ts-pill" href="' . e($u) . '" rel="me noopener" target="_blank">' . e($label) . '</a></li>';
                if (filter_var((string) $s['email'], FILTER_VALIDATE_EMAIL)) $o .= '<li><a class="ts-pill" href="mailto:' . e($s['email']) . '">Email</a></li>';
                if (!empty($s['rss'])) $o .= '<li><a class="ts-pill" href="' . e(ts_url('feed.xml')) . '">RSS</a></li>';
                return $o === '' ? '' : '<ul class="ts-pills">' . $o . '</ul>';
            };
            case 'search': return fn($s) => '<form class="ts-form ts-search" action="' . e(ts_url('search')) . '" role="search">' . ts_route_field('search')
                . '<label class="ts-sr" for="ts-q">Search</label><div class="ts-field"><input id="ts-q" type="search" name="q" placeholder="' . e($s['placeholder'] ?: 'Search') . '"><button class="ts-btn" type="submit">Go</button></div></form>';
            case 'recent': return fn($s) => ($p = array_slice(self::posts(), 0, (int) $s['count'])) ? self::postList($p, !empty($s['dates']), !empty($s['thumbs'])) : '';
            case 'popular': return function ($s) {
                $n = (int) $s['count']; $days = (int) $s['days'];
                $th = !empty($s['thumbs']);
                if (!TSAnalytics::enabled()) return self::postList(array_slice(self::posts(), 0, $n), false, $th);
                $slugs = self::cached('popular-' . $days, 3600, function () use ($days) {
                    $r = TSAnalytics::report($days)['pages'] ?? [];
                    $o = [];
                    foreach ($r as $path => $hits) { $slug = trim((string) $path, '/'); if ($slug !== '') $o[$slug] = $hits; }
                    return $o;
                });
                $rows = [];
                foreach (self::posts() as $p) if (isset($slugs[$p['slug']])) $rows[] = [$slugs[$p['slug']], $p];
                usort($rows, fn($a, $b) => $b[0] <=> $a[0]);
                $rows = array_map(fn($r) => $r[1], array_slice($rows, 0, $n));
                return self::postList($rows ?: array_slice(self::posts(), 0, $n), false, $th);
            };
            case 'tags': return function ($s) {
                $tags = array_slice($GLOBALS['ts_store']->tags(), 0, (int) $s['count']);
                if (!$tags) return '';
                $o = '<ul class="' . ($s['style'] === 'list' ? 'ts-w-list' : 'ts-pills' . ($s['style'] === 'badges' ? ' ts-badges' : '')) . '">';
                foreach ($tags as $t) $o .= '<li><a class="' . ($s['style'] === 'list' ? '' : 'ts-pill') . '" href="' . e(ts_url('tag/' . mb_strtolower($t['name']))) . '">' . e($t['name']) . (!empty($s['counts']) ? ' <small>' . (int) $t['count'] . '</small>' : '') . '</a></li>';
                return $o . '</ul>';
            };
            case 'related': return function ($s, $c) {
                $post = $c['post'];
                if ($c['kind'] !== 'post' || !$post || empty($post['tags'])) return '';
                $mine = array_map('mb_strtolower', $post['tags']);
                $scored = [];
                foreach (self::posts() as $p) {
                    if ($p['slug'] === $post['slug']) continue;
                    $n = count(array_intersect($mine, array_map('mb_strtolower', $p['tags'] ?? [])));
                    if ($n) $scored[] = [$n, $p];
                }
                usort($scored, fn($a, $b) => $b[0] <=> $a[0] ?: strcmp($b[1]['date'], $a[1]['date']));
                return $scored ? self::postList(array_map(fn($r) => $r[1], array_slice($scored, 0, (int) $s['count'])), false, !empty($s['thumbs'])) : '';
            };
            case 'toc': return function ($s, $c) {
                if ($c['kind'] !== 'post' && $c['kind'] !== 'page') return '';
                $html = (string) ($c['post']['html'] ?? '');
                $max = (int) $s['depth'];
                if (!preg_match_all('#<h([2-4])[^>]*\sid="([^"]+)"[^>]*>(.*?)</h\1>#is', $html, $m, PREG_SET_ORDER)) return '';
                $items = array_values(array_filter($m, fn($x) => (int) $x[1] <= $max));
                if (count($items) < 2) return '';
                $o = '<ol class="ts-toc">';
                foreach ($items as $x) $o .= '<li class="ts-toc-' . (int) $x[1] . '"><a href="#' . e($x[2]) . '">' . e(trim(html_entity_decode(strip_tags($x[3])))) . '</a></li>';
                return $o . '</ol>';
            };
            case 'comments': return function ($s) {
                if (!TSComments::enabled()) return '';
                $titles = array_column($GLOBALS['ts_store']->all(), 'title', 'slug');
                $o = '';
                foreach (TSComments::all() as $cm) {
                    if ($cm['status'] !== 'approved' || !isset($titles[$cm['slug']])) continue;
                    $o .= '<li><strong>' . e($cm['name']) . '</strong> on <a href="' . e(ts_url($cm['slug'])) . '#comment-' . (int) $cm['id'] . '">' . e($titles[$cm['slug']]) . '</a></li>';
                    if (substr_count($o, '<li>') >= (int) $s['count']) break;
                }
                return $o === '' ? '' : '<ul class="ts-w-list">' . $o . '</ul>';
            };
            case 'links': return function ($s) {
                $o = '';
                foreach (array_slice(preg_split('/\n/', (string) $s['items']), 0, 30) as $line) {
                    $parts = array_map('trim', explode('|', $line, 2));
                    if (count($parts) < 2 || $parts[0] === '' || ($u = self::safeLink($parts[1])) === '') continue;
                    $ext = $u[0] !== '/';
                    $o .= '<li><a href="' . e($u) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . e($parts[0]) . '</a></li>';
                }
                return $o === '' ? '' : '<ul class="ts-w-list">' . $o . '</ul>';
            };
            case 'cta': return function ($s) {
                $u = self::safeLink((string) $s['url']);
                if ($u === '') return '';
                return ($s['text'] !== '' ? '<p class="ts-w-note">' . e($s['text']) . '</p>' : '')
                    . '<a class="ts-btn ts-btn-block" href="' . e($u) . '"' . (!empty($s['newtab']) ? ' target="_blank" rel="noopener"' : '') . '>' . e($s['button'] ?: 'Learn more') . '</a>';
            };
            case 'account': return fn($s) => TSMembers::widget(!empty($s['admin']));
            case 'tabs': return function ($s, $c, $w) {
                $posts = self::posts();
                if (!$posts) return '';
                $n = (int) $s['count']; $th = !empty($s['thumbs']);
                $upd = $posts;
                usort($upd, fn($a, $b) => strcmp((string) ($b['updated'] ?: $b['date']), (string) ($a['updated'] ?: $a['date'])));
                $panes = [['r', (string) ($s['first'] ?: 'Recent'), self::postList(array_slice($posts, 0, $n), true, $th)], ['u', (string) ($s['second'] ?: 'Updated'), self::postList(array_slice($upd, 0, $n), true, $th, 'updated')]];
                $o = '<div class="ts-tabs" data-ts-tabs><div class="ts-tablist" role="tablist">';
                foreach ($panes as $i => [$k, $label]) $o .= '<button type="button" role="tab" id="tab-' . e($w['id'] . $k) . '" aria-controls="pane-' . e($w['id'] . $k) . '" aria-selected="' . ($i ? 'false' : 'true') . '"' . ($i ? ' tabindex="-1"' : '') . '>' . e($label) . '</button>';
                $o .= '</div>';
                foreach ($panes as $i => [$k, $label, $html]) $o .= '<div class="ts-tabpane" role="tabpanel" id="pane-' . e($w['id'] . $k) . '" aria-labelledby="tab-' . e($w['id'] . $k) . '"' . ($i ? ' hidden' : '') . '>' . $html . '</div>';
                return $o . '</div>';
            };
            case 'crumbs': return function ($s, $c) {
                $trail = [[(string) ($s['home'] ?: 'Home'), ts_url()]];
                if ($c['kind'] === 'home' && ($GLOBALS['ts_path'] ?? '/') === '/') return '';
                $title = (string) $c['title'];
                if ($c['kind'] === 'post' && !empty($c['post']['tags'][0])) $trail[] = [(string) $c['post']['tags'][0], ts_url('tag/' . mb_strtolower((string) $c['post']['tags'][0]))];
                $o = '<nav class="ts-crumbs" aria-label="Breadcrumb"><ol>';
                foreach ($trail as [$l, $u]) $o .= '<li><a href="' . e($u) . '">' . e($l) . '</a></li>';
                return $o . '<li aria-current="page">' . e($title) . '</li></ol></nav>';
            };
            case 'postinfo': return function ($s, $c) {
                $p = $c['post'];
                if ($c['kind'] !== 'post' || !$p) return '';
                $o = '';
                if (!empty($s['badge'])) $o .= '<div class="ts-datebadge" aria-hidden="true"><b>' . e(date('d', strtotime($p['date']))) . '</b><span>' . e(mb_strtoupper(date('M', strtotime($p['date'])))) . '</span></div>';
                $rows = '';
                if (!empty($s['author']) && ts_cfg('author') !== '') $rows .= '<li>' . ts_avatar('ts-by-av', '') . 'By ' . e(ts_cfg('author')) . '</li>';
                $rows .= '<li><time datetime="' . e(date('c', strtotime($p['date']))) . '">' . e(ts_date($p['date'])) . '</time></li>';
                if (!empty($s['topics']) && !empty($p['tags'])) {
                    $l = [];
                    foreach ($p['tags'] as $t) $l[] = '<a href="' . e(ts_url('tag/' . mb_strtolower($t))) . '">' . e($t) . '</a>';
                    $rows .= '<li>' . implode(', ', $l) . '</li>';
                }
                if (!empty($s['reading']) && isset($p['minutes'])) $rows .= '<li>' . (int) $p['minutes'] . ' min read</li>';
                if (!empty($s['updated']) && !empty($p['updated']) && substr((string) $p['updated'], 0, 10) !== substr((string) $p['date'], 0, 10)) $rows .= '<li>Updated ' . e(ts_date($p['updated'])) . '</li>';
                return '<div class="ts-postinfo">' . $o . '<ul class="ts-info-list">' . $rows . '</ul></div>';
            };
            case 'postnav': return function ($s, $c) {
                $p = $c['post'];
                if ($c['kind'] !== 'post' || !$p) return '';
                $all = self::posts();
                $i = null;
                foreach ($all as $k => $x) if ($x['slug'] === $p['slug']) { $i = $k; break; }
                if ($i === null) return '';
                $newer = $all[$i - 1] ?? null; $older = $all[$i + 1] ?? null;
                if (!$newer && !$older) return '';
                $o = '<div class="ts-postnav">';
                if ($older) $o .= '<a class="ts-pn ts-pn-older" rel="prev" href="' . e(ts_url($older['slug'])) . '"><small>' . e($s['older'] ?: 'Older') . '</small><span>' . e($older['title']) . '</span></a>';
                if ($newer) $o .= '<a class="ts-pn ts-pn-newer" rel="next" href="' . e(ts_url($newer['slug'])) . '"><small>' . e($s['newer'] ?: 'Newer') . '</small><span>' . e($newer['title']) . '</span></a>';
                return $o . '</div>';
            };
            case 'pages': return function ($s) {
                $o = '';
                if (!empty($s['home'])) $o .= '<li><a href="' . e(ts_url()) . '">Home</a></li>';
                if (!empty($s['topics'])) $o .= '<li><a href="' . e(ts_url('tags')) . '">Topics</a></li>';
                $pages = !empty($s['all']) ? ts_nav_items($GLOBALS['ts_store']->published('page'), true) : ($GLOBALS['ts_nav_pages'] ?? []);
                foreach ($pages as $pg) $o .= '<li><a href="' . e(ts_nav_href($pg)) . '"' . ts_nav_attr($pg) . '>' . e($pg['title']) . '</a></li>';
                return $o === '' ? '' : '<ul class="ts-w-list">' . $o . '</ul>';
            };
            case 'brand': return function ($s) {
                $title = (string) ts_cfg('title');
                $logo = ts_logo('ts-logo-link', '');
                $o = $logo !== '' ? $logo : '<a class="ts-brandname" href="' . e(ts_url()) . '"><span class="ts-brandmark" aria-hidden="true">' . e(mb_strtoupper(mb_substr($title, 0, 1))) . '</span>' . e($title) . '</a>';
                $d = (string) (ts_cfg('description') ?: ts_cfg('tagline'));
                if (!empty($s['description']) && $d !== '') $o .= '<p class="ts-w-bio">' . e($d) . '</p>';
                if (!empty($s['copyright'])) $o .= '<p class="ts-w-note">&copy; ' . date('Y') . ' ' . e((string) (ts_cfg('author') ?: $title)) . (ts_cfg('footer') ? ' · ' . e((string) ts_cfg('footer')) : '') . '</p>';
                return $o;
            };
            case 'theme': return function ($s) {
                if (!ts_theme_manifest()['darkmode']) return '';
                return '<button type="button" class="ts-btn ts-btn-quiet" data-theme-toggle aria-label="Toggle dark mode">' . e($s['label'] ?: 'Dark mode') . '</button>';
            };
            case 'notice': return function ($s) {
                $t = trim((string) $s['text']);
                if ($t === '') return '';
                return '<div class="ts-notice ts-notice-' . e($s['kind']) . '" role="note">' . nl2br(e($t)) . '</div>';
            };
        }
        return fn() => '';
    }

    // Widgets in the site area, with what each needs from the page
    public static function site(): array
    {
        $out = [];
        foreach (self::load()['areas'][self::SITE] ?? [] as $w) {
            $s = self::settings($w);
            if ($w['type'] === 'ga' && preg_match('/^G-[A-Z0-9]{4,16}$/', (string) $s['id'])) {
                if (!empty($s['dnt']) && ($_SERVER['HTTP_DNT'] ?? '') === '1') continue;
                if (!empty($s['skip_admin']) && !empty($GLOBALS['ts_admin']) ) continue;
                $out[] = ['type' => 'ga', 's' => $s];
            }
        }
        return $out;
    }

    // Google Analytics needs its own script address and the right to report back. Only added when a tag is set.
    public static function ga(): ?array
    {
        foreach (self::load()['areas'][self::SITE] ?? [] as $w) {
            if ($w['type'] === 'ga') { $s = self::settings($w); if (preg_match('/^G-[A-Z0-9]{4,16}$/', (string) $s['id'])) return $s; }
        }
        return null;
    }

    // Tags added to the end of <head> on every page
    public static function head(): string
    {
        $h = '';
        foreach (self::site() as $w) {
            if ($w['type'] === 'ga') {
                $h .= '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($w['s']['id']) . '"></script>'
                    . '<script src="' . e(ts_url('ts-ga.js')) . '"></script>' . "\n";
            }
        }
        return $h;
    }

    // Markup added at the end of <body> by site widgets that draw something (the reading progress bar)
    public static function body(): string
    {
        $o = '';
        $ctx = self::context();
        foreach (self::load()['areas'][self::SITE] ?? [] as $w) {
            if ($w['type'] === 'progress' && $ctx['kind'] === 'post') {
                $s = self::settings($w);
                $GLOBALS['ts_need_css'] = true; $GLOBALS['ts_need_js'] = true;
                $o .= '<div class="ts-progress ts-progress-' . ($s['where'] === 'bottom' ? 'bottom' : 'top') . '" role="progressbar" aria-label="Reading progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="ts-progress-bar"></div></div>' . "\n";
            }
        }
        return $o;
    }

    // The script behind /ts-ga.js: the part of the Google tag that would otherwise be inline
    public static function gaScript(): string
    {
        $s = self::ga();
        if (!$s) return '';
        $cfg = !empty($s['anonymize']) ? ",{anonymize_ip:true}" : '';
        return "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . json_encode($s['id']) . $cfg . ");\n";
    }
}

// For themes: the widgets placed in an area. Prints nothing when there are none.
function ts_widgets(string $area): string { return TSWidgets::area($area); }

function ts_widget_inline(string $type, array $settings = [], string $title = ''): string { return TSWidgets::inline($type, $settings, $title); }
