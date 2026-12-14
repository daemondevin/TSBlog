// Audience page: remove a subscriber or a reader account without leaving the page
(function ($) {
  'use strict';
  var root = document.getElementById('audience');
  if (!root) return;
  function toast(msg, bad) {
    var t = document.getElementById('toast');
    t.textContent = msg; t.hidden = false; t.className = 'toast' + (bad ? ' bad' : '');
    clearTimeout(toast.t); toast.t = setTimeout(function () { t.hidden = true; }, 3500);
  }
  $(root).on('click', '[data-remove]', function () {
    var $li = $(this).closest('li'), kind = $li.closest('[data-do]').attr('data-do');
    var who = $li.find('.who').text().trim();
    var member = kind === 'member';
    window.tsPrompt.confirm({
      title: member ? 'Remove this reader?' : 'Remove this subscriber?',
      message: member ? who + ' loses their account, profile and picture. They can sign up again.' : who + ' is taken off the list.',
      confirmLabel: 'Remove', cancelLabel: 'Keep', danger: true
    }).then(function (yes) {
      if (!yes) return;
      var fd = new FormData();
      fd.append('do', kind); fd.append('id', $li.attr('data-id')); fd.append('_csrf', root.getAttribute('data-csrf'));
      fetch(root.getAttribute('data-endpoint'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': root.getAttribute('data-csrf'), 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { ok: false, errors: ['Unexpected response from the server.'] }; }); })
        .then(function (r) {
          if (!r.ok) return toast((r.errors || ['Could not remove.']).join(' '), true);
          $li.remove(); toast('Removed.');
        });
    });
  });
})(jQuery);
