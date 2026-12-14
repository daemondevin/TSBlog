<?php
defined('TS_ROOT') or exit;
// Readers: newsletter subscribers and optional reader accounts.
//
// Subscribers are just email addresses collected by the Newsletter widget. The blog does not send mail itself:
// export the list from the admin and use it with your mailing service.
// Accounts let a reader sign in, keep a profile (name, short bio, picture) and have their details filled into
// the comment form. There is no email verification, because most hosts cannot send mail, so accounts carry no
// special trust: comments still follow the comment setting, and the owner can remove any account.

final class TSSubscribers
{
    public const MAX = 20000;

    public static function all(): array { return array_values((array) (ts_data_read('subscribers')['items'] ?? [])); }
    public static function count(): int { return count(self::all()); }

    // Adds an address. Returns 'ok', 'bad' (not an email address) or 'full'. An address already on the list is also 'ok'.
    public static function add(string $email, string $source = ''): string
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'bad';
        return ts_data_update('subscribers', function (&$d) use ($email, $source) {
            $d['items'] = array_values((array) ($d['items'] ?? []));
            $d['next'] = (int) ($d['next'] ?? 1);
            foreach ($d['items'] as $it) if ($it['email'] === $email) return 'ok';
            if (count($d['items']) >= self::MAX) return 'full';
            $d['items'][] = ['id' => $d['next']++, 'email' => $email, 'date' => date('Y-m-d H:i'), 'source' => preg_replace('/[^a-z0-9]/', '', $source)];
            return 'ok';
        });
    }

    public static function remove(int $id): bool
    {
        return (bool) ts_data_update('subscribers', function (&$d) use ($id) {
            $before = count((array) ($d['items'] ?? []));
            $d['items'] = array_values(array_filter((array) ($d['items'] ?? []), fn($it) => (int) $it['id'] !== $id));
            return count($d['items']) < $before;
        });
    }

    // CSV for the admin. Cells that start with = + - @ are prefixed so a spreadsheet never runs them as formulas.
    public static function csv(): void
    {
        $out = fopen('php://output', 'w');
        fputcsv($out, ['email', 'subscribed']);
        foreach (self::all() as $it) fputcsv($out, [preg_match('/^[=+\-@]/', $it['email']) ? "'" . $it['email'] : $it['email'], $it['date']]);
        fclose($out);
    }
}

final class TSMembers
{
    private static ?array $me = null;
    private static bool $meDone = false;

    public static function enabled(): bool { return ts_cfg('members', 'off') === 'open'; }
    public static function all(): array { return array_values((array) (ts_data_read('members')['items'] ?? [])); }

    public static function find(int $id): ?array
    {
        foreach (self::all() as $m) if ((int) $m['id'] === $id) return $m;
        return null;
    }

    public static function current(): ?array
    {
        if (self::$meDone) return self::$me;
        self::$meDone = true;
        if (!ts_session() || empty($_SESSION['member'])) return null;
        return self::$me = self::find((int) $_SESSION['member']);
    }

    public static function messages(): array
    {
        return [
            'in' => 'Welcome back.', 'out' => 'You are signed out.', 'created' => 'Your account is ready.', 'saved' => 'Saved.',
            'bad' => 'That email and password do not match.', 'email' => 'Please enter a valid email address.', 'name' => 'Please enter a name of 2 to 40 characters.',
            'short' => 'Please use at least 8 characters for your password.', 'taken' => 'There is already an account with that email address.',
            'rate' => 'Too many attempts. Please wait a few minutes and try again.', 'token' => 'Your page was out of date. Please reload it and try again.',
            'closed' => 'New accounts are not being accepted right now.', 'pw' => 'Your current password is not right.', 'image' => 'That picture could not be used.',
            'match' => 'The two passwords do not match.',
        ];
    }

    // Returns a message code. 'created' and 'in' mean the visitor is now signed in.
    public static function register(string $name, string $email, string $pw, string $pw2): string
    {
        if (!self::enabled()) return 'closed';
        if (!ts_rate('mreg', 5, 3600)) return 'rate';
        $name = trim(preg_replace('/\s+/', ' ', strip_tags($name)));
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) return 'name';
        if ($email === '' || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'email';
        if (strlen($pw) < 8) return 'short';
        if ($pw !== $pw2) return 'match';
        $id = ts_data_update('members', function (&$d) use ($name, $email, $pw) {
            $d['items'] = array_values((array) ($d['items'] ?? []));
            $d['next'] = (int) ($d['next'] ?? 1);
            foreach ($d['items'] as $m) if ($m['email'] === $email) return 0;
            $id = $d['next']++;
            $d['items'][] = ['id' => $id, 'email' => $email, 'name' => $name, 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'bio' => '', 'avatar' => '', 'created' => date('Y-m-d H:i')];
            return $id;
        });
        if (!$id) return 'taken';
        self::start($id);
        return 'created';
    }

    public static function login(string $email, string $pw): string
    {
        if (!ts_rate('mlogin', 10, 900)) return 'rate';
        $email = mb_strtolower(trim($email));
        $found = null;
        foreach (self::all() as $m) if ($m['email'] === $email) $found = $m;
        // Check a hash even when there is no such account, so the answer takes the same time
        $ok = password_verify($pw, $found['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuK6mG5R5r4pD2e3YyQ9m0Zk2Qe5dX9Xe');
        if (!$found || !$ok) return 'bad';
        self::start((int) $found['id']);
        return 'in';
    }

    private static function start(int $id): void
    {
        ts_session(true);
        session_regenerate_id(true);
        $_SESSION['member'] = $id;
        self::$meDone = false;
    }

    public static function logout(): void
    {
        if (ts_session()) unset($_SESSION['member']);
        self::$meDone = false; self::$me = null;
    }

    // Changes the signed in member. $in: name, bio. $file: an uploaded picture or null. Returns a message code.
    public static function update(int $id, array $in, ?array $file, bool $removePic): string
    {
        $name = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($in['name'] ?? ''))));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) return 'name';
        $bio = mb_substr(trim(preg_replace("/[ \t]+/", ' ', strip_tags((string) ($in['bio'] ?? '')))), 0, 300);
        $pic = null; $oldPic = '';
        $me = self::find($id);
        if (!$me) return 'bad';
        if ($file && ($file['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
            [$pic, $err] = ts_image_save($file, 'members', 'm' . $id, 'square', 256);
            if ($err !== '') return 'image';
        } elseif ($removePic) $pic = '';
        $oldPic = (string) $me['avatar'];
        ts_data_update('members', function (&$d) use ($id, $name, $bio, $pic) {
            foreach ($d['items'] as &$m) if ((int) $m['id'] === $id) { $m['name'] = $name; $m['bio'] = $bio; if ($pic !== null) $m['avatar'] = $pic; }
        });
        if ($pic !== null && $oldPic !== '') ts_image_forget($oldPic);
        self::$meDone = false;
        return 'saved';
    }

    public static function setPassword(int $id, string $current, string $new, string $again): string
    {
        $me = self::find($id);
        if (!$me || !password_verify($current, $me['hash'])) return 'pw';
        if (strlen($new) < 8) return 'short';
        if ($new !== $again) return 'match';
        ts_data_update('members', function (&$d) use ($id, $new) { foreach ($d['items'] as &$m) if ((int) $m['id'] === $id) $m['hash'] = password_hash($new, PASSWORD_DEFAULT); });
        return 'saved';
    }

    public static function remove(int $id): bool
    {
        $m = self::find($id);
        if (!$m) return false;
        ts_data_update('members', function (&$d) use ($id) { $d['items'] = array_values(array_filter((array) $d['items'], fn($x) => (int) $x['id'] !== $id)); });
        if ($m['avatar'] !== '') ts_image_forget((string) $m['avatar']);
        return true;
    }

    public static function avatar(array $m, string $class = 'ts-w-av'): string
    {
        $GLOBALS['ts_need_css'] = true;
        if ($m['avatar'] !== '' && is_file(TS_ROOT . '/' . $m['avatar'])) {
            return '<span class="' . e($class) . ' ts-has-pic"><img class="ts-pic" src="' . e(ts_file_v($m['avatar'])) . '" alt=""></span>';
        }
        return '<span class="' . e($class) . '" aria-hidden="true">' . e(mb_strtoupper(mb_substr($m['name'], 0, 1))) . '</span>';
    }

    // The Reader account widget
    public static function widget(bool $adminLink): string
    {
        $admin = $adminLink ? '<p class="ts-w-note"><a href="' . e(ts_url('admin')) . '">Owner sign in</a></p>' : '';
        if (!self::enabled()) return $admin;
        $me = self::current();
        if ($me) {
            return self::avatar($me) . '<p class="ts-w-name">' . e($me['name']) . '</p>'
                . '<p class="ts-w-note"><a href="' . e(ts_url('account')) . '">Your profile</a></p>'
                . '<form class="ts-form" method="post" action="' . e(ts_url('account/logout')) . '"><input type="hidden" name="_csrf" value="' . e(ts_csrf()) . '"><button class="ts-btn ts-btn-quiet" type="submit">Sign out</button></form>' . $admin;
        }
        return '<form class="ts-form" method="post" action="' . e(ts_url('account/login')) . '" data-ts-ajax data-ts-kind="login">'
            . '<input type="hidden" name="token" value="' . e(ts_form_token('member')) . '">'
            . '<label class="ts-sr" for="ts-le">Email</label><input class="ts-in" id="ts-le" type="email" name="email" placeholder="Email" required autocomplete="email">'
            . '<label class="ts-sr" for="ts-lp">Password</label><input class="ts-in" id="ts-lp" type="password" name="password" placeholder="Password" required autocomplete="current-password">'
            . '<button class="ts-btn ts-btn-block" type="submit">Sign in</button><p class="ts-msg" role="status" aria-live="polite"></p></form>'
            . '<p class="ts-w-note"><a href="' . e(ts_url('account')) . '">Create an account</a></p>' . $admin;
    }
}

// Public routes for readers: /subscribe and /account/*. Returns after answering; the caller exits.
function ts_front_readers(array $seg, TSStore $store): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $first = $seg[0] ?? '';
    $json = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $back = static function (string $fallback): string {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $host = (string) parse_url(ts_cfg('url'), PHP_URL_HOST);
        return $ref !== '' && parse_url($ref, PHP_URL_HOST) === $host ? preg_replace('/[?&](sub|m)=[a-z]+/', '', strtok($ref, '#')) : $fallback;
    };

    if ($first === 'subscribe') {
        if ($method !== 'POST') ts_redirect(ts_url());
        $code = 'ok';
        if (trim((string) ($_POST['website'] ?? '')) !== '') $code = 'ok';              // a bot filled the trap field: pretend it worked
        elseif (!ts_form_token_ok('subscribe', (string) ($_POST['token'] ?? ''))) $code = 'token';
        elseif (!ts_rate('subscribe', 6, 600)) $code = 'rate';
        else { try { $r = TSSubscribers::add((string) ($_POST['email'] ?? ''), (string) ($_POST['source'] ?? '')); $code = $r === 'ok' ? 'ok' : ($r === 'bad' ? 'email' : 'closed'); } catch (Throwable $e) { ts_log($e->getMessage()); $code = 'closed'; } }
        $msgs = TSMembers::messages() + ['ok' => 'Thank you, you are on the list.', 'closed' => 'Sorry, signing up is not possible right now.'];
        if ($json) ts_json(['ok' => $code === 'ok', 'message' => $msgs[$code] ?? $msgs['closed']], $code === 'ok' ? 200 : 422);
        ts_redirect($back(ts_url()) . (strpos($back(ts_url()), '?') === false ? '?' : '&') . 'sub=' . ($code === 'ok' ? 'ok' : 'no'));
    }

    // /account
    $msgs = TSMembers::messages();
    $sub = $seg[1] ?? '';
    if ($method === 'POST') {
        $code = 'token';
        $me = TSMembers::current();
        $tokenOk = ts_form_token_ok('member', (string) ($_POST['token'] ?? ''));
        if (!TSMembers::enabled() && $sub !== 'logout') $code = 'closed';
        elseif ($sub === 'login' && $tokenOk) $code = TSMembers::login((string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
        elseif ($sub === 'register' && $tokenOk && trim((string) ($_POST['website'] ?? '')) === '') $code = TSMembers::register((string) ($_POST['name'] ?? ''), (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''), (string) ($_POST['confirm'] ?? ''));
        elseif ($sub === 'logout' && ts_csrf_ok()) { TSMembers::logout(); $code = 'out'; }
        elseif ($me && ts_csrf_ok()) {
            if ($sub === 'profile') $code = TSMembers::update((int) $me['id'], $_POST, $_FILES['picture'] ?? null, !empty($_POST['remove_picture']));
            elseif ($sub === 'password') $code = TSMembers::setPassword((int) $me['id'], (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
        }
        $good = in_array($code, ['in', 'out', 'created', 'saved'], true);
        if ($json) ts_json(['ok' => $good, 'message' => $msgs[$code] ?? $msgs['token'], 'redirect' => $good ? ts_url('account') : null], $good ? 200 : 422);
        ts_redirect(ts_url('account', ['m' => $code]));
    }

    $me = TSMembers::current();
    $m = (string) ($_GET['m'] ?? '');
    $vars = ['member' => $me, 'enabled' => TSMembers::enabled(), 'msg' => isset($msgs[$m]) ? $msgs[$m] : '', 'good' => in_array($m, ['in', 'out', 'created', 'saved'], true),
        'token' => ts_form_token('member'), 'csrf' => $me ? ts_csrf() : ''];
    ts_send(ts_page('account', $vars, ['title' => ($me ? 'Your profile' : 'Account') . ' · ' . ts_cfg('title'), 'noindex' => true]), 'text/html; charset=utf-8', 200, false);
}
