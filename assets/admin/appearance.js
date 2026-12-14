// Appearance page: picture and logo uploads (PluginImageUpload) and the links list (PluginSortable and PluginSelect)
(function ($) {
  'use strict';
  var root = document.getElementById('appearance');
  if (!root) return;
  var boot = JSON.parse(root.getAttribute('data-boot'));
  var items = boot.items || [];
  var KINDS = { post: 'A post or page', home: 'The home page', tag: 'A topic', path: 'This server', url: 'Another website' };

  function toast(msg, bad) {
    var t = document.getElementById('toast');
    t.textContent = msg; t.hidden = false; t.className = 'toast' + (bad ? ' bad' : '');
    clearTimeout(toast.t); toast.t = setTimeout(function () { t.hidden = true; }, 3500);
  }

  // Pictures
  function picker(sel, kind, shape, current, note) {
    var $el = $(sel);
    if (!$el.length) return;
    $el.themestrapPluginImageUpload({
      endpoint: boot.endpoint, csrf: boot.csrf, data: { kind: kind }, shape: shape, current: current,
      note: note, maxSize: 8 * 1024 * 1024
    });
    if ($el.attr('data-off')) $el.data('__pluginImageUpload').options.note = '';
  }
  picker('#avatar-up', 'avatar', 'circle', boot.avatar, 'Cropped to a square.');
  picker('#logo-up', 'logo', 'box', boot.logo, 'Shrunk to fit, at most 800 by 240 pixels.');
  picker('#banner-up', 'banner', 'box', boot.banner, 'Shrunk to fit, at most 2000 by 1000 pixels.');

  // Theme options
  $('#opt-form [data-plugin-select]').each(function () { $(this).themestrapPluginSelect(); });
  $('#opt-form').on('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(), f = this;
    fd.append('_csrf', boot.csrf);
    Array.prototype.forEach.call(f.elements, function (el) { if (el.name) fd.append('opt[' + el.name + ']', el.value); });
    fetch(boot.opts, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': boot.csrf } })
      .then(function (r) { return r.json(); })
      .then(function (r) { toast(r.ok ? 'Theme options saved.' : (r.errors || ['Could not save.']).join(' '), !r.ok); })
      .catch(function () { toast('Could not save.', true); });
  });

  // Links
  var $rows = $('#link-rows'), $form = $('#link-form'), $err = $('#link-err');
  var selKind = $('#sel-kind').themestrapPluginSelect().end();

  function api(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) {
      if ($.isArray(data[k])) data[k].forEach(function (v) { fd.append(k + '[]', v); }); else fd.append(k, data[k]);
    });
    fd.append('_csrf', boot.csrf);
    return fetch(boot.links, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': boot.csrf, 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, errors: ['Unexpected response from the server.'] }; }); });
  }

  function dest(l) {
    if (l.kind === 'home') return 'The home page';
    if (l.kind === 'post') return 'Post or page: ' + l.value;
    if (l.kind === 'tag') return 'Topic: ' + l.value;
    return l.value;
  }

  function render() {
    $rows.empty();
    items.forEach(function (l) {
      var $li = $('<li data-id=""></li>').attr('data-id', l.id);
      $('<button type="button" class="grip" title="Move"><i class="fas fa-grip-vertical"></i></button>').appendTo($li);
      var $m = $('<div class="lmain"></div>');
      $('<strong></strong>').text(l.title).appendTo($m);
      $('<span class="muted"></span>').text(' /' + l.slug + '  →  ' + dest(l)).appendTo($m);
      var $b = $('<span class="lbadges"></span>').appendTo($m);
      if (l.nav) $('<span class="pill live">Menu</span>').appendTo($b);
      if (l.code === 301) $('<span class="pill">301</span>').appendTo($b);
      $m.appendTo($li);
      $('<div class="cact"></div>')
        .append($('<button type="button" class="btn" data-do="edit">Edit</button>'))
        .append($('<button type="button" class="btn warn" data-do="delete">Delete</button>'))
        .appendTo($li);
      $rows.append($li);
    });
    $rows.prop('hidden', !items.length);
    $('#link-empty').prop('hidden', !!items.length);
    var inst = $rows.data('__pluginSortable');
    if (inst) inst.refresh(); else $rows.themestrapPluginSortable({ handle: '.grip' });
  }

  document.getElementById('link-rows').addEventListener('ts.sortable.sort', function (e) {
    var order = e.detail.order, by = {};
    items.forEach(function (l) { by[l.id] = l; });
    items = order.map(function (id) { return by[id]; }).filter(Boolean);
    api({ do: 'order', ids: order }).then(function (r) { toast(r.ok ? 'Order saved.' : (r.errors || ['Could not save the order.']).join(' '), !r.ok); });
  });

  function setSel(id, v) {
    var inst = $(id).data('__pluginSelect');
    if (inst && v != null && v !== '') inst.setValue(String(v));
  }

  function showKind(k) {
    $form.find('[data-kind]').each(function () { $(this).prop('hidden', $(this).attr('data-kind') !== k); });
  }

  function openForm(l) {
    $err.prop('hidden', true);
    $('#link-form-title').text(l ? 'Edit link' : 'New link');
    var f = $form[0];
    f.id.value = l ? l.id : '';
    f.title.value = l ? l.title : '';
    f.slug.value = l ? l.slug : '';
    f.nav.checked = !!(l && l.nav);
    f.blank.checked = !!(l && l.blank);
    f.value_path.value = l && l.kind === 'path' ? l.value : '';
    f.value_url.value = l && l.kind === 'url' ? l.value : '';
    if (f.value_tag && f.value_tag.tagName === 'INPUT') f.value_tag.value = l && l.kind === 'tag' ? l.value : '';
    setSel('#sel-kind', l ? l.kind : 'url');
    setSel('#sel-code', l ? l.code : 302);
    if (l && l.kind === 'post') setSel('#sel-post', l.value);
    if (l && l.kind === 'tag') setSel('#sel-tag', l.value);
    showKind(l ? l.kind : 'url');
    $form.prop('hidden', false);
    f.title.focus();
  }

  $('#sel-post,#sel-tag,#sel-code').each(function () { $(this).themestrapPluginSelect(); });
  $('#link-add').on('click', function () { openForm(null); });
  $('#link-cancel').on('click', function () { $form.prop('hidden', true); });
  $form.on('change', 'select[name=kind]', function () { showKind(this.value); });

  $rows.on('click', 'button[data-do]', function () {
    var id = $(this).closest('li').attr('data-id');
    var l = items.filter(function (x) { return x.id === id; })[0];
    if (!l) return;
    if ($(this).attr('data-do') === 'edit') return openForm(l);
    window.tsPrompt.confirm({ title: 'Delete this link?', message: 'The short address /' + l.slug + ' will stop working and it leaves the menu.', confirmLabel: 'Delete', cancelLabel: 'Keep it', danger: true })
      .then(function (yes) {
        if (!yes) return;
        api({ do: 'delete', id: id }).then(function (r) {
          if (!r.ok) return toast((r.errors || ['Could not delete.']).join(' '), true);
          items = items.filter(function (x) { return x.id !== id; });
          render(); toast('Link deleted.');
        });
      });
  });

  $form.on('submit', function (e) {
    e.preventDefault();
    var f = this, kind = f.kind.value;
    var value = kind === 'post' ? f.value_post.value : kind === 'tag' ? f.value_tag.value : kind === 'path' ? f.value_path.value : kind === 'url' ? f.value_url.value : '';
    var data = { do: 'save', id: f.id.value, title: f.title.value, slug: f.slug.value, kind: kind, value: value, code: f.code.value };
    if (f.nav.checked) data.nav = '1';
    if (f.blank.checked) data.blank = '1';
    var $btn = $form.find('button[type=submit]').prop('disabled', true);
    api(data).then(function (r) {
      $btn.prop('disabled', false);
      if (!r.ok) { $err.text((r.errors || ['Could not save.']).join(' ')).prop('hidden', false); return; }
      toast('Link saved.');
      location.reload();
    });
  });

  render();
})(jQuery);
