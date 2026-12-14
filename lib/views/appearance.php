<?php
defined('TS_ROOT') or exit();
// Variables: $links, $posts, $m (theme manifest), $csrf
$theme = $m['name'];
$cfg = $GLOBALS['ts_cfg'];
$tags = [];
foreach ($posts as $p) foreach ((array) ($p['tags'] ?? []) as $t) $tags[$t] = ($tags[$t] ?? 0) + 1;
ksort($tags);
$boot = json_encode([
    'endpoint' => ts_url('admin/identity'), 'links' => ts_url('admin/links'), 'csrf' => $csrf,
    'avatar' => ts_avatar_url(), 'logo' => ts_logo_url(), 'banner' => ts_banner_url(), 'opts' => ts_url('admin/themeopts'),
    'items' => $links, 'base' => ts_url(''),
], JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG);
?>
<main class="list settings" id="appearance" data-boot='<?= $boot ?>'>
  <div class="list-head"><h1>Appearance</h1><a class="btn" href="<?= e(ts_url('admin')) ?>">Back to posts</a></div>
  <p class="muted">Your theme is <strong><?= e($theme) ?></strong>. Change it under <a href="<?= e(ts_url('admin/settings')) ?>">Settings</a>.</p>

  <section class="card-block">
    <h2>Your picture</h2>
    <?php if ($m['avatar'] !== ''): ?>
      <p class="muted"><?= e($m['avatar']) ?> A square picture works best; it is cropped to a square and shrunk for you.</p>
      <div id="avatar-up"></div>
    <?php else: ?>
      <p class="muted">The <strong><?= e($theme) ?></strong> theme does not show a picture of you. Themes that do will use the one you upload here, and it is kept when you switch.</p>
      <div id="avatar-up" data-off="1"></div>
    <?php endif; ?>
  </section>

  <section class="card-block">
    <h2>Site logo</h2>
    <?php if ($m['logo'] !== ''): ?>
      <p class="muted"><?= e($m['logo']) ?> A PNG with a transparent background looks best. It is shrunk to fit.</p>
    <?php else: ?>
      <p class="muted">The <strong><?= e($theme) ?></strong> theme shows your blog name instead of a logo. Themes that support a logo will use the one you upload here.</p>
    <?php endif; ?>
    <div id="logo-up"<?= $m['logo'] === '' ? ' data-off="1"' : '' ?>></div>
  </section>

  <?php if ($m['options']): ?>
  <section class="card-block" id="theme-options">
    <h2>Theme options</h2>
    <p class="muted">Choices the <strong><?= e($theme) ?></strong> theme offers. They apply as soon as you save.</p>
    <form id="opt-form" novalidate>
      <?php foreach ($m['options'] as $k => $o): ?>
      <div class="field"><span class="lbl"><?= e($o['label']) ?></span>
        <?php if ($o['desc'] !== ''): ?><small class="muted"><?= e($o['desc']) ?></small><?php endif; ?>
        <div data-plugin-select class="manual" id="sel-opt-<?= e($k) ?>"><select name="<?= e($k) ?>">
          <?php $cur = ts_theme_option($k); foreach ($o['choices'] as $v => $label): ?><option value="<?= e((string) $v) ?>"<?= (string) $v === $cur ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div></div>
      <?php endforeach; ?>
      <div class="btn-row"><button type="submit" class="btn primary">Save options</button></div>
    </form>
  </section>
  <?php endif; ?>

  <?php if ($m['banner'] !== ''): ?>
  <section class="card-block">
    <h2>Banner picture</h2>
    <p class="muted"><?= e($m['banner']) ?> A wide, dark or soft picture works best. It is shrunk to at most 2000 pixels wide.</p>
    <div id="banner-up"></div>
  </section>
  <?php endif; ?>

  <section class="card-block" id="links">
    <h2>Links</h2>
    <p class="muted">A link gives a page, a topic, another address on this server or another website a short address on your blog, like <code><?= e(ts_url('docs')) ?></code>. Visitors who open it are sent on to the real place. Tick “Show in the menu” to add it to your site’s menu next to your pages. Drag to change the order.</p>
    <ul class="rows links" id="link-rows" data-plugin-sortable data-plugin-options='{"handle":".grip","idAttr":"data-id"}' <?= $links ? '' : 'hidden' ?>></ul>
    <p class="empty-note muted" id="link-empty"<?= $links ? ' hidden' : '' ?>>No links yet.</p>
    <div><button type="button" class="btn" id="link-add"><i class="fas fa-plus"></i> Add a link</button></div>

    <form id="link-form" class="subform" hidden novalidate>
      <h3 id="link-form-title">New link</h3>
      <input type="hidden" name="id" value="">
      <div class="grid2">
        <label>Name <small class="muted">(what visitors see)</small><input type="text" name="title" maxlength="60" required></label>
        <label>Short address <small class="muted">(leave empty to make one)</small>
          <span class="slug"><i><?= e(rtrim(ts_url(''), '/')) ?>/</i><input type="text" name="slug" maxlength="80" placeholder="docs"></span></label>
      </div>
      <div class="field"><span class="lbl" id="lbl-lk">Goes to</span>
        <div data-plugin-select class="manual" id="sel-kind"><select name="kind">
          <?php foreach (TS_LINK_KINDS as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === 'url' ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div></div>
      <div class="field" data-kind="post" hidden><span class="lbl">Which one</span>
        <div data-plugin-select class="manual" id="sel-post"><select name="value_post">
          <?php foreach ($posts as $p): ?><option value="<?= e($p['slug']) ?>"><?= e(($p['type'] ?? 'post') === 'page' ? 'Page: ' : '') . e($p['title']) ?></option><?php endforeach; ?>
        </select></div></div>
      <div class="field" data-kind="tag" hidden><span class="lbl">Which topic</span>
        <?php if ($tags): ?><div data-plugin-select class="manual" id="sel-tag"><select name="value_tag"><?php foreach ($tags as $t => $n): ?><option value="<?= e($t) ?>"><?= e($t) ?> (<?= (int) $n ?>)</option><?php endforeach; ?></select></div>
        <?php else: ?><input type="text" name="value_tag" placeholder="topic"><?php endif; ?></div>
      <label data-kind="path" hidden>Address on this server <small class="muted">starts with a slash, like /shop/ or /files/menu.pdf</small><input type="text" name="value_path" maxlength="300" placeholder="/shop/"></label>
      <label data-kind="url">Website address <small class="muted">starts with https://</small><input type="url" name="value_url" maxlength="300" placeholder="https://example.com"></label>
      <div class="grid2">
        <div class="field"><span class="lbl">Redirect type</span>
          <div data-plugin-select class="manual" id="sel-code"><select name="code"><option value="302" selected>Temporary (302), can be changed later</option><option value="301">Permanent (301), search engines move to the new address</option></select></div></div>
        <div>
          <label class="check"><input type="checkbox" name="nav" value="1"><span>Show in the menu</span></label>
          <label class="check"><input type="checkbox" name="blank" value="1"><span>Open in a new tab (menu only)</span></label>
        </div>
      </div>
      <p class="alert" id="link-err" role="alert" hidden></p>
      <div class="btn-row"><button type="submit" class="btn primary">Save link</button><button type="button" class="btn" id="link-cancel">Cancel</button></div>
    </form>
  </section>
</main>
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
<script src="<?= e(ts_file_v('assets/admin/jquery.min.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/namespace.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.dialog.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.select.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.imageupload.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.sortable.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/prompts.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/appearance.js')) ?>"></script>
