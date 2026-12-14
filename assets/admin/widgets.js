// Widgets page: add widgets, edit their settings, drag them between areas and save the layout as one piece.
// Uses PluginSortable (order and moving between areas), PluginSelect, PluginNumberInput and PluginMarkdownEditor.
(function ($) {
  'use strict';
  var root = document.getElementById('widgets');
  if (!root) return;
  var boot = JSON.parse(root.getAttribute('data-boot'));
  var T = boot.types, uid = 0, dirty = false;

  function toast(msg, bad) {
    var t = document.getElementById('toast');
    t.textContent = msg; t.hidden = false; t.className = 'toast' + (bad ? ' bad' : '');
    clearTimeout(toast.t); toast.t = setTimeout(function () { t.hidden = true; }, 3500);
  }
  function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
  function newId() { return Math.random().toString(16).slice(2, 10); }
  function mark() { dirty = true; }

  // The data: area name -> list of {id,type,title,show,s}
  var data = {};
  Object.keys(boot.areas).forEach(function (a) { data[a] = ((boot.data || {})[a] || []).slice(); });

  var $areas = $('#w-areas');

  function fieldHtml(f, v, id) {
    var name = 'f-' + id + '-' + f.k, h = '';
    var help = f.help ? '<small class="muted">' + esc(f.help) + '</small>' : '';
    switch (f.t) {
      case 'check':
        return '<label class="check"><input type="checkbox" data-k="' + f.k + '"' + (v ? ' checked' : '') + '><span>' + esc(f.l) + '</span>' + (f.help ? '<small class="muted">' + esc(f.help) + '</small>' : '') + '</label>';
      case 'number':
        return '<label>' + esc(f.l) + '<input type="number" data-k="' + f.k + '" data-num min="' + (f.min || 0) + '" max="' + (f.max || 100) + '" value="' + (parseInt(v, 10) || 0) + '"></label>';
      case 'select':
        h = '<div class="field"><span class="lbl">' + esc(f.l) + '</span><div data-sel class="manual"><select data-k="' + f.k + '">';
        Object.keys(f.opts).forEach(function (k) { h += '<option value="' + esc(k) + '"' + (String(v) === k ? ' selected' : '') + '>' + esc(f.opts[k]) + '</option>'; });
        return h + '</select></div></div>';
      case 'checks':
        h = '<fieldset class="w-checks"><legend>' + esc(f.l) + '</legend>';
        Object.keys(f.opts).forEach(function (k) {
          h += '<label class="check"><input type="checkbox" data-k="' + f.k + '" data-multi value="' + esc(k) + '"' + ($.inArray(k, v || []) > -1 ? ' checked' : '') + '><span>' + esc(f.opts[k]) + '</span></label>';
        });
        return h + '</fieldset>';
      case 'textarea':
      case 'lines':
        return '<label>' + esc(f.l) + help + '<textarea data-k="' + f.k + '" rows="' + (f.t === 'lines' ? 5 : 3) + '"' + (f.ph ? ' placeholder="' + esc(f.ph) + '"' : '') + '>' + esc(v) + '</textarea></label>';
      case 'markdown':
        return '<label class="w-md">' + esc(f.l) + help + '<textarea data-k="' + f.k + '" data-md class="manual">' + esc(v) + '</textarea></label>';
      case 'code':
        return '<label>' + esc(f.l) + help + '<textarea data-k="' + f.k + '" class="code" rows="8" spellcheck="false">' + esc(v) + '</textarea></label>';
      default:
        return '<label>' + esc(f.l) + help + '<input type="text" data-k="' + f.k + '"' + (f.ph ? ' placeholder="' + esc(f.ph) + '"' : '') + ' value="' + esc(v) + '"></label>';
    }
  }

  function warning(w) {
    if (w.type === 'theme' && !boot.darkmode) return 'The active theme has no dark palette, so the toggle will do nothing here.';
    if (w.type === 'account' && !boot.members) return 'Reader accounts are off. Turn them on under Settings so readers can sign up.';
    if (w.type === 'comments' && !boot.comments) return 'Comments are off, so this will stay empty. Turn them on under Settings.';
    if (w.type === 'popular' && !boot.analytics) return 'Analytics are off, so this shows the newest posts. Turn analytics on under Settings.';
    return '';
  }

  function summary(w) {
    var s = w.s || {};
    if (w.type === 'ga') return s.id || 'No ID yet';
    if (w.type === 'text') return (s.body || '').replace(/\s+/g, ' ').slice(0, 60);
    if (w.type === 'html') return (s.code || '').replace(/\s+/g, ' ').slice(0, 60);
    return T[w.type].desc;
  }

  function itemHtml(w) {
    var t = T[w.type], id = w.id;
    var h = '<li class="w-item" data-id="' + id + '" data-type="' + w.type + '">';
    h += '<div class="w-head"><button type="button" class="grip" aria-label="Move. Use the Up and Down keys to change the order."><i class="fas fa-grip-vertical"></i></button>';
    h += '<i class="fas ' + t.icon + ' w-ico" aria-hidden="true"></i>';
    h += '<button type="button" class="w-toggle" aria-expanded="false"><strong>' + esc(w.title || t.label) + '</strong><span class="muted">' + esc(summary(w)) + '</span></button>';
    h += '<button type="button" class="btn warn w-del" aria-label="Remove ' + esc(t.label) + '"><i class="fas fa-trash-can"></i></button></div>';
    h += '<div class="w-body" hidden>';
    var warn = warning(w);
    if (warn) h += '<p class="alert w-warn">' + esc(warn) + '</p>';
    if (!t.site) {
      h += '<label>Heading <small class="muted">(shown above the widget, optional)</small><input type="text" data-top="title" maxlength="60" placeholder="' + esc(t.label) + '" value="' + esc(w.title) + '"></label>';
    }
    t.fields.forEach(function (f) {
      var v = (w.s && w.s[f.k] !== undefined) ? w.s[f.k] : (f.d !== undefined ? f.d : '');
      h += fieldHtml(f, v, id);
    });
    if (!t.site) {
      h += '<div class="field"><span class="lbl">Show on</span><div data-sel class="manual"><select data-top="show">';
      Object.keys(boot.show).forEach(function (k) { h += '<option value="' + k + '"' + ((w.show || 'all') === k ? ' selected' : '') + '>' + esc(boot.show[k]) + '</option>'; });
      h += '</select></div></div>';
    }
    return h + '</div></li>';
  }

  // Reads one item's form back into its data
  function readItem($li) {
    var type = $li.attr('data-type'), t = T[type], s = {};
    t.fields.forEach(function (f) {
      var $c = $li.find('[data-k="' + f.k + '"]');
      if (f.t === 'check') s[f.k] = $c.is(':checked');
      else if (f.t === 'checks') s[f.k] = $c.filter(':checked').map(function () { return this.value; }).get();
      else if (f.t === 'markdown') { var ed = $c.data('__pluginMarkdownEditor'); s[f.k] = ed ? ed.getValue() : $c.val(); }
      else s[f.k] = $c.val();
    });
    return { id: $li.attr('data-id'), type: type, title: $li.find('[data-top=title]').val() || '', show: $li.find('[data-top=show]').val() || 'all', s: s };
  }

  function collect() {
    var out = {};
    $areas.find('.w-list').each(function () {
      var a = $(this).attr('data-area');
      out[a] = $(this).children('.w-item').map(function () { return readItem($(this)); }).get();
    });
    return out;
  }

  function activate($li) {
    $li.find('[data-sel]').each(function () { if (!$(this).data('ts-init')) { $(this).data('ts-init', 1).themestrapPluginSelect(); } });
    $li.find('input[data-num]').each(function () { if (!$(this).data('__pluginNumberInput')) $(this).themestrapPluginNumberInput(); });
    $li.find('textarea[data-md]').each(function () {
      if ($(this).data('__pluginMarkdownEditor')) return;
      $(this).themestrapPluginMarkdownEditor({ view: 'write', minHeight: 180, placeholder: 'Write here. Markdown works.',
        renderer: function (md) {
          var fd = new FormData(); fd.append('body', md); fd.append('_csrf', boot.csrf);
          return fetch(boot.render, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': boot.csrf } }).then(function (r) { return r.json(); }).then(function (r) { return r.html; });
        } });
    });
  }

  function addItem(area, w, open) {
    var $list = $areas.find('.w-list[data-area="' + area + '"]');
    var $li = $(itemHtml(w));
    $list.append($li);
    var inst = $list.data('__pluginSortable'); if (inst) inst.refresh();
    $list.siblings('.w-empty').prop('hidden', true);
    if (open) { toggle($li, true); $li[0].scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    return $li;
  }

  function toggle($li, force) {
    var $b = $li.find('> .w-body'), open = force != null ? force : $b.prop('hidden');
    if (open) activate($li);
    $b.prop('hidden', !open);
    $li.find('> .w-head .w-toggle').attr('aria-expanded', open ? 'true' : 'false');
    $li.toggleClass('open', open);
  }

  function empties() {
    $areas.find('.w-list').each(function () { $(this).siblings('.w-empty').prop('hidden', !!$(this).children().length); });
  }

  function build() {
    $areas.empty();
    Object.keys(boot.areas).forEach(function (a) {
      var site = a === boot.siteArea;
      var $sec = $('<section class="card-block w-area"></section>');
      $sec.append($('<h2></h2>').text(boot.areas[a]));
      $sec.append($('<p class="muted w-hint"></p>').text(site ? 'Add-ons that work on every page without showing anything, such as Google Analytics.' : 'Drag widgets here from another area, or add one from the list.'));
      var $ul = $('<ul class="w-list" data-area="' + a + '"></ul>');
      $sec.append($ul, $('<p class="muted w-empty">Nothing here yet.</p>'));
      $areas.append($sec);
      (data[a] || []).forEach(function (w) { $ul.append(itemHtml(w)); });
      $ul.themestrapPluginSortable({ handle: '.grip', group: site ? 'site' : 'widgets' });
    });
    empties();
  }

  // Palette
  var $target = $('#w-target select');
  Object.keys(boot.areas).forEach(function (a) {
    if (a === boot.siteArea) return;
    $target.append($('<option></option>').val(a).text(boot.areas[a]));
  });
  var hasVisible = $target.children().length > 0;
  var $types = $('#w-types');
  Object.keys(T).forEach(function (k) {
    var t = T[k];
    var $b = $('<button type="button" class="w-type"></button>').attr('data-type', k)
      .append('<i class="fas ' + t.icon + '" aria-hidden="true"></i>')
      .append($('<span></span>').append($('<strong></strong>').text(t.label), $('<small class="muted"></small>').text(t.desc)));
    if (t.site) $b.attr('data-site', '1');
    $types.append($('<li></li>').append($b));
  });
  if (!hasVisible) { $('#w-target').closest('.field').hide(); $types.find('button:not([data-site])').prop('disabled', true); }
  $('#w-target').themestrapPluginSelect();

  $types.on('click', 'button', function () {
    var k = $(this).attr('data-type'), t = T[k];
    var area = t.site ? boot.siteArea : $target.val();
    if (!area) return;
    if (t.site && $areas.find('.w-list[data-area="site"] .w-item[data-type="' + k + '"]').length) { toast('You already added ' + t.label + '.', true); return; }
    var s = {}; t.fields.forEach(function (f) { s[f.k] = f.d !== undefined ? f.d : ''; });
    addItem(area, { id: newId(), type: k, title: '', show: 'all', s: s }, true);
    empties(); mark();
    toast(t.label + ' added to ' + boot.areas[area] + '. Remember to save.');
  });

  $areas.on('click', '.w-toggle', function () { toggle($(this).closest('.w-item')); });
  $areas.on('click', '.w-del', function () {
    var $li = $(this).closest('.w-item'), t = T[$li.attr('data-type')];
    window.tsPrompt.confirm({ title: 'Remove this widget?', message: 'The ' + t.label + ' widget and its settings are removed when you save.', confirmLabel: 'Remove', cancelLabel: 'Keep it', danger: true })
      .then(function (yes) {
        if (!yes) return;
        $li.find('textarea[data-md]').each(function () { var ed = $(this).data('__pluginMarkdownEditor'); if (ed) ed.destroy(); });
        $li.remove(); empties(); mark();
      });
  });
  $areas.on('input change', 'input,textarea,select', function () { mark(); });
  document.getElementById('widgets').addEventListener('ts.markdowneditor.change', mark);
  document.getElementById('widgets').addEventListener('ts.sortable.sort', function () { mark(); empties(); });

  // Keep the heading in the row in step with what is typed
  $areas.on('input', '[data-top=title]', function () {
    var $li = $(this).closest('.w-item'), t = T[$li.attr('data-type')];
    $li.find('> .w-head .w-toggle strong').text(this.value || t.label);
  });

  $('#w-save').on('click', function () {
    var $b = $(this).prop('disabled', true), $e = $('#w-err').prop('hidden', true);
    var fd = new FormData(); fd.append('data', JSON.stringify(collect())); fd.append('_csrf', boot.csrf);
    fetch(boot.endpoint, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': boot.csrf, 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, errors: ['Unexpected response from the server.'] }; }); })
      .then(function (r) {
        $b.prop('disabled', false);
        if (!r.ok) { $e.text((r.errors || ['Could not save.']).join(' ')).prop('hidden', false); toast('Not saved.', true); return; }
        dirty = false;
        if (r.warnings && r.warnings.length) { $e.text(r.warnings.join(' ')).prop('hidden', false); toast('Saved, with a note.'); }
        else toast('Widgets saved.');
      })
      .catch(function () { $b.prop('disabled', false); toast('Could not reach the server.', true); });
  });

  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  build();
})(jQuery);
