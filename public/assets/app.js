/* ursus-kb – Frontend: Suchvorschläge, Bestätigungen, Kopieren */
(function () {
  'use strict';
  var base = (document.querySelector('link[rel=stylesheet]').getAttribute('href') || '').replace(/assets\/app\.css.*$/, '');

  // Suchvorschläge während der Eingabe
  document.querySelectorAll('input[data-suggest]').forEach(function (input) {
    var form = input.form;
    var list = document.createElement('ul');
    list.className = 'suggest';
    list.id = 'suggest-' + Math.random().toString(36).slice(2);
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    form.appendChild(list);
    input.setAttribute('aria-controls', list.id);
    input.setAttribute('aria-autocomplete', 'list');
    var timer = null, active = -1, last = '';

    function close() { list.hidden = true; list.innerHTML = ''; active = -1; input.setAttribute('aria-expanded', 'false'); }
    function mark() {
      Array.prototype.forEach.call(list.querySelectorAll('a'), function (a, i) { a.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
    }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(function () {
        if (q === last) { return; }
        last = q;
        fetch(base + 'suche/vorschlaege?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (items) {
            list.innerHTML = '';
            if (!items.length) { close(); return; }
            items.forEach(function (it) {
              var li = document.createElement('li');
              var a = document.createElement('a');
              a.href = it.url; a.textContent = it.title; a.setAttribute('role', 'option');
              li.appendChild(a); list.appendChild(li);
            });
            list.hidden = false; active = -1; input.setAttribute('aria-expanded', 'true');
          }).catch(close);
      }, 180);
    });
    input.addEventListener('keydown', function (e) {
      var links = list.querySelectorAll('a');
      if (list.hidden || !links.length) { return; }
      if (e.key === 'ArrowDown') { active = Math.min(active + 1, links.length - 1); mark(); e.preventDefault(); }
      else if (e.key === 'ArrowUp') { active = Math.max(active - 1, -1); mark(); e.preventDefault(); }
      else if (e.key === 'Enter' && active >= 0) { location.href = links[active].href; e.preventDefault(); }
      else if (e.key === 'Escape') { close(); }
    });
    document.addEventListener('click', function (e) { if (!form.contains(e.target)) { close(); } });
  });

  // Bestätigung vor heiklen Aktionen
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-confirm]');
    if (f && !window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
  });

  // In die Zwischenablage kopieren
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) { return; }
    navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
      var t = b.textContent; b.textContent = 'Kopiert'; setTimeout(function () { b.textContent = t; }, 1500);
    });
  });

  // Auswahl sendet Formular
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  // Balken (ohne Inline-Styles wegen CSP)
  document.querySelectorAll('.bar[data-w]').forEach(function (b) { b.style.width = b.getAttribute('data-w') + '%'; });
})();
