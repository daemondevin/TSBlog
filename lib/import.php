<?php
defined('TS_ROOT') or exit;
// Import from other blogs.
//
// How it works, in three steps so that even a big blog fits a small web host:
//   1. upload   The file is read once and every post is written, one per line, to a private file in data/. Nothing is
//               added to the blog yet. The screen shows what was found.
//   2. start    The person picks the options (drafts, pages, comments, pictures, what to do when a post already exists).
//   3. run      The browser asks for the next batch again and again. Each batch converts the HTML of a few posts to
//               Markdown, optionally downloads their pictures, and saves them through the normal store, so every post
//               is checked exactly like a post written in the editor.
//
// Supported: WordPress (WXR export), Blogger (backup XML or Google Takeout), Ghost (JSON), Medium (zip), RSS and Atom
// files, and folders of Markdown files with front matter (Jekyll, Hugo, Hexo and so on), plain or zipped.

require_once __DIR__ . '/html2md.php';

// Fills {name} placeholders in a message. The importer has no translation layer, so it does this itself.
function ts_import_fmt(string $message, array $replace = []): string {
    foreach ($replace as $k => $v) $message = str_replace('{' . $k . '}', (string) $v, $message);
    return $message;
}

final class TSImportException extends RuntimeException {
    public function __construct(string $message, array $replace = []) {
        parent::__construct(ts_import_fmt($message, $replace));
    }
}

// Collects what the parsers find: writes one record per line and keeps a small row for each in memory
final class TSImportSink {
    public array $rows = [];
    public array $sample = [];
    public array $counts = ['posts' => 0, 'pages' => 0, 'drafts' => 0, 'comments' => 0, 'images' => 0, 'rawhtml' => 0];
    public array $skipped = [];
    public array $warnings = [];
    public array $hosts = [];
    /** @var resource|null */
    private $fh;
    private array $slugs = [];

    public function __construct(string $file) {
        $this->fh = @fopen($file, 'wb');
        if (!$this->fh) throw new TSImportException('The blog cannot save here because the “data” folder is not writable. Set its permissions to 755 (or 775/777).');
        fwrite($this->fh, TS_GUARD);
    }

    public function add(array $r): void {
        $type = ($r['type'] ?? 'post') === 'page' ? 'page' : 'post';
        $status = ($r['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
        $title = trim((string) ($r['title'] ?? ''));
        $slug = TSImport::slugFor((string) ($r['slug'] ?? ''), $title);
        $base = $slug;
        $k = 2;
        while (isset($this->slugs[$slug])) $slug = substr($base, 0, 74) . '-' . $k++;
        $this->slugs[$slug] = true;

        $comments = array_values((array) ($r['comments'] ?? []));
        $rec = [
            'type' => $type,
            'status' => $status,
            'title' => $title,
            'slug' => $slug,
            'date' => (string) ($r['date'] ?? ''),
            'updated' => (string) ($r['updated'] ?? ''),
            'tags' => array_values((array) ($r['tags'] ?? [])),
            'excerpt' => (string) ($r['excerpt'] ?? ''),
            'description' => (string) ($r['description'] ?? ''),
            'image' => (string) ($r['image'] ?? ''),
            'url' => (string) ($r['url'] ?? ''),
            'comments' => $comments,
        ];
        if (isset($r['md'])) $rec['md'] = (string) $r['md'];
        else $rec['html'] = (string) ($r['html'] ?? '');

        $offset = ftell($this->fh);
        fwrite($this->fh, json_encode($rec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        $this->rows[] = [$offset, $type === 'page' ? 'g' : 'p', $status === 'draft' ? 'd' : 'p', $slug, TSImport::urlKey($rec['url']), count($comments)];

        $this->counts[$type === 'page' ? 'pages' : 'posts']++;
        if ($status === 'draft') $this->counts['drafts']++;
        $this->counts['comments'] += count($comments);
        $body = $rec['html'] ?? $rec['md'] ?? '';
        $this->counts['images'] += substr_count(strtolower($body), '<img') + substr_count($body, '](');
        if (isset($rec['md']) && preg_match('/<(?:div|iframe|table|img|figure|span|center|video|p)\b/i', $rec['md'])) $this->counts['rawhtml']++;
        if (count($this->sample) < 8) $this->sample[] = [$title !== '' ? $title : $slug, $rec['date'], $type, $status];
        if ($h = TSImport::hostOf($rec['url'])) $this->hosts[$h] = ($this->hosts[$h] ?? 0) + 1;
    }

    public function skip(string $what): void {
        $this->skipped[$what] = ($this->skipped[$what] ?? 0) + 1;
    }

    public function warn(string $message, array $replace = []): void {
        $message = ts_import_fmt($message, $replace);
        if (count($this->warnings) < 12 && !in_array($message, $this->warnings, true)) $this->warnings[] = $message;
    }

    public function close(): void {
        if ($this->fh) fclose($this->fh);
        $this->fh = null;
    }
}

final class TSImport {
    public const MAX_IMAGE = 8388608;
    public const FORMATS = [
        'wordpress' => 'WordPress export',
        'blogger' => 'Blogger backup',
        'atom' => 'Atom feed',
        'rss' => 'RSS feed',
        'ghost' => 'Ghost export',
        'markdown' => 'Markdown files',
        'medium' => 'Medium export',
    ];
    // Where pictures usually live for each source, besides the blog's own address
    private const CDN = [
        'wordpress' => ['wp.com', 'wordpress.com'],
        'blogger' => ['blogspot.com', 'googleusercontent.com', 'ggpht.com', 'blogger.com'],
        'medium' => ['medium.com'],
    ];

    // Only for automated tests: allows addresses on this machine
    public static bool $allowLocal = false;

    // Small helpers

    public static function hostOf(string $url): string {
        $h = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
        return preg_replace('/^www\./', '', $h) ?? $h;
    }

    // host + path of an address, in lower case without www, trailing slash, query or fragment. Used to match links to posts.
    public static function urlKey(string $url): string {
        $p = @parse_url(trim($url));
        if (!$p) return '';
        $path = strtolower(rtrim(rawurldecode((string) ($p['path'] ?? '')), '/'));
        if ($path === '') return '';
        $host = isset($p['host']) ? (preg_replace('/^www\./', '', strtolower($p['host'])) ?? '') : '';
        return $host . $path;
    }

    public static function slugFor(string $slug, string $title): string {
        $s = TSStore::slugify(rawurldecode($slug));
        if ($s === '') $s = TSStore::slugify($title);
        if ($s === '') $s = 'post';
        if (in_array($s, TSStore::RESERVED, true)) $s .= '-post';
        return $s;
    }

    private static function slugFromUrl(string $url): string {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') return '';
        $last = basename($path);
        return preg_replace('/\.(?:html?|php|aspx?)$/i', '', $last) ?? $last;
    }

    private static function dt(string $s): string {
        $s = trim($s);
        if ($s === '' || strpos($s, '0000-00-00') === 0) return '';
        $t = strtotime($s);
        return $t ? date('Y-m-d H:i', $t) : '';
    }

    public static function mb(int $bytes): string {
        return rtrim(rtrim(number_format($bytes / 1048576, 1), '0'), '.');
    }

    // The largest file this server accepts, in bytes
    public static function uploadLimit(): int {
        $n = static function ($v) {
            $v = trim((string) $v);
            $u = strtolower(substr($v, -1));
            $x = (float) $v;
            return (int) ($u === 'g' ? $x * 1073741824 : ($u === 'm' ? $x * 1048576 : ($u === 'k' ? $x * 1024 : $x)));
        };
        $a = $n(ini_get('upload_max_filesize')) ?: PHP_INT_MAX;
        $b = $n(ini_get('post_max_size')) ?: PHP_INT_MAX;
        return max(1048576, min($a, $b));
    }

    // Can this server download pictures from the old blog?
    public static function canFetch(): bool {
        return function_exists('curl_init') || (bool) ini_get('allow_url_fopen');
    }

    // Files of one import

    private static function id(string $id): string {
        if (!preg_match('/^[a-f0-9]{16}$/', $id)) throw new TSImportException('That import is no longer available. Please upload the file again.');
        return $id;
    }

    private static function f(string $id, string $kind = ''): string {
        return ts_data_dir() . '/import-' . $id . ($kind !== '' ? '-' . $kind : '') . '.php';
    }

    private static function meta(string $id): array {
        $m = ts_data_read('import-' . self::id($id) . '-meta');
        if (!$m) throw new TSImportException('That import is no longer available. Please upload the file again.');
        return $m;
    }

    public static function purge(string $id): void {
        self::id($id);
        foreach (['', '-meta', '-run', '-log'] as $k) @unlink(ts_data_dir() . '/import-' . $id . $k . '.php');
        @unlink(ts_data_dir() . '/import-' . $id . '.lock');
        self::rmdir(ts_data_dir() . '/import-' . $id . '-files');
    }

    private static function rmdir(string $dir): void {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) ?: [] as $n) {
            if ($n === '.' || $n === '..') continue;
            is_dir($dir . '/' . $n) ? self::rmdir($dir . '/' . $n) : @unlink($dir . '/' . $n);
        }
        @rmdir($dir);
    }

    // Forgets imports that were left behind for more than two days
    private static function sweep(): void {
        foreach (glob(ts_data_dir() . '/import-*') ?: [] as $f) {
            if (@filemtime($f) < time() - 172800) is_dir($f) ? self::rmdir($f) : @unlink($f);
        }
    }

    // Step 1: read the file

    public static function upload(?array $f): array {
        $limit = self::uploadLimit();
        $err = is_array($f) ? (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (is_array($f) && ($f['size'] ?? 0) > $limit)) {
            throw new TSImportException('That file is bigger than this server accepts ({max} MB). Put it in a zip file first (these files shrink a lot), or ask your host to raise “upload_max_filesize”.', ['max' => self::mb($limit)]);
        }
        if ($err === UPLOAD_ERR_NO_FILE) throw new TSImportException('Choose a file to import first.');
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) throw new TSImportException('The file could not be uploaded. Please try again.');
        return self::ingest((string) $f['tmp_name'], (string) ($f['name'] ?? 'import'));
    }

    public static function ingest(string $path, string $name): array {
        @set_time_limit(300);
        self::sweep();
        $id = bin2hex(random_bytes(8));
        $sink = new TSImportSink(self::f($id));
        try {
            $info = self::route($path, $name, $sink, $id);
            $sink->close();
            if (!$sink->rows) throw new TSImportException('No posts or pages were found in that file.');
        } catch (Throwable $e) {
            $sink->close();
            self::purge($id);
            throw $e;
        }

        if ($sink->counts['rawhtml'] > 0) {
            $sink->warn('{count} files contain raw HTML. It is kept, but it only shows if you turn on “Allow HTML inside posts” (Settings → Advanced options).', ['count' => $sink->counts['rawhtml']]);
        }
        $site = $info['site'] + ['title' => '', 'url' => '', 'hosts' => []];
        arsort($sink->hosts);
        if ($site['url'] === '' && $sink->hosts) {
            $top = (string) array_key_first($sink->hosts);
            $site['url'] = 'https://' . $top;
        }
        $hosts = array_merge((array) $site['hosts'], array_keys(array_slice($sink->hosts, 0, 3, true)), self::CDN[$info['format']] ?? []);
        $site['hosts'] = array_values(array_unique(array_filter(array_map(fn($h) => preg_replace('/^www\./', '', strtolower((string) $h)), $hosts))));

        $meta = [
            'created' => time(),
            'file' => mb_substr($name, 0, 120),
            'format' => $info['format'],
            'autop' => !empty($info['autop']),
            'site' => $site,
            'rows' => $sink->rows,
            'counts' => $sink->counts,
            'skipped' => $sink->skipped,
            'warnings' => $sink->warnings,
            'sample' => $sink->sample,
            'zipimages' => $info['zipimages'] ?? [],
            'options' => null,
        ];
        if (!ts_data_write('import-' . $id . '-meta', $meta)) {
            self::purge($id);
            throw new TSImportException('The blog cannot save here because the “data” folder is not writable. Set its permissions to 755 (or 775/777).');
        }
        return self::summary($id, $meta);
    }

    private static function summary(string $id, array $m): array {
        $skipped = [];
        foreach ($m['skipped'] as $what => $n) $skipped[] = ['what' => (string) $what, 'n' => (int) $n];
        return [
            'ok' => true,
            'job' => $id,
            'format' => self::FORMATS[$m['format']] ?? 'Blog export',
            'kind' => $m['format'],
            'file' => $m['file'],
            'site' => $m['site']['title'] ?? '',
            'counts' => $m['counts'],
            'skipped' => $skipped,
            'warnings' => array_values(array_map(fn($w) => is_array($w) ? ts_import_fmt((string) $w[0], (array) ($w[1] ?? [])) : (string) $w, (array) ($m['warnings'] ?? []))),
            'sample' => $m['sample'],
            'fetch' => self::canFetch(),
            'hosts' => array_slice((array) ($m['site']['hosts'] ?? []), 0, 4),
        ];
    }

    // What kind of file is this? Looks at the start of it.
    private static function sniff(string $head, string $ext): string {
        $h = ltrim($head, "\xEF\xBB\xBF \t\r\n");
        $l = strtolower(substr($h, 0, 16384));
        if ($h !== '' && $h[0] === '<') {
            if (strpos($l, '<rss') !== false && (strpos($l, 'xmlns:wp=') !== false || strpos($l, 'wxr_version') !== false)) return 'wordpress';
            if (strpos($l, '<feed') !== false) return strpos($l, 'blogger.com') !== false || strpos($l, 'schemas.google.com/blogger') !== false ? 'blogger' : 'atom';
            if (strpos($l, '<rss') !== false || strpos($l, '<rdf:rdf') !== false) return 'rss';
            if (strpos($l, 'e-content') !== false || strpos($l, 'p-name') !== false) return 'medium';
            return '';
        }
        if ($h !== '' && $h[0] === '{' && (strpos($l, '"db"') !== false || strpos($l, '"posts"') !== false)) return 'ghost';
        if (in_array($ext, ['md', 'markdown', 'mdown', 'txt'], true) || strncmp($h, '---', 3) === 0 || strncmp($h, '+++', 3) === 0) return 'markdown';
        return '';
    }

    private static function route(string $path, string $name, TSImportSink $sink, string $id): array {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $head = (string) @file_get_contents($path, false, null, 0, 16384);
        if ($ext === 'zip' || strncmp($head, "PK\x03\x04", 4) === 0) return self::fromZip($path, $sink, $id);
        switch (self::sniff($head, $ext)) {
            case 'wordpress':
                return self::wordpress($path, $sink);
            case 'blogger':
                return self::atom($path, $sink, true);
            case 'atom':
                return self::atom($path, $sink, false);
            case 'rss':
                return self::rss($path, $sink);
            case 'ghost':
                return self::ghost((string) file_get_contents($path), $sink);
            case 'markdown':
                self::markdownDoc((string) file_get_contents($path), $name, $sink, false);
                return ['format' => 'markdown', 'site' => []];
            case 'medium':
                self::mediumDoc((string) file_get_contents($path), $name, $sink);
                return ['format' => 'medium', 'site' => []];
        }
        throw new TSImportException('That file was not recognized. Choose a WordPress or Blogger export, a Ghost JSON file, an RSS or Atom file, a zip of Markdown files, or a Medium export.');
    }

    private static function fromZip(string $path, TSImportSink $sink, string $id): array {
        if (!class_exists('ZipArchive')) throw new TSImportException('This server cannot open zip files. Unzip the file on your computer and upload the file inside it.');
        $z = new ZipArchive();
        if ($z->open($path) !== true) throw new TSImportException('That zip file could not be opened.');
        $by = ['feed' => [], 'json' => [], 'md' => [], 'html' => [], 'img' => []];
        $total = 0;
        for ($i = 0; $i < $z->numFiles && $i < 30000; $i++) {
            $st = $z->statIndex($i);
            if (!$st) continue;
            $n = str_replace('\\', '/', (string) $st['name']);
            $base = basename($n);
            if (substr($n, -1) === '/' || strpos($n, '__MACOSX/') === 0 || $base[0] === '.' || strpos($n, '../') !== false) continue;
            $total += (int) $st['size'];
            $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
            $e = ['i' => $i, 'size' => (int) $st['size'], 'name' => $n];
            if (in_array($ext, ['xml', 'atom', 'rss'], true)) $by['feed'][] = $e;
            elseif ($ext === 'json') $by['json'][] = $e;
            elseif (in_array($ext, ['md', 'markdown', 'mdown'], true) && !preg_match('/^(readme|license|changelog|_index)\b/i', $base)) $by['md'][] = $e;
            elseif (in_array($ext, ['html', 'htm'], true)) $by['html'][] = $e;
            elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) $by['img'][] = $e;
        }
        if ($total > 1610612736) throw new TSImportException('That zip file is too big once it is unpacked.');

        // Feeds first (a WordPress export can be split into several files)
        $info = null;
        foreach ($by['feed'] as $e) {
            if ($e['size'] > 400 * 1048576) continue;
            $tmp = self::zipTemp($z, $e['i']);
            if ($tmp === '') continue;
            try {
                $kind = self::sniff((string) @file_get_contents($tmp, false, null, 0, 16384), 'xml');
                if (!in_array($kind, ['wordpress', 'blogger', 'atom', 'rss'], true)) continue;
                $r = $kind === 'wordpress' ? self::wordpress($tmp, $sink) : ($kind === 'rss' ? self::rss($tmp, $sink) : self::atom($tmp, $sink, $kind === 'blogger'));
                $info = $info ?? $r;
            } finally {
                @unlink($tmp);
            }
        }
        if ($info) return $info;

        foreach ($by['json'] as $e) {
            if ($e['size'] > 200 * 1048576) continue;
            $s = (string) $z->getFromIndex($e['i']);
            if (self::sniff(substr($s, 0, 16384), 'json') === 'ghost') return self::ghost($s, $sink);
        }

        if ($by['md']) {
            $images = self::zipImages($z, $by['img'], $id);
            foreach ($by['md'] as $e) {
                if ($e['size'] > 3 * 1048576) {
                    $sink->skip('Markdown file over 3 MB');
                    continue;
                }
                self::markdownDoc((string) $z->getFromIndex($e['i']), $e['name'], $sink, true);
            }
            return ['format' => 'markdown', 'site' => [], 'zipimages' => $images];
        }

        $found = false;
        foreach ($by['html'] as $e) {
            if ($e['size'] > 5 * 1048576) continue;
            $s = (string) $z->getFromIndex($e['i']);
            if (strpos($s, 'e-content') === false && strpos($s, 'p-name') === false) {
                $sink->skip('Other HTML file');
                continue;
            }
            self::mediumDoc($s, $e['name'], $sink);
            $found = true;
        }
        if ($found) return ['format' => 'medium', 'site' => []];

        throw new TSImportException('Nothing that can be imported was found in that zip file. It should hold a WordPress, Blogger or Ghost export, Markdown files, or a Medium export.');
    }

    private static function zipTemp(ZipArchive $z, int $i): string {
        $in = $z->getStream($z->getNameIndex($i));
        if (!$in) return '';
        $tmp = tempnam(sys_get_temp_dir(), 'tsi');
        $out = fopen($tmp, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        return $tmp;
    }

    // Pictures that come in the zip next to Markdown files are kept until the import runs
    private static function zipImages(ZipArchive $z, array $imgs, string $id): array {
        $dir = ts_data_dir() . '/import-' . $id . '-files';
        $map = [];
        $bytes = 0;
        foreach (array_slice($imgs, 0, 2000) as $n => $e) {
            if ($e['size'] > self::MAX_IMAGE || $bytes + $e['size'] > 300 * 1048576) continue;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) break;
            $data = $z->getFromIndex($e['i']);
            if ($data === false || !@getimagesizefromstring($data)) continue;
            $stored = $n . '.' . strtolower(pathinfo($e['name'], PATHINFO_EXTENSION));
            if (@file_put_contents($dir . '/' . $stored, $data) === false) break;
            $map[strtolower($e['name'])] = $stored;
            $bytes += $e['size'];
        }
        return $map;
    }

    // Reading XML

    private static function cleanXml(string $path): string {
        if (filesize($path) > 40 * 1048576) return $path;
        $s = (string) file_get_contents($path);
        $c = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        if ($c === null || $c === $s) return $path;
        $tmp = tempnam(sys_get_temp_dir(), 'tsi');
        file_put_contents($tmp, $c);
        return $tmp;
    }

    // Calls $item for every <item> or <entry>, one at a time, so a big file never has to fit in memory.
    // $head gets the few details at the top of the file (blog name and address).
    private static function each(string $path, string $name, callable $item, TSImportSink $sink, ?callable $head = null): void {
        if (!class_exists('XMLReader') || !class_exists('DOMDocument')) {
            throw new TSImportException('This server’s PHP is missing the XML extension, which is needed to read this kind of file. Ask your host to turn on “xml” (and “dom”).');
        }
        $fh = @fopen($path, 'rb');
        $top = $fh ? (string) fread($fh, 16384) : '';
        if ($fh) fclose($fh);
        if (stripos($top, '<!ENTITY') !== false) {
            throw new TSImportException('That file defines custom XML entities, which are not used by any blog export and are not read for safety. Export it again from the old blog.');
        }
        $use = self::cleanXml($path);
        $r = new XMLReader();
        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        if (!$r->open($use, null, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_PARSEHUGE | LIBXML_NONET)) {
            libxml_use_internal_errors($prev);
            throw new TSImportException('That file could not be read as XML.');
        }
        $n = 0;
        $ok = $r->read();
        while ($ok) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === $name) {
                    $node = $r->expand();
                    if ($node instanceof DOMElement) {
                        $item($node);
                        $n++;
                    }
                    $ok = $r->next();
                    continue;
                }
                if ($head && $r->depth <= 2 && in_array($r->name, ['title', 'link', 'subtitle', 'wp:base_site_url', 'wp:base_blog_url'], true)) {
                    $head($r->name, $r->readString(), ['href' => $r->getAttribute('href'), 'rel' => $r->getAttribute('rel')]);
                }
            }
            $ok = $r->read();
        }
        $errors = array_filter(libxml_get_errors(), fn($e) => $e->level >= LIBXML_ERR_ERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $r->close();
        if ($use !== $path) @unlink($use);
        if ($errors) {
            $first = reset($errors);
            if ($n === 0) throw new TSImportException('That file could not be read as XML: {why}', ['why' => trim($first->message)]);
            $sink->warn('The file has a damaged part near line {line}. Everything before it was read; the rest was left out.', ['line' => (int) $first->line]);
        }
    }

    private static function fields(DOMElement $e): array {
        $o = [];
        foreach ($e->childNodes as $c) if ($c instanceof DOMElement) $o[$c->nodeName][] = $c;
        return $o;
    }

    private static function txt(array $f, string $k): string {
        return isset($f[$k][0]) ? trim($f[$k][0]->textContent) : '';
    }

    private static function raw(array $f, string $k): string {
        return isset($f[$k][0]) ? $f[$k][0]->textContent : '';
    }

    // WordPress

    private static function wordpress(string $path, TSImportSink $sink): array {
        $site = ['title' => '', 'url' => '', 'hosts' => []];
        $head = function (string $n, string $v) use (&$site) {
            $v = trim($v);
            if ($n === 'title' && $site['title'] === '') $site['title'] = $v;
            elseif (in_array($n, ['link', 'wp:base_blog_url', 'wp:base_site_url'], true) && $v !== '') {
                if ($site['url'] === '') $site['url'] = rtrim($v, '/');
                $site['hosts'][] = TSImport::hostOf($v);
            }
        };
        // First pass: the picture files, so a post's featured image can be found by its number
        $attach = [];
        self::each($path, 'item', function (DOMElement $e) use (&$attach) {
            $f = self::fields($e);
            if (self::txt($f, 'wp:post_type') === 'attachment') $attach[self::txt($f, 'wp:post_id')] = self::txt($f, 'wp:attachment_url');
        }, $sink, $head);

        self::each($path, 'item', function (DOMElement $e) use (&$attach, $sink) {
            $f = self::fields($e);
            $type = self::txt($f, 'wp:post_type') ?: 'post';
            if ($type === 'attachment') return;
            if (!in_array($type, ['post', 'page'], true)) {
                $sink->skip($type);
                return;
            }
            $wpStatus = self::txt($f, 'wp:status');
            if ($wpStatus === 'trash') {
                $sink->skip('trash');
                return;
            }
            $status = in_array($wpStatus, ['publish', 'future'], true) ? 'published' : 'draft';
            if (self::txt($f, 'wp:post_password') !== '') {
                $status = 'draft';
                $sink->warn('Posts that are protected by a password were imported as drafts.');
            }

            $tags = [];
            foreach ($f['category'] ?? [] as $c) {
                $dom = $c->getAttribute('domain');
                $nice = $c->getAttribute('nicename');
                if (!in_array($dom, ['category', 'post_tag'], true) || $nice === 'uncategorized') continue;
                $tags[] = trim($c->textContent);
            }
            $image = '';
            $desc = '';
            foreach ($f['wp:postmeta'] ?? [] as $pm) {
                $pf = self::fields($pm);
                $k = self::txt($pf, 'wp:meta_key');
                if ($k === '_thumbnail_id') $image = $attach[self::txt($pf, 'wp:meta_value')] ?? '';
                elseif ($k === '_yoast_wpseo_metadesc' || $k === 'rank_math_description') $desc = self::txt($pf, 'wp:meta_value');
            }
            $comments = [];
            foreach ($f['wp:comment'] ?? [] as $ce) {
                $cf = self::fields($ce);
                $ap = self::txt($cf, 'wp:comment_approved');
                if (in_array(self::txt($cf, 'wp:comment_type'), ['pingback', 'trackback'], true) || in_array($ap, ['spam', 'trash'], true)) continue;
                $parent = self::txt($cf, 'wp:comment_parent');
                $comments[] = [
                    'ref' => self::txt($cf, 'wp:comment_id'),
                    'parent' => $parent === '0' ? '' : $parent,
                    'name' => self::txt($cf, 'wp:comment_author'),
                    'email' => self::txt($cf, 'wp:comment_author_email'),
                    'date' => self::dt(self::txt($cf, 'wp:comment_date')),
                    'body' => TSHtmlToMd::plain(self::raw($cf, 'wp:comment_content')),
                    'status' => $ap === '1' ? 'approved' : 'pending',
                ];
            }
            $date = self::dt(self::txt($f, 'wp:post_date')) ?: self::dt(self::txt($f, 'pubDate'));
            $sink->add([
                'type' => $type,
                'status' => $status,
                'title' => self::txt($f, 'title'),
                'slug' => self::txt($f, 'wp:post_name'),
                'date' => $date,
                'updated' => self::dt(self::txt($f, 'wp:post_modified')),
                'html' => self::raw($f, 'content:encoded'),
                'excerpt' => self::raw($f, 'excerpt:encoded'),
                'description' => $desc,
                'tags' => $tags,
                'image' => $image,
                'url' => self::txt($f, 'link'),
                'comments' => $comments,
            ]);
        }, $sink);

        return ['format' => 'wordpress', 'site' => $site, 'autop' => true];
    }

    // Blogger and other Atom feeds

    private static function atomEntry(DOMElement $e): array {
        $f = self::fields($e);
        $o = [
            'kind' => 'post',
            'id' => self::txt($f, 'id'),
            'title' => self::txt($f, 'title'),
            'published' => self::txt($f, 'published'),
            'updated' => self::txt($f, 'updated'),
            'tags' => [],
            'url' => '',
            'draft' => false,
            'file' => '',
            'reply' => '',
            'author' => '',
            'email' => '',
            'desc' => '',
            'html' => '',
            'image' => ''
        ];
        foreach ($f['category'] ?? [] as $c) {
            $scheme = $c->getAttribute('scheme');
            $term = trim($c->getAttribute('term'));
            if (substr($scheme, -5) === '#kind') {
                if (preg_match('/kind#(\w+)$/', $term, $m)) $o['kind'] = strtolower($m[1]);
            } elseif ($term !== '') {
                $o['tags'][] = $term;
            }
        }
        foreach ($f['link'] ?? [] as $l) {
            $rel = $l->getAttribute('rel');
            if (($rel === '' || $rel === 'alternate') && $l->getAttribute('href') !== '') {
                $o['url'] = $l->getAttribute('href');
                break;
            }
        }
        $c = $f['content'][0] ?? ($f['summary'][0] ?? null);
        if ($c) {
            $type = strtolower($c->getAttribute('type'));
            if ($type === 'xhtml') {
                foreach ($c->childNodes as $k) $o['html'] .= $c->ownerDocument->saveXML($k);
            } elseif ($type === 'text' || ($type === '' && strpos($c->textContent, '<') === false)) {
                $o['html'] = nl2br(htmlspecialchars($c->textContent, ENT_QUOTES, 'UTF-8'));
            } else {
                $o['html'] = $c->textContent;
            }
        }
        if (isset($f['author'][0])) {
            $af = self::fields($f['author'][0]);
            $o['author'] = self::txt($af, 'name');
            $o['email'] = self::txt($af, 'email');
        }
        if (isset($f['app:control'][0])) $o['draft'] = strtolower(self::txt(self::fields($f['app:control'][0]), 'app:draft')) === 'yes';
        $o['file'] = self::txt($f, 'blogger:filename');
        $o['desc'] = self::txt($f, 'blogger:metaDescription');
        if (isset($f['thr:in-reply-to'][0])) $o['reply'] = $f['thr:in-reply-to'][0]->getAttribute('ref');
        foreach (['media:thumbnail', 'media:content'] as $mk) {
            if (isset($f[$mk][0]) && $f[$mk][0]->getAttribute('url') !== '') {
                $o['image'] = $f[$mk][0]->getAttribute('url');
                break;
            }
        }
        return $o;
    }

    private static function atom(string $path, TSImportSink $sink, bool $blogger): array {
        $site = ['title' => '', 'url' => '', 'hosts' => []];
        $head = function (string $n, string $v, array $a) use (&$site) {
            if ($n === 'title' && $site['title'] === '') $site['title'] = trim($v);
            elseif ($n === 'link' && ($a['rel'] === '' || $a['rel'] === 'alternate') && $a['href'] !== '' && $site['url'] === '') {
                $site['url'] = rtrim($a['href'], '/');
                $site['hosts'][] = TSImport::hostOf($a['href']);
            }
        };
        // Blogger keeps comments as separate entries that point at their post: gather them first
        $byPost = [];
        if ($blogger) {
            $all = [];
            self::each($path, 'entry', function (DOMElement $e) use (&$all) {
                $en = self::atomEntry($e);
                if ($en['kind'] === 'comment') $all[$en['id']] = $en;
            }, $sink, $head);
            foreach ($all as $id => $c) {
                $root = $c['reply'];
                for ($guard = 0; isset($all[$root]) && $guard < 20; $guard++) $root = $all[$root]['reply'];
                $byPost[$root][] = [
                    'ref' => $id,
                    'parent' => isset($all[$c['reply']]) ? $c['reply'] : '',
                    'name' => $c['author'],
                    'email' => $c['email'],
                    'date' => self::dt($c['published']),
                    'body' => TSHtmlToMd::plain($c['html']),
                    'status' => 'approved',
                ];
            }
        }
        self::each($path, 'entry', function (DOMElement $e) use ($sink, $blogger, &$byPost) {
            $en = self::atomEntry($e);
            if ($blogger) {
                if (!in_array($en['kind'], ['post', 'page'], true)) {
                    if (!in_array($en['kind'], ['comment', 'settings', 'template', 'widget', 'layout'], true)) $sink->skip($en['kind']);
                    return;
                }
            }
            $slug = $en['file'] !== '' ? self::slugFromUrl($en['file']) : self::slugFromUrl($en['url']);
            $sink->add([
                'type' => $en['kind'] === 'page' ? 'page' : 'post',
                'status' => $en['draft'] ? 'draft' : 'published',
                'title' => $en['title'],
                'slug' => $slug,
                'date' => self::dt($en['published']) ?: self::dt($en['updated']),
                'updated' => self::dt($en['updated']),
                'html' => $en['html'],
                'description' => $en['desc'],
                'tags' => $en['tags'],
                'image' => $en['image'],
                'url' => $en['url'],
                'comments' => $byPost[$en['id']] ?? [],
            ]);
        }, $sink);
        return ['format' => $blogger ? 'blogger' : 'atom', 'site' => $site];
    }

    // RSS

    private static function rss(string $path, TSImportSink $sink): array {
        $site = ['title' => '', 'url' => '', 'hosts' => []];
        $head = function (string $n, string $v) use (&$site) {
            $v = trim($v);
            if ($n === 'title' && $site['title'] === '') $site['title'] = $v;
            elseif ($n === 'link' && $v !== '' && $site['url'] === '') {
                $site['url'] = rtrim($v, '/');
                $site['hosts'][] = TSImport::hostOf($v);
            }
        };
        self::each($path, 'item', function (DOMElement $e) use ($sink) {
            $f = self::fields($e);
            $image = '';
            foreach (['media:thumbnail', 'media:content', 'enclosure'] as $k) {
                if (isset($f[$k][0]) && $f[$k][0]->getAttribute('url') !== '' && ($k !== 'enclosure' || strpos($f[$k][0]->getAttribute('type'), 'image/') === 0)) {
                    $image = $f[$k][0]->getAttribute('url');
                    break;
                }
            }
            $tags = [];
            foreach ($f['category'] ?? [] as $c) $tags[] = trim($c->textContent);
            $link = self::txt($f, 'link');
            $html = self::raw($f, 'content:encoded');
            $sink->add([
                'title' => self::txt($f, 'title'),
                'slug' => self::slugFromUrl($link),
                'date' => self::dt(self::txt($f, 'pubDate')) ?: self::dt(self::txt($f, 'dc:date')),
                'html' => $html !== '' ? $html : self::raw($f, 'description'),
                'tags' => $tags,
                'image' => $image,
                'url' => $link,
            ]);
        }, $sink, $head);
        if (count($sink->rows) > 0 && count($sink->rows) <= 30) $sink->warn('Feeds usually hold only the most recent posts. For a full copy, use the blog’s own export if it has one.');
        return ['format' => 'rss', 'site' => $site];
    }

    // Ghost

    private static function ghost(string $json, TSImportSink $sink): array {
        $d = json_decode($json, true);
        if (!is_array($d)) throw new TSImportException('That file could not be read as JSON.');
        $data = $d['db'][0]['data'] ?? ($d['data'] ?? $d);
        $posts = (array) ($data['posts'] ?? []);
        if (!$posts) throw new TSImportException('No posts or pages were found in that file.');
        $url = '';
        foreach ((array) ($data['settings'] ?? []) as $s) if (($s['key'] ?? '') === 'url') $url = rtrim((string) ($s['value'] ?? ''), '/');
        $title = '';
        foreach ((array) ($data['settings'] ?? []) as $s) if (($s['key'] ?? '') === 'title') $title = (string) ($s['value'] ?? '');
        $names = [];
        foreach ((array) ($data['tags'] ?? []) as $t) $names[$t['id'] ?? ''] = (string) ($t['name'] ?? '');
        $link = [];
        foreach ((array) ($data['posts_tags'] ?? []) as $pt) $link[$pt['post_id'] ?? ''][(int) ($pt['sort_order'] ?? 0)] = $names[$pt['tag_id'] ?? ''] ?? '';
        $fix = fn($s) => str_replace(['__GHOST_URL__', '%%GHOST_URL%%'], $url, (string) $s);
        $noHtml = 0;
        foreach ($posts as $p) {
            $html = $fix($p['html'] ?? '');
            if ($html === '' && !empty($p['mobiledoc'])) $html = $fix(self::mobiledoc((string) $p['mobiledoc']));
            if ($html === '' && !empty($p['plaintext'])) $html = nl2br(htmlspecialchars((string) $p['plaintext'], ENT_QUOTES, 'UTF-8'));
            if ($html === '') $noHtml++;
            $pt = $link[$p['id'] ?? ''] ?? [];
            ksort($pt);
            $tags = array_filter($pt);
            $st = (string) ($p['status'] ?? 'published');
            $sink->add([
                'type' => ($p['type'] ?? 'post') === 'page' ? 'page' : 'post',
                'status' => in_array($st, ['published', 'scheduled', 'sent'], true) ? 'published' : 'draft',
                'title' => (string) ($p['title'] ?? ''),
                'slug' => (string) ($p['slug'] ?? ''),
                'date' => self::dt((string) ($p['published_at'] ?? '')) ?: self::dt((string) ($p['created_at'] ?? '')),
                'updated' => self::dt((string) ($p['updated_at'] ?? '')),
                'html' => $html,
                'description' => (string) ($p['custom_excerpt'] ?? '') ?: (string) ($p['meta_description'] ?? ''),
                'tags' => array_values($tags),
                'image' => $fix($p['feature_image'] ?? ''),
                'url' => $url !== '' ? $url . '/' . ($p['slug'] ?? '') : '',
            ]);
        }
        if ($noHtml) $sink->warn('{count} posts had no readable text in the export.', ['count' => $noHtml]);
        return ['format' => 'ghost', 'site' => ['title' => $title, 'url' => $url, 'hosts' => [self::hostOf($url)]]];
    }

    // Older Ghost exports keep the text as "mobiledoc" instead of HTML
    private static function mobiledoc(string $json): string {
        $d = json_decode($json, true);
        if (!is_array($d)) return '';
        $cards = (array) ($d['cards'] ?? []);
        $text = function (array $markers): string {
            $o = '';
            foreach ($markers as $m) $o .= (string) ($m[3] ?? '');
            return htmlspecialchars($o, ENT_QUOTES, 'UTF-8');
        };
        $out = '';
        foreach ((array) ($d['sections'] ?? []) as $s) {
            $kind = $s[0] ?? 0;
            if ($kind === 10) {
                $c = $cards[$s[1] ?? -1] ?? null;
                if (!$c) continue;
                $p = (array) ($c[1] ?? []);
                if ($c[0] === 'markdown') $out .= TSMarkdown::render((string) ($p['markdown'] ?? ''), true, 'plain');
                elseif ($c[0] === 'html') $out .= (string) ($p['html'] ?? '');
                elseif ($c[0] === 'image' && !empty($p['src'])) $out .= '<p><img src="' . htmlspecialchars((string) $p['src'], ENT_QUOTES) . '" alt="' . htmlspecialchars((string) ($p['alt'] ?? ''), ENT_QUOTES) . '"></p>';
            } elseif ($kind === 1) {
                $tag = in_array($s[1] ?? 'p', ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote'], true) ? $s[1] : 'p';
                $out .= "<$tag>" . $text((array) ($s[2] ?? [])) . "</$tag>\n";
            } elseif ($kind === 3) {
                $tag = ($s[1] ?? 'ul') === 'ol' ? 'ol' : 'ul';
                $out .= "<$tag>";
                foreach ((array) ($s[2] ?? []) as $li) $out .= '<li>' . $text((array) $li) . '</li>';
                $out .= "</$tag>\n";
            }
        }
        return $out;
    }

    // Markdown files

    private static function scalar(string $v): string {
        $v = trim($v);
        if ($v === '') return '';
        if ($v[0] === '"' && substr($v, -1) === '"' && strlen($v) > 1) {
            $d = json_decode($v, true);
            return is_string($d) ? $d : substr($v, 1, -1);
        }
        if ($v[0] === "'" && substr($v, -1) === "'" && strlen($v) > 1) return str_replace("''", "'", substr($v, 1, -1));
        return trim(preg_replace('/\s+#.*$/', '', $v) ?? $v);
    }

    private static function inlineList(string $v): array {
        $v = trim(trim($v), '[]');
        $out = [];
        foreach (preg_split('/,(?=(?:[^"\']*["\'][^"\']*["\'])*[^"\']*$)/', $v) ?: [] as $x) {
            $x = self::scalar($x);
            if ($x !== '') $out[] = $x;
        }
        return $out;
    }

    // Front matter: YAML between --- lines, or TOML between +++ lines. Only simple values and lists are understood.
    private static function frontMatter(string $t): array {
        $t = preg_replace('/^\xEF\xBB\xBF/', '', str_replace(["\r\n", "\r"], "\n", $t)) ?? $t;
        $meta = [];
        if (preg_match('/\A---[ \t]*\n(.*?)\n(?:---|\.\.\.)[ \t]*(?:\n|\z)(.*)\z/s', $t, $m)) {
            $key = null;
            $block = null;
            foreach (explode("\n", $m[1]) as $line) {
                if ($block !== null) {
                    if (trim($line) === '' || preg_match('/^[ \t]+\S/', $line)) {
                        $meta[$block] = trim(($meta[$block] ?? '') . ' ' . trim($line));
                        continue;
                    }
                    $block = null;
                }
                if (trim($line) === '' || preg_match('/^\s*#/', $line)) continue;
                if (preg_match('/^\s*-\s+(.*)$/', $line, $x) && $key !== null) {
                    $meta[$key] = array_merge(is_array($meta[$key] ?? null) ? $meta[$key] : [], [self::scalar($x[1])]);
                } elseif (preg_match('/^([A-Za-z0-9_-]+)\s*:\s*(.*)$/', $line, $x)) {
                    $key = strtolower($x[1]);
                    $v = trim($x[2]);
                    if ($v === '') $meta[$key] = [];
                    elseif (preg_match('/^[|>][+-]?$/', $v)) {
                        $meta[$key] = '';
                        $block = $key;
                    } elseif ($v[0] === '[') $meta[$key] = self::inlineList($v);
                    else $meta[$key] = self::scalar($v);
                }
            }
            return [$meta, $m[2]];
        }
        if (preg_match('/\A\+\+\+[ \t]*\n(.*?)\n\+\+\+[ \t]*(?:\n|\z)(.*)\z/s', $t, $m)) {
            foreach (explode("\n", $m[1]) as $line) {
                if (preg_match('/^\s*\[/', $line)) break; // the rest belongs to a section like [params]
                if (preg_match('/^([A-Za-z0-9_-]+)\s*=\s*(.*)$/', $line, $x)) {
                    $v = trim($x[2]);
                    $meta[strtolower($x[1])] = $v !== '' && $v[0] === '[' ? self::inlineList($v) : self::scalar($v);
                }
            }
            return [$meta, $m[2]];
        }
        return [[], $t];
    }

    private static function words(mixed $v): array {
        if (is_array($v)) return array_values(array_filter(array_map('trim', array_map('strval', $v))));
        $v = trim((string) $v);
        if ($v === '') return [];
        return array_values(array_filter(array_map('trim', strpos($v, ',') !== false ? explode(',', $v) : (preg_split('/\s+/', $v) ?: []))));
    }

    private static function markdownDoc(string $text, string $path, TSImportSink $sink, bool $inZip): void {
        [$m, $body] = self::frontMatter($text);
        $path = str_replace('\\', '/', $path);
        $file = pathinfo($path, PATHINFO_FILENAME);
        if (strtolower($file) === 'index' && strpos($path, '/') !== false) $file = basename(dirname($path));
        $fileDate = '';
        if (preg_match('/^(\d{4}-\d{2}-\d{2})-(.+)$/', $file, $x)) {
            $fileDate = $x[1];
            $file = $x[2];
        }
        $s = fn(string ...$keys) => (function () use ($m, $keys) {
            foreach ($keys as $k) if (isset($m[$k]) && is_string($m[$k]) && trim($m[$k]) !== '') return trim($m[$k]);
            return '';
        })();

        $title = $s('title');
        if ($title === '' && preg_match('/^#[ \t]+(.+?)[ \t#]*$/m', $body, $h)) {
            $title = trim($h[1]);
            $body = preg_replace('/^#[ \t]+.+\n?/m', '', $body, 1) ?? $body;
        }
        $isTrue = fn($v) => in_array(strtolower((string) $v), ['true', 'yes', '1'], true);
        $draft = $isTrue($m['draft'] ?? '') || (isset($m['published']) && !$isTrue($m['published'])) || strtolower((string) ($m['status'] ?? '')) === 'draft' || (bool) preg_match('#(^|/)_?drafts?/#i', $path);
        $page = strtolower((string) ($m['type'] ?? $m['layout'] ?? '')) === 'page' || (bool) preg_match('#(^|/)_?pages?/#i', $path);
        $img = $s('image', 'cover', 'featured_image', 'thumbnail', 'header_image', 'banner');
        $sink->add([
            'type' => $page ? 'page' : 'post',
            'status' => $draft ? 'draft' : 'published',
            'title' => $title !== '' ? $title : str_replace('-', ' ', $file),
            'slug' => $s('slug') ?: $file,
            'date' => self::dt($s('date', 'publishdate', 'created', 'created_at', 'published')) ?: self::dt($fileDate),
            'updated' => self::dt($s('lastmod', 'updated', 'modified', 'last_modified_at')),
            'md' => ltrim($body, "\n"),
            'description' => $s('description', 'excerpt', 'summary', 'subtitle'),
            'image' => $img,
            'url' => $s('permalink', 'url'),
            'tags' => array_merge(self::words($m['tags'] ?? ''), self::words($m['categories'] ?? ($m['category'] ?? ''))),
        ]);
    }

    // Medium

    private static function mediumDoc(string $html, string $path, TSImportSink $sink): void {
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) throw new TSImportException('This server’s PHP is missing the XML extension, which is needed to read this kind of file. Ask your host to turn on “xml” (and “dom”).');
        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $x = new DOMXPath($dom);
        $one = fn(string $q) => ($n = $x->query($q)->item(0)) ? $n : null;
        $title = trim((string) ($one('//*[contains(@class,"p-name")]')?->textContent ?? ''));
        $body = $one('//section[@data-field="body"]') ?? $one('//*[contains(@class,"e-content")]');
        if (!$body) {
            $sink->skip('Other HTML file');
            return;
        }
        $inner = '';
        foreach ($body->childNodes as $c) $inner .= $dom->saveHTML($c);
        // Medium repeats the title as the first heading of the text
        if ($title !== '') {
            $inner = preg_replace('#^((?:\s*<(?:section|div)\b[^>]*>)*)\s*<h[1-6][^>]*>\s*' . preg_quote(htmlspecialchars($title, ENT_NOQUOTES), '#') . '\s*</h[1-6]>#i', '$1', $inner, 1) ?? $inner;
        }
        $sub = trim((string) ($one('//section[@data-field="subtitle"]')?->textContent ?? ''));
        $time = $one('//time[contains(@class,"dt-published")]');
        $canon = $one('//a[contains(@class,"p-canonical")]');
        $file = pathinfo($path, PATHINFO_FILENAME);
        $draft = stripos($file, 'draft_') === 0;
        $slug = preg_replace(['/^(?:draft_)?\d{4}-\d{2}-\d{2}_/', '/-[0-9a-f]{8,14}$/'], '', $file) ?? $file;
        $sink->add([
            'status' => $draft ? 'draft' : 'published',
            'title' => $title,
            'slug' => $slug,
            'date' => self::dt($time instanceof DOMElement ? $time->getAttribute('datetime') : ''),
            'html' => $inner,
            'description' => $sub,
            'url' => $canon instanceof DOMElement ? $canon->getAttribute('href') : '',
        ]);
    }

    // Step 2: choose what to import

    public static function options(array $in): array {
        $b = fn($k) => !empty($in[$k]);
        return [
            'drafts' => $b('drafts'),
            'pages' => $b('pages'),
            'comments' => $b('comments'),
            'images' => $b('images') && self::canFetch(),
            'links' => $b('links'),
            'dupes' => ($in['dupes'] ?? '') === 'rename' ? 'rename' : 'skip',
            'status' => ($in['status'] ?? '') === 'draft' ? 'draft' : 'keep',
        ];
    }

    private static function eligible(array $row, array $opt): bool {
        if ($row[1] === 'g' && !$opt['pages']) return false;
        if ($row[2] === 'd' && !$opt['drafts']) return false;
        return true;
    }

    public static function start(string $id, array $in): array {
        $meta = self::meta($id);
        $meta['options'] = self::options($in);
        $total = 0;
        foreach ($meta['rows'] as $r) if (self::eligible($r, $meta['options'])) $total++;
        if ($total === 0) throw new TSImportException('Nothing is selected to import. Tick posts, pages or drafts.');
        ts_data_write('import-' . $id . '-meta', $meta);
        ts_data_write('import-' . $id . '-run', [
            'next' => 0,
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
            'left' => 0,
            'comments' => 0,
            'images' => 0,
            'imagesFailed' => 0,
            'imgmap' => [],
            'done' => false,
            'started' => time()
        ]);
        @file_put_contents(self::f($id, 'log'), TS_GUARD, LOCK_EX);
        return ['ok' => true, 'total' => $total];
    }

    // Step 3: import a batch

    public static function run(TSStore $store, string $id): array {
        $meta = self::meta($id);
        $opt = $meta['options'] ?? null;
        $st = ts_data_read('import-' . $id . '-run');
        if (!$opt || !$st) throw new TSImportException('That import has not been started.');
        @set_time_limit(180);

        $lock = @fopen(ts_data_dir() . '/import-' . $id . '.lock', 'c');
        if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new TSImportException('This import is already running. Wait a moment.');
        }
        try {
            $total = 0;
            foreach ($meta['rows'] as $r) if (self::eligible($r, $opt)) $total++;
            $out = ['log' => []];

            if (!$st['done']) {
                $map = [];
                if ($opt['links']) {
                    foreach ($meta['rows'] as $r) {
                        if (!self::eligible($r, $opt) || $r[4] === '') continue;
                        $map[$r[4]] = $r[3];
                        $map[substr($r[4], (int) strpos($r[4], '/'))] = $r[3]; // the same address without the host
                    }
                }
                $fh = @fopen(self::f($id), 'rb');
                if (!$fh) throw new TSImportException('That import is no longer available. Please upload the file again.');
                $t0 = microtime(true);
                $comments = [];
                $count = count($meta['rows']);
                $did = 0;
                while ($st['next'] < $count && $did < 30 && microtime(true) - $t0 < 9) {
                    $row = $meta['rows'][$st['next']++];
                    if (!self::eligible($row, $opt)) {
                        $st['left']++;
                        continue;
                    }
                    fseek($fh, (int) $row[0]);
                    $rec = json_decode((string) fgets($fh), true);
                    $did++;
                    if (!is_array($rec)) {
                        $st['failed']++;
                        $out['log'][] = ['t' => $row[3], 's' => $row[3], 'r' => 'failed', 'n' => 'The saved copy of this post could not be read.', 'u' => ''];
                        continue;
                    }
                    try {
                        $res = self::importOne($store, $rec, $opt, $st, $meta, $id, $map, $comments);
                    } catch (Throwable $e) {
                        ts_log('Import: ' . $e->getMessage());
                        $res = ['r' => 'failed', 't' => $rec['title'] ?? '', 's' => $rec['slug'] ?? '', 'n' => $e->getMessage(), 'u' => $rec['url'] ?? ''];
                    }
                    $st[$res['r']]++;
                    $out['log'][] = $res;
                }
                fclose($fh);
                if ($comments) {
                    try {
                        $st['comments'] += TSComments::importMany($comments);
                    } catch (Throwable $e) {
                        ts_log('Import comments: ' . $e->getMessage());
                        $out['log'][] = ['t' => 'Comments', 's' => '', 'r' => 'failed', 'n' => $e->getMessage(), 'u' => ''];
                    }
                }
                if ($out['log']) {
                    $lines = '';
                    foreach ($out['log'] as $l) $lines .= json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
                    @file_put_contents(self::f($id, 'log'), $lines, FILE_APPEND | LOCK_EX);
                }
                if ($st['next'] >= $count) {
                    $st['done'] = true;
                    $st['finished'] = time();
                    $st['imgmap'] = [];
                }
                ts_data_write('import-' . $id . '-run', $st);
                if ($st['done']) {
                    @unlink(self::f($id));
                    self::rmdir(ts_data_dir() . '/import-' . $id . '-files');
                    $meta['rows'] = [];
                    ts_data_write('import-' . $id . '-meta', $meta);
                }
            }
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if (!empty($st['done'])) @unlink(ts_data_dir() . '/import-' . $id . '.lock');
        }
        return [
            'ok' => true,
            'done' => (bool) $st['done'],
            'total' => $total,
            'finished' => $st['imported'] + $st['skipped'] + $st['failed'],
            'imported' => $st['imported'],
            'skipped' => $st['skipped'],
            'failed' => $st['failed'],
            'comments' => $st['comments'],
            'images' => $st['images'],
            'imagesFailed' => $st['imagesFailed'],
            'log' => array_slice($out['log'], -40),
        ];
    }

    private static function importOne(TSStore $store, array $rec, array $opt, array &$st, array $meta, string $id, array $map, array &$comments): array {
        $site = (array) ($meta['site'] ?? []);
        $hosts = (array) ($site['hosts'] ?? []);
        $res = ['t' => '', 's' => $rec['slug'], 'r' => 'imported', 'n' => '', 'u' => $rec['url'] ?? ''];

        // 1. The text, as Markdown
        if (isset($rec['md'])) {
            $md = (string) $rec['md'];
            preg_match_all('/!\[[^\]]*\]\(\s*<?([^)\s>]+)/', $md, $mm);
            $imgs = $mm[1];
        } else {
            $c = TSHtmlToMd::convert((string) ($rec['html'] ?? ''), (string) ($site['url'] ?? ''), !empty($meta['autop']));
            $md = $c['md'];
            $imgs = $c['images'];
        }
        $title = trim((string) $rec['title']);
        if ($title === '') {
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags(TSMarkdown::render($md))) ?? '');
            $title = $plain !== '' ? rtrim(mb_substr($plain, 0, 60), " .,;:-") : 'Untitled';
        }
        $res['t'] = $title;

        // 2. The address, and what to do when the blog already has a post there
        $slug = (string) $rec['slug'];
        $taken = fn(string $a): bool => (bool) $store->get($a) || (function_exists('ts_link_find') && ts_link_find($a));
        if ($taken($slug)) {
            if ($opt['dupes'] === 'skip') return ['r' => 'skipped', 'n' => 'A post or link with this address is already on the blog.'] + $res;
            $base = substr($slug, 0, 74);
            for ($k = 2; $k < 500; $k++) {
                if (!$taken($base . '-' . $k)) {
                    $slug = $base . '-' . $k;
                    break;
                }
            }
            $res['n'] = 'Saved as “' . $slug . '” because the address was taken.';
        }
        $res['s'] = $slug;

        // 3. Pictures
        $image = (string) ($rec['image'] ?? '');
        if ($opt['images']) {
            $failed = 0;
            foreach (array_unique(array_filter(array_merge($imgs, [$image]))) as $u) {
                if (array_key_exists($u, $st['imgmap'])) continue;
                $why = '';
                $local = self::fetchImage($u, $hosts, $meta, $id, $why);
                $st['imgmap'][$u] = $local ?? '';
                if ($local !== null) $st['images']++;
                elseif ($why === 'fail') {
                    $st['imagesFailed']++;
                    $failed++;
                }
            }
            $md = preg_replace_callback('/(!\[[^\]]*\]\(\s*<?)([^)\s>]+)/', fn($m) => $m[1] . (($st['imgmap'][$m[2]] ?? '') ?: $m[2]), $md) ?? $md;
            if (($st['imgmap'][$image] ?? '') !== '') $image = $st['imgmap'][$image];
            if ($failed) $res['n'] = trim($res['n'] . ' ' . $failed . ' pictures could not be downloaded and still point to the old blog.');
        }

        // 4. A post that opens with a video or a song becomes a video or audio post
        $format = 'standard';
        $media = [];
        if ($rec['type'] === 'post' && preg_match('/\A(https?:\/\/\S+)[ \t]*(?:\n\n|\z)/', $md, $m) && ($r = TSMedia::resolve('video', [$m[1]]))) {
            $format = $r['kind'] === 'iframe' ? (in_array($r['provider'], ['soundcloud', 'spotify'], true) ? 'audio' : ($r['provider'] === 'codepen' ? 'embed' : 'video')) : $r['kind'];
            $media = [$m[1]];
            $md = ltrim(substr($md, strlen($m[0])));
        }

        // 5. Links to the other imported posts now point at the new addresses
        if ($map) $md = self::rewriteLinks($md, $map);

        $desc = trim((string) ($rec['description'] ?? ''));
        if ($desc === '' && trim((string) ($rec['excerpt'] ?? '')) !== '') $desc = mb_substr(TSHtmlToMd::plain((string) $rec['excerpt']), 0, 300);

        [$post, $errors] = $store->prepare([
            'title' => $title,
            'slug' => $slug,
            'date' => $rec['date'] ?: date('Y-m-d H:i'),
            'tags' => $rec['tags'],
            'status' => $opt['status'] === 'draft' ? 'draft' : $rec['status'],
            'type' => $rec['type'],
            'description' => $desc,
            'image' => $image,
            'format' => $format,
            'media' => $media,
            'body' => $md,
        ], null);
        if ($errors) return ['r' => 'failed', 'n' => implode(' ', array_map('ts_t', $errors))] + $res;
        $post['updated'] = ($rec['updated'] ?? '') !== '' ? $rec['updated'] : $post['date'];
        $store->save($post);

        // 6. Comments are collected and saved together at the end of the batch
        if ($opt['comments'] && $rec['type'] === 'post') {
            foreach ((array) $rec['comments'] as $c) $comments[] = ['slug' => $slug] + $c;
        }
        return $res;
    }

    private static function rewriteLinks(string $md, array $map): string {
        return preg_replace_callback('/(\]\(\s*)([^\s()]+)((?:\s+"[^"]*")?\s*\))/', function ($m) use ($map) {
            $u = $m[2];
            if (preg_match('/\.(?:jpe?g|png|gif|webp)(?:\?|$)/i', $u)) return $m[0];
            $key = self::urlKey($u);
            $slug = $map[$key] ?? null;
            if ($slug === null && $key !== '' && strpos($u, '//') === false && $u[0] === '/') $slug = $map[$key] ?? null;
            if ($slug === null) return $m[0];
            $frag = strpos($u, '#') !== false ? substr($u, (int) strpos($u, '#')) : '';
            return $m[1] . ts_url($slug) . $frag . $m[3];
        }, $md) ?? $md;
    }

    // Downloading pictures

    private static function hostAllowed(string $host, array $hosts): bool {
        $host = preg_replace('/^www\./', '', strtolower($host)) ?? $host;
        foreach ($hosts as $h) {
            $h = preg_replace('/^www\./', '', strtolower((string) $h)) ?? '';
            if ($h !== '' && ($host === $h || substr($host, -strlen($h) - 1) === '.' . $h)) return true;
        }
        return false;
    }

    // $why: '' on success, 'host' when the picture lives somewhere else (left alone), 'fail' when it could not be fetched
    private static function fetchImage(string $url, array $hosts, array $meta, string $id, string &$why): ?string {
        $why = '';
        if (!preg_match('#^https?://#i', $url)) return self::zipImage($url, $meta, $id, $why);
        if (!self::hostAllowed(self::hostOf($url), $hosts)) {
            $why = 'host';
            return null;
        }
        $data = self::http($url);
        if ($data === null) {
            $why = 'fail';
            return null;
        }
        return self::saveImage($data, (string) parse_url($url, PHP_URL_PATH), $why);
    }

    private static function saveImage(string $data, string $nameHint, string &$why): ?string {
        $info = @getimagesizefromstring($data);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            $why = 'fail';
            return null;
        }
        $sub = date('Y/m');
        $dir = ts_cfg('paths')['uploads'] . '/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            $why = 'fail';
            return null;
        }
        $base = TSStore::slugify(pathinfo($nameHint, PATHINFO_FILENAME)) ?: 'image';
        $name = substr($base, 0, 40) . '-' . bin2hex(random_bytes(3)) . '.' . $types[$info[2]];
        if (@file_put_contents($dir . '/' . $name, $data) === false) {
            $why = 'fail';
            return null;
        }
        return ts_file('uploads/' . $sub . '/' . $name);
    }

    // A picture that came in the zip, next to the Markdown files
    private static function zipImage(string $ref, array $meta, string $id, string &$why): ?string {
        $map = (array) ($meta['zipimages'] ?? []);
        $n = strtolower(ltrim(preg_replace('#^(?:\./|\.\./)+#', '', rawurldecode((string) preg_replace('/[?#].*$/', '', $ref))) ?? '', '/'));
        if ($n === '' || !$map) {
            $why = 'host';
            return null;
        }
        foreach ($map as $path => $stored) {
            if ($path === $n || substr((string) $path, -strlen($n) - 1) === '/' . $n) {
                $file = ts_data_dir() . '/import-' . $id . '-files/' . $stored;
                $data = is_file($file) ? file_get_contents($file) : false;
                return $data === false ? null : self::saveImage($data, $n, $why);
            }
        }
        $why = 'host';
        return null;
    }

    // Only addresses that point at the public internet are fetched, never this server's own network
    private static function publicIp(string $host): ?string {
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
        if (!$ips) return null;
        foreach ($ips as $ip) {
            if (!self::$allowLocal && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        }
        return $ips[0];
    }

    private static function http(string $url): ?string {
        $max = self::MAX_IMAGE;
        for ($hop = 0; $hop < 5; $hop++) {
            $p = @parse_url($url);
            if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) return null;
            $ip = self::publicIp($p['host']);
            if ($ip === null) return null;
            $port = (int) ($p['port'] ?? (strtolower($p['scheme']) === 'https' ? 443 : 80));
            $loc = '';
            $code = 0;
            $buf = '';
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_TIMEOUT => 25,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; TSBlog importer)',
                    CURLOPT_HTTPHEADER => ['Accept: image/*'],
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                    CURLOPT_RESOLVE => [$p['host'] . ':' . $port . ':' . $ip],
                    CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) {
                        if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9));
                        return strlen($h);
                    },
                    CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, $max) {
                        $buf .= $d;
                        return strlen($buf) > $max ? 0 : strlen($d);
                    },
                ]);
                curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            } elseif (ini_get('allow_url_fopen')) {
                $ctx = stream_context_create(['http' => [
                    'timeout' => 25,
                    'follow_location' => 0,
                    'ignore_errors' => true,
                    'user_agent' => 'Mozilla/5.0 (compatible; TSBlog importer)',
                    'header' => "Accept: image/*\r\n"
                ]]);
                $h = @fopen($url, 'rb', false, $ctx);
                if (!$h) return null;
                foreach ((array) (stream_get_meta_data($h)['wrapper_data'] ?? []) as $line) {
                    if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) $code = (int) $m[1];
                    elseif (stripos((string) $line, 'location:') === 0) $loc = trim(substr((string) $line, 9));
                }
                $buf = (string) stream_get_contents($h, $max + 1);
                fclose($h);
            } else {
                return null;
            }
            if (in_array($code, [301, 302, 303, 307, 308], true) && $loc !== '') {
                $url = self::joinUrl($url, $loc);
                continue;
            }
            return $code === 200 && $buf !== '' && strlen($buf) <= $max ? $buf : null;
        }
        return null;
    }

    private static function joinUrl(string $from, string $to): string {
        if (preg_match('#^https?://#i', $to)) return $to;
        $p = parse_url($from);
        $origin = ($p['scheme'] ?? 'http') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        if (strpos($to, '//') === 0) return ($p['scheme'] ?? 'http') . ':' . $to;
        if ($to !== '' && $to[0] === '/') return $origin . $to;
        return $origin . rtrim(dirname((string) ($p['path'] ?? '/')), '/') . '/' . $to;
    }

    // The list of what happened, for download

    public static function report(string $id): string {
        self::id($id);
        $f = self::f($id, 'log');
        if (!is_file($f)) throw new TSImportException('That import is no longer available. Please upload the file again.');
        $out = fopen('php://temp', 'w+');
        fputcsv($out, ['Old address', 'New address', 'Title', 'Result', 'Note']);
        foreach (explode("\n", ts_import_read($f)) as $line) {
            $r = json_decode($line, true);
            if (!is_array($r)) continue;
            fputcsv($out, [$r['u'] ?? '', ($r['r'] ?? '') === 'imported' && ($r['s'] ?? '') !== '' ? ts_abs((string) $r['s']) : '', $r['t'] ?? '', $r['r'] ?? '', $r['n'] ?? '']);
        }
        rewind($out);
        return "\xEF\xBB\xBF" . stream_get_contents($out);
    }
}

function ts_import_read(string $file): string {
    return ts_strip_guard((string) @file_get_contents($file));
}

// The admin side

function ts_admin_import_page(TSStore $store, array $seg): void {
    if (($seg[1] ?? '') === 'report') {
        try {
            $csv = TSImport::report((string) ($seg[2] ?? ''));
        } catch (TSImportException $e) {
            ts_admin_view('list', ['posts' => $store->all(), 'notice' => $e->getMessage(), 'welcome' => false], 'Posts', 404);
            return;
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="import-report-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        echo $csv;
        exit;
    }
    ts_admin_view('import', [
        'limit' => TSImport::uploadLimit(),
        'zip' => class_exists('ZipArchive'),
        'fetch' => TSImport::canFetch(),
        'dom' => class_exists('DOMDocument') && class_exists('XMLReader'),
    ], 'Import');
}

function ts_admin_import(TSStore $store): void {
    $do = (string) ($_POST['do'] ?? '');
    $job = (string) ($_POST['job'] ?? '');
    try {
        switch ($do) {
            case 'upload':
                ts_json(TSImport::upload($_FILES['file'] ?? null));
            case 'start':
                ts_json(TSImport::start($job, $_POST));
            case 'run':
                ts_json(TSImport::run($store, $job));
            case 'cancel':
                TSImport::purge($job);
                ts_json(['ok' => true]);
        }
        ts_json(['ok' => false, 'errors' => ['Unknown action']], 400);
    } catch (TSImportException $e) {
        ts_json(['ok' => false, 'errors' => [$e->getMessage()]], 422);
    } catch (Throwable $e) {
        ts_log('Import: ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
        ts_json(['ok' => false, 'errors' => ['The import hit a problem: ' . $e->getMessage()]], 500);
    }
}
