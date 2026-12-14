<?php defined('TS_ROOT') or exit;
// Reader account page, shown inside the theme's layout. Variables: $member, $enabled, $msg, $good, $token, $csrf
$GLOBALS['ts_need_css'] = true;
$act = fn(string $p) => e(ts_url('account/' . $p));
?>
<div class="ts-page ts-account">
  <h1><?= $member ? 'Your profile' : 'Account' ?></h1>
<?php if ($msg !== ''): ?><p class="ts-flash <?= $good ? 'ts-ok' : 'ts-bad' ?>" role="status"><?= e($msg) ?></p><?php endif; ?>
<?php if ($member): ?>
  <div class="ts-card">
    <div class="ts-who"><?= TSMembers::avatar($member, 'ts-w-av ts-w-av-lg') ?><div><strong><?= e($member['name']) ?></strong><br><small><?= e($member['email']) ?></small></div></div>
    <form method="post" action="<?= $act('profile') ?>" enctype="multipart/form-data">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
      <label class="ts-label">Name<input class="ts-in" type="text" name="name" value="<?= e($member['name']) ?>" maxlength="40" required></label>
      <label class="ts-label">About you <small>(up to 300 characters)</small><textarea class="ts-in" name="bio" rows="3" maxlength="300"><?= e($member['bio']) ?></textarea></label>
      <label class="ts-label">Picture<input class="ts-in" type="file" name="picture" accept="image/jpeg,image/png,image/gif,image/webp"></label>
<?php if ($member['avatar'] !== ''): ?>      <label class="ts-check"><input type="checkbox" name="remove_picture" value="1"> Remove my picture</label>
<?php endif; ?>
      <button class="ts-btn" type="submit">Save</button>
    </form>
  </div>
  <div class="ts-card">
    <h2>Change password</h2>
    <form method="post" action="<?= $act('password') ?>">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
      <label class="ts-label">Current password<input class="ts-in" type="password" name="current" autocomplete="current-password" required></label>
      <label class="ts-label">New password<input class="ts-in" type="password" name="new" minlength="8" autocomplete="new-password" required></label>
      <label class="ts-label">New password again<input class="ts-in" type="password" name="confirm" minlength="8" autocomplete="new-password" required></label>
      <button class="ts-btn" type="submit">Change password</button>
    </form>
  </div>
  <form method="post" action="<?= $act('logout') ?>"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button class="ts-btn ts-btn-quiet" type="submit">Sign out</button></form>
<?php elseif (!$enabled): ?>
  <p>Reader accounts are not turned on for this blog.</p>
<?php else: ?>
  <div class="ts-cols">
    <div class="ts-card">
      <h2>Sign in</h2>
      <form method="post" action="<?= $act('login') ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label class="ts-label">Email<input class="ts-in" type="email" name="email" autocomplete="email" required></label>
        <label class="ts-label">Password<input class="ts-in" type="password" name="password" autocomplete="current-password" required></label>
        <button class="ts-btn" type="submit">Sign in</button>
      </form>
    </div>
    <div class="ts-card" id="register">
      <h2>Create an account</h2>
      <form method="post" action="<?= $act('register') ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="ts-trap" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <label class="ts-label">Name<input class="ts-in" type="text" name="name" maxlength="40" autocomplete="name" required></label>
        <label class="ts-label">Email <small>(never shown)</small><input class="ts-in" type="email" name="email" autocomplete="email" required></label>
        <label class="ts-label">Password<input class="ts-in" type="password" name="password" minlength="8" autocomplete="new-password" required></label>
        <label class="ts-label">Password again<input class="ts-in" type="password" name="confirm" minlength="8" autocomplete="new-password" required></label>
        <button class="ts-btn" type="submit">Create account</button>
      </form>
      <p class="ts-w-note">An account lets you keep a profile and fills in the comment form for you. There is no password reset by email, so choose one you will remember.</p>
    </div>
  </div>
<?php endif; ?>
</div>
