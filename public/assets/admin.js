/* ursus-kb – Backend: Markdown-Werkzeuge, Vorschau, Bilder, Passkeys, QR-Code */
(function () {
  'use strict';

  function csrf() {
    var el = document.getElementById('csrf') || document.querySelector('input[name=_csrf]');
    return el ? el.value : '';
  }

  // ---------- Editor: Normal (TipTap) / Markdown / Vorschau ----------
  function fire(ta) { ta.dispatchEvent(new Event('input', { bubbles: true })); }
  function wrap(ta, before, after, placeholder) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var sel = v.slice(s, e) || placeholder || '';
    ta.value = v.slice(0, s) + before + sel + after + v.slice(e);
    ta.focus();
    ta.selectionStart = s + before.length;
    ta.selectionEnd = s + before.length + sel.length;
    fire(ta);
  }
  function block(ta, text) {
    var s = ta.selectionStart, v = ta.value;
    var pre = s > 0 && v[s - 1] !== '\n' ? '\n\n' : (s > 1 && v[s - 2] !== '\n' ? '\n' : '');
    ta.value = v.slice(0, s) + pre + text + '\n' + v.slice(ta.selectionEnd);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = s + pre.length + text.length;
    fire(ta);
  }
  function linePrefix(ta, prefix, numbered) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var ls = v.lastIndexOf('\n', s - 1) + 1;
    var chunk = v.slice(ls, e) || 'Eintrag';
    var n = 0;
    var out = chunk.split('\n').map(function (l) { n++; return (numbered ? n + '. ' : prefix) + l; }).join('\n');
    ta.value = v.slice(0, ls) + out + v.slice(e);
    ta.focus();
    fire(ta);
  }
  function mdAction(ta, what, b) {
    switch (what) {
      case 'h2': linePrefix(ta, '## '); break;
      case 'h3': linePrefix(ta, '### '); break;
      case 'bold': wrap(ta, '**', '**', 'fett'); break;
      case 'italic': wrap(ta, '*', '*', 'kursiv'); break;
      case 'ul': linePrefix(ta, '- '); break;
      case 'ol': linePrefix(ta, '', true); break;
      case 'link': wrap(ta, '[', '](https://)', 'Linktext'); break;
      case 'code': if (ta.selectionStart !== ta.selectionEnd && ta.value.slice(ta.selectionStart, ta.selectionEnd).indexOf('\n') < 0) { wrap(ta, '`', '`'); } else { wrap(ta, '\n```\n', '\n```\n', 'Code'); } break;
      case 'table': block(ta, '| Spalte 1 | Spalte 2 |\n| --- | --- |\n| Wert | Wert |'); break;
      case 'callout': block(ta, '> [!' + b.getAttribute('data-kind') + ']\n> Text'); break;
    }
  }
  function visualAction(ed, what, b) {
    var c = ed.chain().focus();
    switch (what) {
      case 'h2': c.toggleHeading({ level: 2 }).run(); break;
      case 'h3': c.toggleHeading({ level: 3 }).run(); break;
      case 'bold': c.toggleBold().run(); break;
      case 'italic': c.toggleItalic().run(); break;
      case 'ul': c.toggleBulletList().run(); break;
      case 'ol': c.toggleOrderedList().run(); break;
      case 'link': {
        var old = ed.getAttributes('link').href || 'https://';
        var href = window.prompt('Adresse des Links (leer = Link entfernen):', old);
        if (href === null) { return; }
        href = href.trim();
        if (href === '') { c.extendMarkRange('link').unsetLink().run(); return; }
        if (ed.state.selection.empty && !ed.isActive('link')) {
          c.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href: href } }] }).run();
        } else {
          c.extendMarkRange('link').setLink({ href: href }).run();
        }
        break;
      }
      case 'code': if (ed.state.selection.empty || ed.isActive('codeBlock')) { c.toggleCodeBlock().run(); } else { c.toggleCode().run(); } break;
      case 'table': c.insertTable({ rows: 3, cols: 2, withHeaderRow: true }).run(); break;
      case 'row': c.addRowAfter().run(); break;
      case 'col': c.addColumnAfter().run(); break;
      case 'delrow': c.deleteRow().run(); break;
      case 'delcol': c.deleteColumn().run(); break;
      case 'callout': c.setCallout(b.getAttribute('data-kind')).run(); break;
    }
  }

  document.querySelectorAll('[data-md-editor]').forEach(function (box) {
    var ta = box.querySelector('textarea.mde-source');
    var visual = box.querySelector('.mde-visual');
    var preview = box.querySelector('.mde-preview');
    var bar = box.querySelector('.md-toolbar');
    var tabs = box.querySelectorAll('.mde-tabs [data-mode]');
    var api = null, synced = ta.value, mode = 'markdown';
    var hasVisual = !!(window.KbEditor && window.KbEditor.create);

    function ensureVisual() {
      if (api || !hasVisual) { return; }
      try {
        api = window.KbEditor.create(visual, ta.value, {
          onChange: function () { ta.value = synced = api.getMarkdown(); fire(ta); }
        });
        synced = ta.value;
      } catch (err) { hasVisual = false; api = null; }
    }
    function renderPreview() {
      var fd = new FormData();
      fd.append('body', ta.value);
      fd.append('_csrf', csrf());
      preview.textContent = 'Vorschau wird geladen …';
      fetch(box.getAttribute('data-preview'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } })
        .then(function (r) { return r.json(); })
        .then(function (j) { preview.innerHTML = j.html; })
        .catch(function () { preview.textContent = 'Die Vorschau konnte nicht geladen werden.'; });
    }
    function setMode(m) {
      if (m === 'normal') {
        ensureVisual();
        if (!hasVisual) { m = 'markdown'; }
        else if (ta.value !== synced) { api.setMarkdown(ta.value); synced = ta.value; }
      }
      mode = m;
      box.setAttribute('data-mode', m);
      visual.hidden = m !== 'normal';
      ta.hidden = m !== 'markdown';
      preview.hidden = m !== 'preview';
      bar.hidden = m === 'preview';
      tabs.forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-mode') === m ? 'true' : 'false'); });
      if (m === 'preview') { renderPreview(); }
      if (m === 'normal' && api) { api.editor.commands.focus(); }
      try { if (m !== 'preview') { localStorage.setItem('kb-editor-mode', m); } } catch (e) {}
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { setMode(t.getAttribute('data-mode')); }); });
    if (!hasVisual) { box.querySelector('.mde-tabs [data-mode="normal"]').hidden = true; }

    // Fokus im Editor lassen, damit der Cursor nach dem Klick an derselben Stelle weiterschreibt
    bar.addEventListener('mousedown', function (e) { if (mode === 'normal' && e.target.closest('button[data-md]')) { e.preventDefault(); } });
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-md]');
      if (!b) { return; }
      var what = b.getAttribute('data-md');
      if (mode === 'normal' && api) { visualAction(api.editor, what, b); } else { mdAction(ta, what, b); }
    });
    var inc = bar.querySelector('select[data-md-include]');
    if (inc) {
      inc.addEventListener('change', function () {
        if (!inc.value) { return; }
        if (mode === 'normal' && api) { api.editor.chain().focus().insertInclude(inc.value).run(); } else { block(ta, '{{include:' + inc.value + '}}'); }
        inc.value = '';
      });
    }
    var up = bar.querySelector('input[data-upload]');
    if (up) {
      up.addEventListener('change', function () {
        if (!up.files.length) { return; }
        var fd = new FormData();
        fd.append('file', up.files[0]);
        fd.append('_csrf', csrf());
        fetch(up.getAttribute('data-upload'), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (j.error) { alert(j.error); return; }
            if (mode === 'normal' && api) {
              var alt = (j.markdown.match(/^!\[([^\]]*)\]/) || [])[1] || '';
              api.editor.chain().focus().setImage({ src: j.url, alt: alt }).run();
            } else { block(ta, j.markdown); }
          })
          .catch(function () { alert('Das Bild konnte nicht hochgeladen werden.'); })
          .finally(function () { up.value = ''; });
      });
    }
    // Vor dem Speichern den aktuellen Stand übernehmen
    var form = box.closest('form');
    if (form) { form.addEventListener('submit', function () { if (api && mode === 'normal') { ta.value = api.getMarkdown(); } }); }

    var start = 'normal';
    try { start = localStorage.getItem('kb-editor-mode') || 'normal'; } catch (e) {}
    setMode(start === 'markdown' ? 'markdown' : 'normal');
  });

  // Ungespeicherte Änderungen
  document.querySelectorAll('form.editor-form').forEach(function (f) {
    var dirty = false;
    f.addEventListener('input', function () { dirty = true; });
    f.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  });

  // ---------- Passkeys (WebAuthn) ----------
  function b64uToBuf(s) {
    s = s.replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) { s += '='; }
    var bin = atob(s), buf = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) { buf[i] = bin.charCodeAt(i); }
    return buf.buffer;
  }
  function bufToB64u(buf) {
    var bytes = new Uint8Array(buf), bin = '';
    for (var i = 0; i < bytes.length; i++) { bin += String.fromCharCode(bytes[i]); }
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function post(url, data) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf(), Accept: 'application/json' },
      body: JSON.stringify(data || {})
    }).then(function (r) {
      return r.json().catch(function () { return { error: 'Unerwartete Antwort (' + r.status + ')' }; }).then(function (j) {
        if (!r.ok || j.error) { throw new Error(j.error || ('Fehler ' + r.status)); }
        return j;
      });
    });
  }
  function msg(btn, text, err) {
    var p = btn.parentNode.querySelector('.passkey-msg');
    if (p) { p.textContent = text; p.classList.toggle('err', !!err); }
  }
  function friendly(e) {
    if (e && e.name === 'NotAllowedError') { return 'Abgebrochen oder Zeit abgelaufen.'; }
    if (e && e.name === 'InvalidStateError') { return 'Dieser Passkey ist schon registriert.'; }
    return (e && e.message) || 'Das hat nicht geklappt.';
  }
  var supported = !!(window.PublicKeyCredential && navigator.credentials);

  document.querySelectorAll('[data-passkey-login]').forEach(function (btn) {
    if (!supported) { btn.disabled = true; msg(btn, 'Dieser Browser unterstützt keine Passkeys.', true); return; }
    btn.addEventListener('click', function () {
      btn.disabled = true; msg(btn, 'Passkey bestätigen …');
      post(btn.getAttribute('data-passkey-login')).then(function (o) {
        o.challenge = b64uToBuf(o.challenge);
        return navigator.credentials.get({ publicKey: o });
      }).then(function (c) {
        return post(btn.getAttribute('data-passkey-verify'), {
          id: c.id,
          response: {
            clientDataJSON: bufToB64u(c.response.clientDataJSON),
            authenticatorData: bufToB64u(c.response.authenticatorData),
            signature: bufToB64u(c.response.signature),
            userHandle: c.response.userHandle ? bufToB64u(c.response.userHandle) : null
          }
        });
      }).then(function (j) { location.href = j.redirect; })
        .catch(function (e) { msg(btn, friendly(e), true); btn.disabled = false; });
    });
  });

  document.querySelectorAll('[data-passkey-register]').forEach(function (btn) {
    if (!supported) { btn.disabled = true; msg(btn, 'Dieser Browser unterstützt keine Passkeys.', true); return; }
    btn.addEventListener('click', function () {
      var labelEl = document.getElementById(btn.getAttribute('data-label-input'));
      btn.disabled = true; msg(btn, 'Passkey erstellen …');
      post(btn.getAttribute('data-passkey-register')).then(function (o) {
        o.challenge = b64uToBuf(o.challenge);
        o.user.id = b64uToBuf(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
        return navigator.credentials.create({ publicKey: o });
      }).then(function (c) {
        return post(btn.getAttribute('data-passkey-save'), {
          id: c.id,
          label: labelEl ? labelEl.value : '',
          response: {
            clientDataJSON: bufToB64u(c.response.clientDataJSON),
            attestationObject: bufToB64u(c.response.attestationObject)
          }
        });
      }).then(function (j) { location.href = j.redirect; })
        .catch(function (e) { msg(btn, friendly(e), true); btn.disabled = false; });
    });
  });

  // ---------- QR-Code für die Authenticator-App ----------
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    if (typeof window.qrcode !== 'function') { return; }
    var qr = window.qrcode(0, 'M');
    qr.addData(el.getAttribute('data-qr'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
  });
})();
