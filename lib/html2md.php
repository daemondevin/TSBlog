<?php
defined('TS_ROOT') or exit;
// HTML to Markdown for imported posts. It writes the Markdown that lib/markdown.php understands, nothing more:
// headings, paragraphs, emphasis, links, pictures, lists, quotes, code, tables and rules. Anything else (scripts,
// forms, styles, unknown widgets) is dropped and the text inside it is kept. Text is escaped, so a stray "<script>"
// in an old post can never become live HTML, even when "Allow raw HTML" is switched on.

final class TSHtmlToMd
{
    private const BR = "\x03";  // a line break inside a paragraph, settled when the whole text is done
    private const NL = "\x06";  // a line break inside a code block, kept apart so blank lines in code survive

    private string $base;
    private array $images = [];

    private function __construct(string $base)
    {
        $this->base = rtrim($base, '/');
    }

    // Returns ['md' => Markdown text, 'images' => every picture address found]
    // $base is the address of the old blog, used to complete relative links. $autop is for WordPress, which stores
    // paragraphs as blank lines instead of <p> tags.
    public static function convert(string $html, string $base = '', bool $autop = false): array
    {
        $c = new self($base);
        $md = $c->run($html, $autop);
        return ['md' => $md, 'images' => array_values(array_unique($c->images))];
    }

    // Comment text: plain text with line breaks, links turned into words (comments are plain text on this blog)
    public static function plain(string $html): string
    {
        $h = str_replace(["\r\n", "\r"], "\n", $html);
        $h = preg_replace('#<br\s*/?>#i', "\n", $h) ?? $h;
        $h = preg_replace('#</(p|div|li|blockquote|h[1-6])>#i', "\n\n", $h) ?? $h;
        $h = preg_replace_callback('#<a\b[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', function ($m) {
            $t = trim(strip_tags($m[3]));
            $u = trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($t === '') return $u;
            $host = (string) parse_url($u, PHP_URL_HOST);
            if (preg_match('#^https?://#i', $t) || ($host !== '' && stripos($t, $host) !== false) || !preg_match('#^https?://#i', $u)) return $t;
            return $t . ' (' . $u . ')';
        }, $h) ?? $h;
        $h = strip_tags($h);
        $h = html_entity_decode($h, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $h = str_replace("\xC2\xA0", ' ', $h);
        $h = preg_replace('/[ \t]+/', ' ', $h) ?? $h;
        $h = preg_replace('/ ?\n ?/', "\n", $h) ?? $h;
        $h = preg_replace('/\n{3,}/', "\n\n", $h) ?? $h;
        return trim($h);
    }

    // A readable address for a supported video or music player, or '' when the address is not one of them
    public static function playerLink(string $src): string
    {
        $r = TSMedia::resolve('video', [$src]);
        if (!$r) return '';
        if ($r['kind'] !== 'iframe') return $src;
        $s = $r['src'];
        switch ($r['provider']) {
            case 'youtube':
                return preg_match('#/embed/([\w-]{11})#', $s, $m) ? 'https://www.youtube.com/watch?v=' . $m[1] : '';
            case 'vimeo':
                return preg_match('#/video/(\d+)#', $s, $m) ? 'https://vimeo.com/' . $m[1] : '';
            case 'codepen':
                return preg_match('#codepen\.io/([\w-]+)/embed/(\w+)#', $s, $m) ? 'https://codepen.io/' . $m[1] . '/pen/' . $m[2] : '';
            case 'soundcloud':
                return preg_match('#[?&]url=([^&]+)#', $s, $m) ? rawurldecode($m[1]) : '';
            case 'spotify':
                return str_replace('/embed/', '/', $s);
        }
        return '';
    }

    // Steps

    private function run(string $html, bool $autop): string
    {
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $html = preg_replace('/<!--\s*more\b[^>]*-->/i', '<tsmore></tsmore>', $html) ?? $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;
        $html = self::shortcodes($html);
        if ($autop) $html = self::autop($html);
        if (trim($html) === '') return '';

        $dom = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $dom->getElementsByTagName('body')->item(0);
        if (!$root) return '';

        $out = $this->kids($root);
        $out = preg_replace('/[ \t]*\x03[ \t]*(?=\n\n|\z)/', '', $out) ?? $out;       // a break at the end of a block means nothing
        $out = preg_replace('/(?<=\n\n|\A)[ \t]*\x03+[ \t]*/', '', $out) ?? $out;     // nor one at the start
        $out = preg_replace('/(?:[ \t]*\x03[ \t]*){2,}/', "\n\n", $out) ?? $out;      // two breaks in a row are a new paragraph
        $out = preg_replace_callback('/[ \t]*\x03[ \t]*/', fn() => "\\\n", $out) ?? $out;
        $out = preg_replace('/[ \t]+$/m', '', $out) ?? $out;
        $out = preg_replace('/\n{3,}/', "\n\n", $out) ?? $out;
        return trim(str_replace(self::NL, "\n", $out));
    }

    // WordPress shortcodes that carry text or a video address. The rest are left as plain text.
    private static function shortcodes(string $h): string
    {
        $h = preg_replace('/\[caption\b[^\]]*\](.*?)\[\/caption\]/is', '$1', $h) ?? $h;
        $h = preg_replace('/\[embed\b[^\]]*\]\s*(https?:\/\/[^\[\s]+?)\s*\[\/embed\]/i', "\n\n<p>$1</p>\n\n", $h) ?? $h;
        $h = preg_replace('/\[(?:youtube|vimeo)\s+(?:id=|url=)?["\']?(https?:\/\/[^\]\s"\']+)["\']?[^\]]*\]/i', "\n\n<p>$1</p>\n\n", $h) ?? $h;
        $h = preg_replace('/\[\/?(?:gallery|audio|video|playlist)\b[^\]]*\]/i', '', $h) ?? $h;
        return $h;
    }

    // What WordPress does when it shows a post: blank lines make paragraphs, single line breaks stay line breaks
    private static function autop(string $s): string
    {
        $keep = [];
        $s = preg_replace_callback('#<pre\b.*?</pre>#is', function ($m) use (&$keep) {
            $keep[] = $m[0];
            return "\n\n@@PRE" . (count($keep) - 1) . "@@\n\n";
        }, $s) ?? $s;
        $block = '#^\s*<(?:/?)(?:p|div|h[1-6]|ul|ol|li|table|thead|tbody|tr|td|th|blockquote|figure|figcaption|hr|section|article|aside|iframe|script|style|form|dl|dt|dd|tsmore|center)\b#i';
        $parts = preg_split('/\n\s*\n/', trim($s)) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') continue;
            $out[] = preg_match($block, $p) ? $p : '<p>' . str_replace("\n", "<br>\n", $p) . '</p>';
        }
        $s = implode("\n\n", $out);
        return preg_replace_callback('/@@PRE(\d+)@@/', fn($m) => $keep[(int) $m[1]] ?? '', $s) ?? $s;
    }

    // Walking the page

    private function kids(DOMNode $n): string
    {
        $o = '';
        foreach ($n->childNodes as $c) $o .= $this->node($c);
        return $o;
    }

    private function node(DOMNode $n): string
    {
        if ($n instanceof DOMText) return self::esc(self::space((string) $n->nodeValue));
        if (!($n instanceof DOMElement)) return '';
        $t = strtolower($n->nodeName);

        switch ($t) {
            case 'script': case 'style': case 'noscript': case 'head': case 'title': case 'meta': case 'link':
            case 'form': case 'button': case 'select': case 'textarea': case 'svg': case 'canvas': case 'template':
            case 'object': case 'embed': case 'param': case 'source': case 'track':
                return '';
            case 'br':
                return self::BR;
            case 'hr':
                return "\n\n---\n\n";
            case 'tsmore':
                return "\n\n<!--more-->\n\n";
            case 'p':
                $c = trim($this->kids($n));
                return $c === '' ? '' : "\n\n" . self::lineStart($c) . "\n\n";
            case 'h1': case 'h2': case 'h3': case 'h4': case 'h5': case 'h6':
                $c = trim(preg_replace('/[\x03\x06\n ]+/', ' ', $this->kids($n)) ?? '');
                return $c === '' ? '' : "\n\n" . str_repeat('#', (int) $t[1]) . ' ' . $c . "\n\n";
            case 'div': case 'section': case 'article': case 'main': case 'header': case 'footer': case 'aside':
            case 'center': case 'address': case 'details': case 'figure': case 'dl': case 'dd': case 'summary': case 'nav':
                return "\n\n" . $this->kids($n) . "\n\n";
            case 'dt':
                $c = trim($this->kids($n));
                return $c === '' ? '' : "\n\n**" . $c . "**\n\n";
            case 'figcaption':
                $c = trim(preg_replace('/[\x03\x06\n ]+/', ' ', $this->kids($n)) ?? '');
                return $c === '' ? '' : "\n\n*" . $c . "*\n\n";
            case 'strong': case 'b':
                return $this->wrap($this->kids($n), '**');
            case 'em': case 'i': case 'cite': case 'dfn':
                return $this->wrap($this->kids($n), '*');
            case 'del': case 's': case 'strike':
                return $this->wrap($this->kids($n), '~~');
            case 'code': case 'kbd': case 'samp': case 'tt':
                return $this->inlineCode($n);
            case 'pre':
                return $this->codeBlock($n);
            case 'blockquote':
                $c = trim(preg_replace('/\n{3,}/', "\n\n", $this->kids($n)) ?? '');
                if ($c === '') return '';
                return "\n\n" . $this->prefix($c, '> ', '> ') . "\n\n";
            case 'ul':
                return $this->listOf($n, false);
            case 'ol':
                return $this->listOf($n, true);
            case 'li':
                return $this->kids($n);
            case 'input':
                return strtolower($n->getAttribute('type')) === 'checkbox' ? ($n->hasAttribute('checked') ? '[x] ' : '[ ] ') : '';
            case 'table':
                return $this->table($n);
            case 'a':
                return $this->link($n);
            case 'img':
                return $this->image($n);
            case 'iframe':
                $link = self::playerLink($this->abs(trim($n->getAttribute('src') ?: $n->getAttribute('data-src'))));
                return $link === '' ? '' : "\n\n" . $link . "\n\n";
            case 'video': case 'audio':
                $src = trim($n->getAttribute('src'));
                if ($src === '') {
                    foreach ($n->getElementsByTagName('source') as $s) { $src = trim($s->getAttribute('src')); if ($src !== '') break; }
                }
                $src = $this->abs($src);
                return $src !== '' && TSMedia::resolve('video', [$src]) ? "\n\n" . $src . "\n\n" : '';
        }
        return $this->kids($n);
    }

    // Emphasis marks go around the words, with any spaces left outside them
    private function wrap(string $c, string $mark): string
    {
        if (trim($c, " \n\x03\x06") === '') return $c;
        if (!preg_match('/^(\s*)(.*?)(\s*)$/s', $c, $x) || strpos($x[2], "\n\n") !== false) return $c;
        return $x[1] . $mark . $x[2] . $mark . $x[3];
    }

    private function inlineCode(DOMElement $n): string
    {
        $c = trim(str_replace("\n", ' ', $this->rawText($n)));
        if ($c === '') return '';
        $f = '`';
        while (strpos($c, $f) !== false) $f .= '`';
        $pad = ($c[0] === '`' || substr($c, -1) === '`') ? ' ' : '';
        return $f . $pad . $c . $pad . $f;
    }

    private function codeBlock(DOMElement $n): string
    {
        $code = rtrim($this->rawText($n), "\n");
        if (trim($code) === '') return '';
        $cls = $n->getAttribute('class');
        foreach ($n->getElementsByTagName('code') as $c) { $cls .= ' ' . $c->getAttribute('class'); break; }
        $lang = '';
        if (preg_match('/(?:language|lang)-([\w+#.-]+)/i', $cls, $m) || preg_match('/brush:\s*([\w+#-]+)/i', $cls, $m)) $lang = strtolower($m[1]);
        $f = '```';
        while (strpos($code, $f) !== false) $f .= '`';
        return "\n\n" . str_replace("\n", self::NL, $f . $lang . "\n" . $code . "\n" . $f) . "\n\n";
    }

    // The text of an element as it is, line breaks included
    private function rawText(DOMNode $n): string
    {
        $o = '';
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) $o .= $c->nodeValue;
            elseif ($c instanceof DOMElement) $o .= strtolower($c->nodeName) === 'br' ? "\n" : $this->rawText($c);
        }
        return str_replace("\xC2\xA0", ' ', $o);
    }

    private function link(DOMElement $n): string
    {
        $href = trim($n->getAttribute('href'));
        $imgs = $n->getElementsByTagName('img');
        // A picture that links to a bigger copy of itself: use the bigger copy
        if ($href !== '' && $imgs->length === 1 && self::isImageUrl($href) && trim($n->textContent) === '') {
            return $this->image($imgs->item(0), $this->abs($href));
        }
        $inner = $this->kids($n);
        $url = $this->abs($href);
        if ($href === '' || $href[0] === '#' || TSMarkdown::safeUrl($url) === '') return $inner;
        $text = trim(preg_replace('/[\x03\x06\n ]+/', ' ', $inner) ?? '');
        if ($text === '') return '';
        $title = trim($n->getAttribute('title'));
        $title = $title !== '' ? ' "' . str_replace(['"', "\n"], ["'", ' '], $title) . '"' : '';
        return '[' . $text . '](' . self::url($url) . $title . ')';
    }

    private function image(DOMElement $img, ?string $override = null): string
    {
        $src = $override;
        if ($src === null) {
            foreach (['data-orig-file', 'data-full-url', 'data-src', 'data-lazy-src', 'data-original', 'src'] as $a) {
                $v = trim($img->getAttribute($a));
                if ($v !== '' && stripos($v, 'data:') !== 0) { $src = $this->abs($v); break; }
            }
        }
        if ($src === null || $src === '' || TSMarkdown::safeUrl($src, true) === '') return '';
        $alt = trim(preg_replace('/\s+/', ' ', $img->getAttribute('alt')) ?? '');
        $alt = str_replace(['[', ']', '\\', '<', '>'], ['(', ')', '/', '', ''], $alt);
        if (preg_match('#^https?://#i', $src)) $this->images[] = $src;
        return '![' . $alt . '](' . self::url($src) . ')';
    }

    // Lists

    private function listOf(DOMElement $n, bool $ordered): string
    {
        $i = $ordered ? max(1, (int) ($n->getAttribute('start') ?: 1)) : 0;
        $items = [];
        foreach ($n->childNodes as $li) {
            if (!($li instanceof DOMElement) || strtolower($li->nodeName) !== 'li') continue;
            $c = trim($this->kids($li));
            if ($c === '') continue;
            $c = preg_replace('/\n{2,}/', "\n", $c) ?? $c;
            $marker = $ordered ? ($i++) . '. ' : '- ';
            $items[] = $this->prefix($c, $marker, str_repeat(' ', strlen($marker)), false);
        }
        return $items ? "\n\n" . implode("\n", $items) . "\n\n" : '';
    }

    // Puts $first before the first line and $rest before the others. Lines inside code blocks get the same treatment.
    private function prefix(string $s, string $first, string $rest, bool $blankPrefixed = true): string
    {
        $lines = explode("\n", str_replace(self::NL, "\n", $s));
        foreach ($lines as $k => $l) {
            $p = $k === 0 ? $first : $rest;
            $lines[$k] = $l === '' && $k > 0 ? ($blankPrefixed ? rtrim($p) : '') : $p . $l;
        }
        return implode("\n", $lines);
    }

    // Tables

    private function table(DOMElement $t): string
    {
        $rows = [];
        foreach ($t->getElementsByTagName('tr') as $tr) {
            $p = $tr->parentNode;
            while ($p && !($p instanceof DOMElement && strtolower($p->nodeName) === 'table')) $p = $p->parentNode;
            if ($p !== $t) continue; // a row of a table inside this one
            $cells = [];
            foreach ($tr->childNodes as $c) {
                if ($c instanceof DOMElement && in_array(strtolower($c->nodeName), ['td', 'th'], true)) $cells[] = $this->cell($c);
            }
            if ($cells) $rows[] = $cells;
        }
        if (!$rows) return '';
        $cols = max(array_map('count', $rows));
        // One column is a layout trick (a picture with its caption underneath), not a table
        if ($cols === 1) {
            $o = '';
            foreach ($rows as $r) if ($r[0] !== '') $o .= "\n\n" . $r[0] . "\n\n";
            return $o;
        }
        $line = fn(array $r) => '| ' . implode(' | ', array_pad($r, $cols, '')) . ' |';
        $out = [$line($rows[0]), '| ' . implode(' | ', array_fill(0, $cols, '---')) . ' |'];
        foreach (array_slice($rows, 1) as $r) $out[] = $line($r);
        return "\n\n" . implode("\n", $out) . "\n\n";
    }

    private function cell(DOMElement $c): string
    {
        $s = str_replace([self::BR, self::NL, "\n"], ' ', $this->kids($c));
        $s = trim(preg_replace('/ {2,}/', ' ', $s) ?? $s);
        return str_replace('|', '\\|', $s);
    }

    // Text helpers

    private static function space(string $s): string
    {
        $s = str_replace("\xC2\xA0", ' ', $s);
        return preg_replace('/[ \t\r\n\f]+/', ' ', $s) ?? $s;
    }

    // Escapes what Markdown would otherwise read as formatting. Web addresses in the text are left as they are.
    private static function esc(string $s): string
    {
        $parts = preg_split('#(https?://[^\s<>"\')\]]+)#i', $s, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$s];
        foreach ($parts as $i => $p) {
            if ($i % 2) continue;
            $p = strtr($p, ['\\' => '\\\\', '`' => '\\`', '*' => '\\*', '[' => '\\[', ']' => '\\]', '<' => '\\<', '~~' => '\\~\\~']);
            $parts[$i] = preg_replace('/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\\\_', $p) ?? $p;
        }
        return implode('', $parts);
    }

    // A line that starts like a heading, quote, list or rule would turn into one: put a backslash in front.
    // A line break inside the paragraph (the \x03 mark) starts a line too.
    private static function lineStart(string $s): string
    {
        $s = preg_replace('/(^|\x03)([ \t]*)(#{1,6}(?=\s)|>|[+\-](?=\s))/m', '$1$2\\\\$3', $s) ?? $s;
        $s = preg_replace('/(^|\x03)([ \t]*)(\d{1,9})([.)])(?=\s)/m', '$1$2$3\\\\$4', $s) ?? $s;
        return preg_replace('/(^|\x03)([ \t]*)(-)(?=-*[ \t]*(?:\x03|$))/m', '$1$2\\\\$3', $s) ?? $s;
    }

    private static function url(string $u): string
    {
        return str_replace([' ', '(', ')', '<', '>', '"', "\n", "\t"], ['%20', '%28', '%29', '%3C', '%3E', '%22', '', ''], $u);
    }

    private static function isImageUrl(string $u): bool
    {
        return (bool) preg_match('/\.(?:jpe?g|png|gif|webp)$/i', (string) parse_url($u, PHP_URL_PATH));
    }

    // Completes an address that is relative to the old blog
    private function abs(string $u): string
    {
        $u = trim($u);
        if ($u === '' || preg_match('#^https?://#i', $u)) return $u;
        if (strpos($u, '//') === 0) return 'https:' . $u;
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $u)) return $u;
        if ($this->base === '') return $u;
        if ($u[0] === '/') return preg_replace('#^(https?://[^/]+).*$#i', '$1', $this->base) . $u;
        return $this->base . '/' . ltrim($u, './');
    }
}
