// Widgets on public pages: forms that answer in place, the copy link button, and the contents list highlight.
// Plain JavaScript with no libraries.
(function () {
  'use strict';

  document.addEventListener('submit', function (e) {
    var f = e.target && e.target.closest ? e.target.closest('form[data-ts-ajax]') : null;
    if (!f || !window.fetch || !window.FormData) return;
    e.preventDefault();
    var msg = f.querySelector('.ts-msg'), btn = f.querySelector('button[type=submit]');
    if (btn) btn.disabled = true;
    fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, message: 'Something went wrong. Please try again.' }; }); })
      .then(function (d) {
        if (msg) { msg.textContent = d.message || ''; msg.className = 'ts-msg ' + (d.ok ? 'ts-ok' : 'ts-bad'); }
        if (d.ok && f.getAttribute('data-ts-kind') === 'subscribe') f.reset();
        if (d.ok && f.getAttribute('data-ts-kind') === 'login') location.reload();
      })
      .catch(function () { if (msg) { msg.textContent = 'Could not reach the server. Please try again.'; msg.className = 'ts-msg ts-bad'; } })
      .then(function () { if (btn) btn.disabled = false; });
  });

  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-ts-copy]') : null;
    if (!b) return;
    var url = b.getAttribute('data-ts-copy'), label = b.getAttribute('data-ts-label') || b.textContent;
    b.setAttribute('data-ts-label', label);
    function done(ok) { b.textContent = ok ? 'Copied' : 'Press Ctrl+C to copy'; setTimeout(function () { b.textContent = label; }, 1800); }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(function () { done(true); }, function () { done(false); });
    else { var t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select(); var ok = false; try { ok = document.execCommand('copy'); } catch (x) {} document.body.removeChild(t); done(ok); }
  });

  // Tabs (Recent and updated)
  Array.prototype.forEach.call(document.querySelectorAll('[data-ts-tabs]'), function (box) {
    var tabs = Array.prototype.slice.call(box.querySelectorAll('[role=tab]'));
    function show(tab) {
      tabs.forEach(function (t) {
        var on = t === tab, pane = document.getElementById(t.getAttribute('aria-controls'));
        t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
        if (pane) pane.hidden = !on;
      });
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { show(t); });
      t.addEventListener('keydown', function (e) {
        var n = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : e.key === 'Home' ? 0 : e.key === 'End' ? tabs.length - 1 : null;
        if (n === null) return;
        e.preventDefault(); n = (n + tabs.length) % tabs.length; show(tabs[n]); tabs[n].focus();
      });
    });
  });

  // Reading progress bar. A theme that draws its own bar keeps it and ours steps aside.
  var bar = document.querySelector('.ts-progress');
  if (bar) {
    if (document.querySelector('.progress-reading, .reading-progress')) { bar.remove(); }
    else {
      var fill = bar.querySelector('.ts-progress-bar'), queued = false;
      var target = document.querySelector('article') || document.body;
      var update = function () {
        queued = false;
        var vh = window.innerHeight, r = target.getBoundingClientRect(), span = r.height - vh;
        bar.classList.toggle('is-idle', span <= 0);
        var p = span > 0 ? Math.min(100, Math.max(0, (-r.top / span) * 100)) : 100;
        fill.style.width = p.toFixed(1) + '%'; bar.setAttribute('aria-valuenow', Math.round(p));
      };
      var queue = function () { if (!queued) { queued = true; requestAnimationFrame(update); } };
      window.addEventListener('scroll', queue, { passive: true }); window.addEventListener('resize', queue); update();
    }
  }

  var toc = document.querySelectorAll('.ts-toc a');
  if (toc.length && 'IntersectionObserver' in window) {
    var map = {};
    Array.prototype.forEach.call(toc, function (a) { var h = document.getElementById(decodeURIComponent(a.hash.slice(1))); if (h) map[h.id] = a; });
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        Array.prototype.forEach.call(toc, function (a) { a.classList.remove('on'); });
        if (map[en.target.id]) map[en.target.id].classList.add('on');
      });
    }, { rootMargin: '0px 0px -70% 0px' });
    Object.keys(map).forEach(function (id) { io.observe(document.getElementById(id)); });
  }
})();
