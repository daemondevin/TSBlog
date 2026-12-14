<?php
defined('TS_ROOT') or exit();
// Variables: $subs, $members, $csrf
$tab = ($_GET['show'] ?? '') === 'members' ? 'members' : 'subscribers';
?>
<main class="list audience" id="audience" data-endpoint="<?= e(ts_url('admin/audience')) ?>" data-csrf="<?= e($csrf) ?>">
  <div class="list-head"><h1>Audience</h1><a class="btn" href="<?= e(ts_url('admin')) ?>">Back to posts</a></div>
  <nav class="tabs" aria-label="Audience">
    <a href="<?= e(ts_url('admin/audience')) ?>"<?= $tab === 'subscribers' ? ' class="on" aria-current="page"' : '' ?>>Newsletter <span class="muted"><?= count($subs) ?></span></a>
    <a href="<?= e(ts_url('admin/audience', ['show' => 'members'])) ?>"<?= $tab === 'members' ? ' class="on" aria-current="page"' : '' ?>>Readers with accounts <span class="muted"><?= count($members) ?></span></a>
  </nav>

  <?php if ($tab === 'subscribers'): ?>
    <p class="muted">People who signed up with a Newsletter widget. The blog collects the addresses; it does not send email. Export the list to use it with your mailing service.</p>
    <?php if ($subs): ?>
      <div class="btn-row"><a class="btn" href="<?= e(ts_url('admin/audience/export')) ?>"><i class="fas fa-download"></i> Download as CSV</a></div>
      <ul class="rows" data-do="subscriber">
        <?php foreach (array_reverse($subs) as $s): ?>
        <li data-id="<?= (int) $s['id'] ?>"><span class="who"><?= e($s['email']) ?></span><span class="muted when"><?= e($s['date']) ?></span><button type="button" class="btn warn" data-remove>Remove</button></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <div class="empty-state"><p>No subscribers yet. Add a Newsletter widget under <a href="<?= e(ts_url('admin/widgets')) ?>">Widgets</a>.</p></div>
    <?php endif; ?>
  <?php else: ?>
    <?php if (!TSMembers::enabled()): ?><p class="alert">Reader accounts are off, so nobody can sign up or sign in. Turn them on under <a href="<?= e(ts_url('admin/settings')) ?>">Settings</a>.</p><?php endif; ?>
    <?php if ($members): ?>
      <ul class="rows" data-do="member">
        <?php foreach (array_reverse($members) as $m): ?>
        <li data-id="<?= (int) $m['id'] ?>"><?= TSMembers::avatar($m, 'adm-av') ?><span class="who"><strong><?= e($m['name']) ?></strong> <span class="muted"><?= e($m['email']) ?></span></span><span class="muted when">Joined <?= e($m['created']) ?></span><button type="button" class="btn warn" data-remove>Remove</button></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <div class="empty-state"><p>No readers have signed up yet.</p></div>
    <?php endif; ?>
  <?php endif; ?>
</main>
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
<script src="<?= e(ts_file_v('assets/admin/jquery.min.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/namespace.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/themestrap/themestrap.plugin.dialog.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/prompts.js')) ?>"></script>
<script src="<?= e(ts_file_v('assets/admin/audience.js')) ?>"></script>
