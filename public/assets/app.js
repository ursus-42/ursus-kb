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

  // Design Hell/Dunkel – Standard hell (gesetzt wird es schon in theme.js)
  var THEMES = { light: 'Hell', dark: 'Dunkel' };
  function currentTheme() { return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light'; }
  function showTheme() {
    var m = currentTheme();
    document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
      b.setAttribute('data-mode', m);
      b.setAttribute('aria-label', 'Design: ' + THEMES[m] + ' – klicken für ' + THEMES[m === 'dark' ? 'light' : 'dark']);
      var l = b.querySelector('.theme-label'); if (l) { l.textContent = THEMES[m]; }
    });
  }
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-theme-toggle]')) { return; }
    var m = currentTheme() === 'dark' ? 'light' : 'dark';
    if (m === 'dark') { document.documentElement.setAttribute('data-theme', 'dark'); } else { document.documentElement.removeAttribute('data-theme'); }
    try { if (m === 'dark') { localStorage.setItem('kb-theme', 'dark'); } else { localStorage.removeItem('kb-theme'); } } catch (err) { /* Speicher gesperrt */ }
    showTheme();
  });
  showTheme();

  // «Alle auswählen» für Checkbox-Listen
  document.querySelectorAll('input[data-check-all]').forEach(function (all) {
    var form = all.form || document;
    var boxes = function () { return form.querySelectorAll('input[type=checkbox][name="' + all.getAttribute('data-check-all') + '"]'); };
    all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); });
  });

  // Balken (ohne Inline-Styles wegen CSP)
  document.querySelectorAll('.bar[data-w]').forEach(function (b) { b.style.width = b.getAttribute('data-w') + '%'; });

  // Codeblock wie Kommandozeile (Änderungswunsch 15): Farben (highlight.bundle.js, nur bei Bedarf geladen) und «Kopieren»
  var hlLoading = null;
  function hlScript() {
    if (window.KbCode) { return Promise.resolve(); }
    if (!hlLoading) {
      hlLoading = new Promise(function (res) {
        var me = document.querySelector('script[src*="assets/app.js"]');
        var sc = document.createElement('script');
        sc.src = me ? me.src.replace('assets/app.js', 'assets/vendor/editor/highlight.bundle.js') : '/assets/vendor/editor/highlight.bundle.js';
        sc.onload = res; sc.onerror = res;
        document.head.appendChild(sc);
      });
    }
    return hlLoading;
  }
  window.kbTerminals = function (root) {
    root = root || document;
    var terms = root.querySelectorAll('.term');
    if (!terms.length) { return; }
    terms.forEach(function (t) {
      if (t.querySelector('.term-copy')) { return; }
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'term-copy'; b.textContent = 'Kopieren';
      b.addEventListener('click', function () {
        var code = t.querySelector('code');
        var txt = code ? code.textContent : '';
        var done = function () { b.textContent = 'Kopiert ✓'; b.classList.add('is-done'); setTimeout(function () { b.textContent = 'Kopieren'; b.classList.remove('is-done'); }, 1800); };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(txt).then(done, function () {}); } else {
          var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select();
          try { document.execCommand('copy'); done(); } catch (e) { /* nicht möglich */ } ta.remove();
        }
      });
      t.querySelector('.term-head').appendChild(b);
    });
    if (root.querySelector('.term code[class*="language-"]')) { hlScript().then(function () { if (window.KbCode) { window.KbCode.highlightAll(root); } }); }
  };
  window.kbTerminals(document);
})();
