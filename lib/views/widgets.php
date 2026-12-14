<?php
defined('TS_ROOT') or exit();
// Variables: $m (theme manifest), $csrf
$m = isset($m) && is_array($m) ? $m : [];
$m['areas'] = isset($m['areas']) ? $m['areas'] : [];
$m['name'] = isset($m['name']) ? $m['name'] : 'this theme';
$m['darkmode'] = !empty($m['darkmode']);
$types = TSWidgets::types();
$boot = json_encode([
  'endpoint' => ts_url('admin/widgets'),
  'csrf' => $csrf ?? '',
  'types' => $types,
  'areas' => TSWidgets::areas(),
  'siteArea' => TSWidgets::SITE,
  'show' => TSWidgets::SHOW,
  'data' => (object) TSWidgets::load()['areas'],
  'members' => TSMembers::enabled(),
  'comments' => TSComments::enabled(),
  'analytics' => TSAnalytics::enabled(),
  'render' => ts_url('admin/render'),
  'darkmode' => !empty($m['darkmode']),
], JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG);
?>
<main class="list widgets-page" id="widgets" data-boot='<?= $boot ?>'>
  <div class="list-head">
    <h1>Widgets</h1>
    <div class="btn-row"><a class="btn" href="<?= e(ts_url('admin')) ?>">Back to posts</a><button type="button" class="btn primary" id="w-save">Save widgets</button></div>
  </div>
  <?php if ($m['areas']): ?>
    <p class="muted">Widgets are small blocks that fill the areas of your theme, <strong><?= e($m['name']) ?></strong>: <?= e(implode(', ', array_map('strtolower', $m['areas']))) ?>. Add one, fill it in, drag it where you want it and save. They stay put when you change theme, as long as the new theme has an area with the same name.</p>
  <?php else: ?>
    <p class="alert">The <strong><?= e($m['name']) ?></strong> theme has no places for widgets, so the widgets you add below will not show on the page. Themes that have a sidebar or footer widgets do. The “Every page” area below still works with this theme.</p>
  <?php endif; ?>
  <p class="alert" id="w-err" role="alert" hidden></p>

  <div class="w-layout">
    <aside class="w-palette card-block" aria-label="Widgets you can add">
      <h2>Add a widget</h2>
      <div class="field"><span class="lbl" id="lbl-wa">Put it in</span>
        <div data-plugin-select class="manual" id="w-target"><select></select></div>
      </div>
      <ul class="w-types" id="w-types"></ul>
    </aside>
    <div class="w-areas" id="w-areas"></div>
  </div>
</main>
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
<script src="<?= e(ts_file_v('assets/admin/jquery.min.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/namespace.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.toolbar.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.dialog.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.markdown.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.select.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.numberinput.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.markdowneditor.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.sortable.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/prompts.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/widgets.js')) ?>"></script>