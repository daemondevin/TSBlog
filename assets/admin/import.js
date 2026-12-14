// The import screen: upload and read the file, choose what comes over, then import in small batches
(function () {
  var root = document.getElementById('import');
  if (!root) return;
  var T = window.tsT || function (m, r) {
    Object.keys(r || {}).forEach(function (k) { m = m.replace('{' + k + '}', r[k]); });
    return m;
  };
  var $ = function (id) { return document.getElementById(id); };
  var endpoint = root.getAttribute('data-endpoint');
  var csrf = root.getAttribute('data-csrf');
  var limit = parseInt(root.getAttribute('data-limit'), 10) || 0;
  var steps = ['imp-pick', 'imp-review', 'imp-run', 'imp-done'];
  var job = '';
  var summary = null;
  var running = false;

  function show(id) {
    steps.forEach(function (s) { $(s).hidden = s !== id; });
    window.scrollTo(0, 0);
  }
  function error(msg) {
    var box = $('imp-error');
    box.textContent = msg || '';
    box.hidden = !msg;
  }
  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }
  function card(parent, label, value) {
    var c = el('div', 'a-card');
    c.appendChild(el('span', '', label));
    c.appendChild(el('strong', '', String(value)));
    parent.appendChild(c);
  }
  function clear(n) { while (n.firstChild) n.removeChild(n.firstChild); }
  function mb(n) { return (Math.round(n / 104857.6) / 10).toString(); }

  // Sends a form to the server and returns the answer. A failed connection and a server error read differently.
  function post(data, onProgress) {
    return new Promise(function (resolve, reject) {
      var fd = data instanceof FormData ? data : new FormData();
      if (!(data instanceof FormData)) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
      fd.append('_csrf', csrf);
      var x = new XMLHttpRequest();
      x.open('POST', endpoint);
      x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      x.setRequestHeader('Accept', 'application/json');
      if (onProgress && x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
      x.onload = function () {
        var j = null;
        try { j = JSON.parse(x.responseText); } catch (e) { /* not JSON */ }
        if (j && j.ok) return resolve(j);
        var why = j && j.errors && j.errors[0] ? j.errors[0] : T('The server sent an answer that could not be read. Please try again.');
        var err = new Error(why);
        err.server = true;
        reject(err);
      };
      x.onerror = function () { reject(new Error(T('The connection was lost. Check your internet and try again.'))); };
      x.send(fd);
    });
  }

  // Step 1: choose and read the file

  var file = $('imp-file');
  var read = $('imp-read');
  file.addEventListener('change', function () {
    error('');
    var f = file.files[0];
    read.disabled = !f;
    if (f && limit && f.size > limit - 8192) {
      error(T('That file is {size} MB, and this server accepts {max} MB. Put it in a zip file first (these files shrink a lot), or ask your host to raise the upload limit.', { size: mb(f.size), max: mb(limit) }));
      read.disabled = true;
    }
  });
  read.addEventListener('click', function () {
    var f = file.files[0];
    if (!f) return;
    error('');
    read.disabled = true;
    var bar = $('imp-up');
    bar.hidden = false;
    bar.value = 0;
    var label = read.lastChild;
    var old = label.textContent;
    label.textContent = ' ' + T('Reading…');
    var fd = new FormData();
    fd.append('do', 'upload');
    fd.append('file', f);
    post(fd, function (p) { bar.value = Math.round(p * 100); }).then(function (s) {
      summary = s;
      job = s.job;
      renderReview(s);
      show('imp-review');
    }).catch(function (e) {
      error(e.message);
    }).then(function () {
      bar.hidden = true;
      label.textContent = old;
      read.disabled = !file.files[0];
    });
  });

  // Step 2: what was found, and what to bring over

  var skippedNames = {
    nav_menu_item: 'menu items', revision: 'old revisions', custom_css: 'style settings', customize_changeset: 'design drafts',
    oembed_cache: 'cached embeds', wp_block: 'saved blocks', wp_template: 'templates', wp_navigation: 'menus', trash: 'deleted posts',
    product: 'products', settings: 'settings'
  };

  function renderReview(s) {
    var c = s.counts;
    $('imp-found').textContent = T('Found {kind}', { kind: s.format }) + (s.site ? ' · ' + s.site : '');
    $('imp-file-name').textContent = s.file;
    var cards = $('imp-cards');
    clear(cards);
    card(cards, T('Posts'), c.posts);
    card(cards, T('Pages'), c.pages);
    card(cards, T('Drafts'), c.drafts);
    card(cards, T('Comments'), c.comments);

    var notes = $('imp-notes');
    clear(notes);
    (s.skipped || []).forEach(function (k) {
      var what = skippedNames[k.what] ? T(skippedNames[k.what]) : k.what;
      notes.appendChild(el('li', 'muted', T('Left out: {count} {what}', { count: k.n, what: what })));
    });
    (s.warnings || []).forEach(function (w) { notes.appendChild(el('li', 'imp-warn', w)); });

    var sample = $('imp-sample');
    clear(sample);
    (s.sample || []).forEach(function (r) {
      var li = el('li');
      var main = el('div', 'row-main');
      main.appendChild(el('strong', '', r[0]));
      main.appendChild(el('span', 'muted', r[1] || T('No date')));
      li.appendChild(main);
      if (r[2] === 'page') li.appendChild(el('span', 'pill', T('Page')));
      if (r[3] === 'draft') li.appendChild(el('span', 'pill', T('Draft')));
      sample.appendChild(li);
    });
    if (c.posts + c.pages > (s.sample || []).length) {
      var more = el('li', 'imp-more muted', T('and {count} more', { count: c.posts + c.pages - s.sample.length }));
      sample.appendChild(more);
    }

    var form = $('imp-options');
    form.elements.pages.parentNode.hidden = c.pages === 0;
    form.elements.drafts.parentNode.hidden = c.drafts === 0;
    $('imp-opt-comments').hidden = c.comments === 0;
    var imgs = $('imp-opt-images');
    imgs.hidden = !c.images;
    if (c.images && s.fetch) {
      $('imp-images-hint').textContent = T('Copies pictures from the old blog into this one, so they keep working after the old blog is gone. This takes longer.') +
        (s.hosts && s.hosts.length ? ' ' + T('Only pictures stored on {hosts} are copied.', { hosts: s.hosts.join(', ') }) : '');
    }
    $('imp-go').lastElementChild.textContent = T('Import {count} items', { count: c.posts + c.pages });
  }

  $('imp-cancel').addEventListener('click', function () {
    if (job) post({ do: 'cancel', job: job }).catch(function () {});
    job = '';
    reset();
  });
  $('imp-again').addEventListener('click', reset);
  function reset() {
    error('');
    file.value = '';
    read.disabled = true;
    show('imp-pick');
  }

  // Step 3: import in batches

  $('imp-options').addEventListener('submit', function (e) {
    e.preventDefault();
    error('');
    var f = e.target.elements;
    var data = { do: 'start', job: job, dupes: f.dupes.value, status: f.status.value };
    ['pages', 'drafts', 'comments', 'images', 'links'].forEach(function (k) { if (f[k] && f[k].checked && !f[k].parentNode.hidden) data[k] = '1'; });
    post(data).then(function (r) {
      clear($('imp-log'));
      $('imp-bar').max = r.total;
      $('imp-bar').value = 0;
      $('imp-status').textContent = '';
      $('imp-retry').hidden = true;
      show('imp-run');
      batch();
    }).catch(function (err) { error(err.message); });
  });

  $('imp-retry').addEventListener('click', function () {
    $('imp-retry').hidden = true;
    error('');
    batch();
  });

  function batch() {
    if (running) return;
    running = true;
    post({ do: 'run', job: job }).then(function (r) {
      running = false;
      progress(r);
      if (r.done) finish(r);
      else batch();
    }).catch(function (err) {
      running = false;
      error(err.message);
      $('imp-retry').hidden = false;
    });
  }

  var labels = { imported: 'Imported', skipped: 'Skipped', failed: 'Failed' };
  function progress(r) {
    $('imp-bar').max = r.total;
    $('imp-bar').value = r.finished;
    $('imp-status').textContent = T('{done} of {total} done', { done: r.finished, total: r.total }) +
      (r.images ? ' · ' + T('{count} pictures downloaded', { count: r.images }) : '');
    var log = $('imp-log');
    (r.log || []).forEach(function (l) {
      var li = el('li', 'imp-' + l.r);
      li.appendChild(el('strong', '', l.t || l.s));
      li.appendChild(el('span', 'pill', T(labels[l.r] || l.r)));
      if (l.n) li.appendChild(el('span', 'muted', l.n));
      log.appendChild(li);
    });
    while (log.children.length > 12) log.removeChild(log.firstChild);
  }

  function finish(r) {
    $('imp-done-title').textContent = r.failed ? T('Import finished, with some problems') : T('Import finished');
    var res = $('imp-results');
    clear(res);
    card(res, T('Imported'), r.imported);
    card(res, T('Skipped'), r.skipped);
    if (r.failed) card(res, T('Failed'), r.failed);
    if (r.comments) card(res, T('Comments'), r.comments);
    if (r.images) card(res, T('Pictures'), r.images);
    var notes = $('imp-done-notes');
    clear(notes);
    if (r.skipped) notes.appendChild(el('li', 'muted', T('Skipped posts were already on this blog. Open the report to see which.')));
    if (r.imagesFailed) notes.appendChild(el('li', 'imp-warn', T('Some pictures could not be downloaded ({count}) and still point to the old blog.', { count: r.imagesFailed })));
    if (r.comments && root.getAttribute('data-comments') === 'off') notes.appendChild(el('li', 'imp-warn', T('Comments are turned off in Settings, so the imported comments are saved but hidden. Choose another option under Comments in Settings to show them.')));
    if (r.failed) notes.appendChild(el('li', 'imp-warn', T('Open the report to see what went wrong with the failed ones.')));
    $('imp-report').setAttribute('href', root.getAttribute('data-report') + '/' + job);
    show('imp-done');
  }
})();
