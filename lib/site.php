<?php
defined('TS_ROOT') or exit;
// Site extras shared by the public pages and the admin:
//   theme manifests (what a theme supports), identity pictures (avatar and logo),
//   custom links (short addresses that redirect, which can also sit in the menu),
//   and a few small helpers for public forms (signed tokens, rate limits, image saving).

// Small helpers for public forms

// A secret that stays on this server, created on first use
function ts_secret(string $name): string
{
    $key = $name . '_secret';
    $s = (string) (ts_data_read('state')[$key] ?? '');
    if ($s === '') { $s = bin2hex(random_bytes(16)); ts_state_set([$key => $s]); }
    return $s;
}

// A form token that proves a form was loaded from this site recently. It changes once an hour and needs no cookie,
// so pages stay cacheable and visitors who just read never receive one.
function ts_form_token(string $purpose): string
{
    return hash_hmac('sha256', $purpose . '|' . intdiv(time(), 3600), ts_secret('form'));
}

function ts_form_token_ok(string $purpose, string $t): bool
{
    for ($i = 0; $i <= 24; $i++) {
        if (hash_equals(hash_hmac('sha256', $purpose . '|' . (intdiv(time(), 3600) - $i), ts_secret('form')), $t)) return true;
    }
    return false;
}

// Allows $max tries per $window seconds for the visitor's address. Only a short hash of the address is kept.
function ts_rate(string $bucket, int $max, int $window): bool
{
    $who = substr(hash_hmac('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '0'), ts_secret('form')), 0, 12);
    $all = ts_data_read('rate');
    $now = time();
    foreach ($all as $k => $row) if (($row['t'] ?? 0) < $now - 86400) unset($all[$k]);
    $key = $bucket . ':' . $who;
    $row = $all[$key] ?? ['n' => 0, 't' => $now];
    if ($now - $row['t'] > $window) $row = ['n' => 0, 't' => $now];
    $row['n']++;
    $all[$key] = $row;
    ts_data_write('rate', $all);
    return $row['n'] <= $max;
}

// Theme manifests
//
// A theme may ship theme.json next to layout.php:
//   { "avatar": "Shown in the page intro", "logo": "Replaces the name in the header",
//     "areas": { "sidebar": "Sidebar", "footer": "Footer" } }
// avatar and logo are either false or a short note on where the picture appears. areas lists the places
// where widgets can be added. A theme without the file supports none of these.

function ts_theme_manifest(?string $theme = null): array
{
    static $cache = [];
    $theme = basename($theme ?? (string) ts_cfg('theme'));
    if (isset($cache[$theme])) return $cache[$theme];
    $f = TS_ROOT . '/theme/' . $theme . '/theme.json';
    $m = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $m = is_array($m) ? $m : [];
    $areas = [];
    foreach ((array) ($m['areas'] ?? []) as $k => $label) {
        if (is_string($k) && preg_match('/^[a-z][a-z0-9-]{0,23}$/', $k)) $areas[$k] = (string) $label;
    }
    return $cache[$theme] = [
        'name' => $theme,
        'avatar' => !empty($m['avatar']) ? (is_string($m['avatar']) ? $m['avatar'] : 'Shown on your pages') : '',
        'logo' => !empty($m['logo']) ? (is_string($m['logo']) ? $m['logo'] : 'Shown in the header') : '',
        'areas' => $areas,
        'darkmode' => !empty($m['darkmode']),
        'banner' => !empty($m['banner']) ? (is_string($m['banner']) ? $m['banner'] : 'Shown behind the page titles') : '',
        'options' => ts_theme_option_defs($m['options'] ?? []),
    ];
}

// Choices a theme offers under Appearance, declared in theme.json:
//   "options": { "layout": { "label": "Page layout", "default": "right", "choices": { "right": "Sidebar on the right", ... } } }
function ts_theme_option_defs($raw): array
{
    $out = [];
    foreach ((array) $raw as $k => $o) {
        if (!is_string($k) || !preg_match('/^[a-z][a-z0-9_]{0,23}$/', $k) || !is_array($o)) continue;
        $ch = [];
        foreach ((array) ($o['choices'] ?? []) as $v => $label) if ((is_string($v) || is_int($v)) && is_string($label)) $ch[(string) $v] = $label;
        if (count($ch) < 2) continue;
        $d = (string) ($o['default'] ?? '');
        $out[$k] = ['label' => (string) ($o['label'] ?? $k), 'desc' => (string) ($o['desc'] ?? ''), 'choices' => $ch, 'default' => isset($ch[$d]) ? $d : (string) array_key_first($ch)];
    }
    return $out;
}

// The visitor-facing value of one theme option: what the admin chose, or the theme's default
function ts_theme_option(string $key): string
{
    $defs = ts_theme_manifest()['options'];
    if (!isset($defs[$key])) return '';
    $v = (string) ((ts_cfg('theme_options')[ts_cfg('theme')][$key] ?? ''));
    return isset($defs[$key]['choices'][$v]) ? $v : $defs[$key]['default'];
}

// Saves the admin's choices for the current theme. Unknown keys and values are dropped.
function ts_theme_options_set(array $in): bool
{
    $defs = ts_theme_manifest()['options'];
    $all = (array) ts_cfg('theme_options', []);
    $t = (string) ts_cfg('theme');
    $new = [];
    foreach ($defs as $k => $d) {
        $v = (string) ($in[$k] ?? '');
        $new[$k] = isset($d['choices'][$v]) ? $v : $d['default'];
    }
    $all[$t] = $new;
    $settings = ts_data_read('settings');
    $settings['theme_options'] = $all;
    if (!ts_data_write('settings', $settings)) return false;
    $GLOBALS['ts_cfg']['theme_options'] = $all;
    return true;
}

function ts_theme_supports(string $feature): bool
{
    $m = ts_theme_manifest();
    return $feature === 'widgets' ? $m['areas'] !== [] : !empty($m[$feature]);
}

// Identity pictures

const TS_IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

// Saves an uploaded picture under uploads/<dir>/, resized with GD when the server has it.
// $mode: "square" crops to a square of $max pixels, "fit" shrinks to fit inside $max by $maxH.
// Returns [path relative to the blog folder, ''] or ['', message].
function ts_image_save(array $f, string $dir, string $prefix, string $mode = 'square', int $max = 512, int $maxH = 0): array
{
    $limit = ts_upload_limit();
    $mb = rtrim(rtrim(number_format($limit / 1048576, 1), '0'), '.');
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK) return ['', "That picture is too big for this server. The most it accepts is {$mb} MB."];
    if ($f['size'] > $limit) return ['', "That picture is too big. The most this server accepts is {$mb} MB."];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !isset(TS_IMAGE_TYPES[$info[2]])) return ['', 'Please use a JPG, PNG, GIF or WebP picture.'];
    $ext = TS_IMAGE_TYPES[$info[2]];
    $abs = ts_cfg('paths')['uploads'] . '/' . $dir;
    if (!is_dir($abs) && !@mkdir($abs, 0775, true)) return ['', 'The blog cannot save pictures because the “uploads” folder is not writable.'];
    $name = $prefix . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $abs . '/' . $name;
    $done = false;
    if ($info[2] !== IMAGETYPE_GIF && function_exists('imagecreatefromstring') && function_exists('imagecreatetruecolor')) {
        $src = @imagecreatefromstring((string) @file_get_contents($f['tmp_name']));
        if ($src) {
            [$w, $h] = [imagesx($src), imagesy($src)];
            if ($mode === 'square') {
                $side = min($w, $h);
                $out = min($max, $side);
                $dst = imagecreatetruecolor($out, $out);
                $sx = (int) (($w - $side) / 2); $sy = (int) (($h - $side) / 2);
                $dw = $dh = $out; $cw = $ch = $side;
            } else {
                $s = min(1, $max / $w, ($maxH ?: $max) / $h);
                $dw = max(1, (int) round($w * $s)); $dh = max(1, (int) round($h * $s));
                $dst = imagecreatetruecolor($dw, $dh);
                $sx = $sy = 0; $cw = $w; $ch = $h;
            }
            if ($ext !== 'jpg') {
                imagealphablending($dst, false); imagesavealpha($dst, true);
                imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            }
            imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $dw, $dh, $cw, $ch);
            $done = $ext === 'png' ? @imagepng($dst, $dest, 6) : ($ext === 'webp' && function_exists('imagewebp') ? @imagewebp($dst, $dest, 88) : @imagejpeg($dst, $dest, 88));
            if (!$done && $ext === 'webp') { $name = preg_replace('/\.webp$/', '.jpg', $name); $dest = $abs . '/' . $name; $done = @imagejpeg($dst, $dest, 88); }
            imagedestroy($src); imagedestroy($dst);
        }
    }
    if (!$done && !@move_uploaded_file($f['tmp_name'], $dest)) {
        // The test harness and some hosts upload through other means, so fall back to a plain copy
        if (!is_uploaded_file($f['tmp_name']) && @copy($f['tmp_name'], $dest)) $done = true; else return ['', 'Could not save the picture.'];
    }
    @chmod($dest, 0644);
    return ['uploads/' . $dir . '/' . $name, ''];
}

// Removes a picture this blog saved under uploads/ (never anything else)
function ts_image_forget(string $rel): void
{
    if ($rel === '' || strpos($rel, 'uploads/') !== 0 || strpos($rel, '..') !== false) return;
    $abs = TS_ROOT . '/' . $rel;
    if (is_file($abs)) @unlink($abs);
}

function ts_identity_url(string $kind): string
{
    $v = (string) ts_cfg($kind, '');
    return $v !== '' && is_file(TS_ROOT . '/' . $v) ? ts_file_v($v) : '';
}
function ts_avatar_url(): string { return ts_identity_url('avatar'); }
function ts_logo_url(): string { return ts_identity_url('logo'); }
function ts_banner_url(): string { return ts_identity_url('banner'); }

// Sets or clears the avatar or logo. $file is an upload, or null to remove. Returns [url, error].
function ts_identity_set(string $kind, ?array $file): array
{
    if (!in_array($kind, ['avatar', 'logo', 'banner'], true)) return ['', 'Unknown picture.'];
    $old = (string) ts_cfg($kind, '');
    $new = '';
    if ($file !== null) {
        if ($kind === 'avatar') [$new, $err] = ts_image_save($file, 'site', 'avatar', 'square', 512);
        elseif ($kind === 'banner') [$new, $err] = ts_image_save($file, 'site', 'banner', 'fit', 2000, 1000);
        else [$new, $err] = ts_image_save($file, 'site', 'logo', 'fit', 800, 240);
        if ($err !== '') return ['', $err];
    }
    $settings = ts_data_read('settings');
    $settings[$kind] = $new;
    if (!ts_data_write('settings', $settings)) return ['', 'The blog could not save the picture because the “data” folder is not writable.'];
    $GLOBALS['ts_cfg'][$kind] = $new;
    if ($old !== '' && $old !== $new) ts_image_forget($old);
    return [$new !== '' ? ts_identity_url($kind) : '', ''];
}

// The author's picture for themes: a span with the theme's own class holding the picture, or $fallback (the theme's
// initial) when none is set. The span keeps the theme's size and shape.
function ts_avatar(string $class, string $fallback): string
{
    $u = ts_avatar_url();
    if ($u === '') return $fallback;
    $GLOBALS['ts_need_css'] = true;
    return '<span class="' . e($class) . ' ts-has-pic"><img class="ts-pic" src="' . e($u) . '" alt="' . e((string) (ts_cfg('author') ?: ts_cfg('title'))) . '" loading="eager"></span>';
}

// The site logo for themes: an image link to the home page, or $fallback (the theme's mark and name) when none is set
function ts_logo(string $class, string $fallback): string
{
    $u = ts_logo_url();
    if ($u === '') return $fallback;
    $GLOBALS['ts_need_css'] = true;
    return '<a class="' . e($class) . ' ts-has-logo" href="' . e(ts_url()) . '"><img class="ts-logo" src="' . e($u) . '" alt="' . e((string) ts_cfg('title')) . '"></a>';
}

// Custom links
//
// A link is a short address on this blog (like /docs) that sends the visitor somewhere else: another page of the
// blog, another address on the same server, or another website. It can also appear in the menu.

const TS_LINK_KINDS = ['post' => 'A post or page on this blog', 'home' => 'The home page', 'tag' => 'A topic', 'path' => 'Another address on this server', 'url' => 'Another website'];

function ts_links(): array
{
    return array_values(array_filter((array) (ts_data_read('links')['items'] ?? []), 'is_array'));
}

function ts_links_save(array $items): bool
{
    return ts_data_write('links', ['items' => array_values($items)]);
}

function ts_link_find(string $path): ?array
{
    $p = trim($path, '/');
    if ($p === '') return null;
    foreach (ts_links() as $l) if (($l['slug'] ?? '') === $p) return $l;
    return null;
}

function ts_link_href(array $l): string
{
    $v = (string) ($l['value'] ?? '');
    switch ($l['kind'] ?? '') {
        case 'home': return ts_url();
        case 'post': return ts_url($v);
        case 'tag':  return ts_url('tag/' . mb_strtolower($v));
        case 'path': return $v;
        case 'url':  return $v;
    }
    return ts_url();
}

// Checks one link from the admin. Returns [clean link, errors].
function ts_link_clean(array $in, ?string $oldSlug, TSStore $store): array
{
    $err = [];
    $title = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($in['title'] ?? ''))));
    if ($title === '' || mb_strlen($title) > 60) $err[] = 'Give the link a name of up to 60 characters.';
    $kind = (string) ($in['kind'] ?? 'url');
    if (!isset(TS_LINK_KINDS[$kind])) { $kind = 'url'; $err[] = 'Choose where the link goes.'; }
    $value = trim((string) ($in['value'] ?? ''));
    if ($kind === 'home') $value = '';
    elseif ($kind === 'post') { if ($value === '' || !$store->get($value)) $err[] = 'Choose a post or page that exists.'; }
    elseif ($kind === 'tag') { $value = mb_substr(trim($value), 0, 60); if ($value === '') $err[] = 'Choose a topic.'; }
    elseif ($kind === 'path') {
        if (!preg_match('#^/(?!/)[^\s<>"\\\\]*$#', $value)) $err[] = 'An address on this server starts with a slash, like /shop/ or /files/menu.pdf.';
    } else {
        if (!preg_match('#^https?://[^\s<>"\\\\/]+(/[^\s<>"\\\\]*)?$#i', $value)) $err[] = 'A website address must start with http:// or https://.';
    }
    $slug = trim((string) ($in['slug'] ?? ''));
    $slug = $slug === '' ? TSStore::slugify($title) : strtolower(trim(preg_replace('#[^A-Za-z0-9/]+#', '-', $slug), '-/'));
    $slug = preg_replace('#-?/-?#', '/', $slug);
    if ($slug === '' || strlen($slug) > 80 || !preg_match('#^[a-z0-9]+(?:[-/][a-z0-9]+)*$#', $slug)) $err[] = 'The short address may only use letters, numbers, dashes and slashes.';
    else {
        $first = explode('/', $slug)[0];
        if (in_array($first, TSStore::RESERVED, true)) $err[] = "The short address “{$slug}” is reserved. Choose another.";
        elseif ($slug !== $oldSlug && ($store->get($slug) || ts_link_find($slug))) $err[] = "The address “{$slug}” is already used by a post, page or link.";
        elseif ($kind === 'post' && $value === $slug) $err[] = 'A link cannot point to itself.';
    }
    $link = [
        'id' => (string) ($in['id'] ?? '') !== '' ? preg_replace('/[^a-z0-9]/', '', (string) $in['id']) : bin2hex(random_bytes(4)),
        'title' => $title, 'slug' => $slug, 'kind' => $kind, 'value' => $value,
        'code' => (int) ($in['code'] ?? 302) === 301 ? 301 : 302,
        'nav' => !empty($in['nav']), 'blank' => !empty($in['blank']),
    ];
    return [$link, $err];
}

// Pages for the menu: the published pages, then the links marked for the menu. Themes read slug and title,
// and use ts_nav_href() and ts_nav_attr() so a link goes straight to its destination.
function ts_nav_items(array $pages, bool $all = false): array
{
    foreach (ts_links() as $l) {
        if (empty($l['nav']) && !$all) continue;
        $pages[] = ['slug' => $l['slug'], 'title' => $l['title'], 'type' => 'link', 'link' => true, 'href' => ts_link_href($l), 'blank' => !empty($l['blank'])];
    }
    return $pages;
}

function ts_nav_href(array $pg): string { return (string) ($pg['href'] ?? ts_url($pg['slug'])); }
function ts_nav_attr(array $pg): string { return !empty($pg['blank']) ? ' target="_blank" rel="noopener"' : ''; }

// Read, change and write one private data file under a lock, so two visitors acting at once do not lose each other's change.
// $fn receives the data by reference and may return a value, which is returned from here.
function ts_data_update(string $name, callable $fn)
{
    $lock = @fopen(ts_data_dir() . '/' . $name . '.lock', 'c');
    if ($lock) @flock($lock, LOCK_EX);
    $d = ts_data_read($name);
    $result = $fn($d);
    $ok = ts_data_write($name, $d);
    if ($lock) { @flock($lock, LOCK_UN); fclose($lock); }
    if (!$ok) throw new RuntimeException('The blog could not save because the “data” folder is not writable.');
    return $result;
}


// The author's box for the end of a post: picture (or initial), name and a short line. Themes print it once below an
// article. It returns nothing on pages and when there is no author name.
function ts_author_box(): string
{
    if (($GLOBALS['ts_ctx']['kind'] ?? '') !== 'post') return '';
    $name = (string) ts_cfg('author');
    if ($name === '') return '';
    $bio = (string) ts_cfg('description');
    $GLOBALS['ts_need_css'] = true;
    $pic = ts_avatar('ts-au-pic', '<span class="ts-au-pic" aria-hidden="true">' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span>');
    return '<aside class="ts-author" aria-label="About the author">' . $pic
        . '<div class="ts-au-text"><p class="ts-au-label">Written by</p><p class="ts-au-name">' . e($name) . '</p>'
        . ($bio !== '' ? '<p class="ts-au-bio">' . e($bio) . '</p>' : '') . '</div></aside>';
}
