/* ursus-kb – Backend: Markdown-Werkzeuge, Vorschau, Bilder, Passkeys, QR-Code */
(function () {
  'use strict';

  function csrf() {
    var el = document.getElementById('csrf') || document.querySelector('input[name=_csrf]');
    return el ? el.value : '';
  }

  // ---------- Markdown-Werkzeugleiste ----------
  function wrap(ta, before, after, placeholder) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var sel = v.slice(s, e) || placeholder || '';
    ta.value = v.slice(0, s) + before + sel + after + v.slice(e);
    ta.focus();
    ta.selectionStart = s + before.length;
    ta.selectionEnd = s + before.length + sel.length;
    ta.dispatchEvent(new Event('input'));
  }
  function block(ta, text) {
    var s = ta.selectionStart, v = ta.value;
    var pre = s > 0 && v[s - 1] !== '\n' ? '\n\n' : (s > 1 && v[s - 2] !== '\n' ? '\n' : '');
    ta.value = v.slice(0, s) + pre + text + '\n' + v.slice(ta.selectionEnd);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = s + pre.length + text.length;
    ta.dispatchEvent(new Event('input'));
  }
  function linePrefix(ta, prefix, numbered) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var ls = v.lastIndexOf('\n', s - 1) + 1;
    var chunk = v.slice(ls, e) || 'Eintrag';
    var n = 0;
    var out = chunk.split('\n').map(function (l) { n++; return (numbered ? n + '. ' : prefix) + l; }).join('\n');
    ta.value = v.slice(0, ls) + out + v.slice(e);
    ta.focus();
    ta.dispatchEvent(new Event('input'));
  }
  document.querySelectorAll('.md-toolbar').forEach(function (bar) {
    var ta = document.getElementById(bar.getAttribute('data-for'));
    if (!ta) { return; }
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-md]');
      if (!b) { return; }
      switch (b.getAttribute('data-md')) {
        case 'h2': linePrefix(ta, '## '); break;
        case 'h3': linePrefix(ta, '### '); break;
        case 'bold': wrap(ta, '**', '**', 'fett'); break;
        case 'italic': wrap(ta, '*', '*', 'kursiv'); break;
        case 'ul': linePrefix(ta, '- '); break;
        case 'ol': linePrefix(ta, '', true); break;
        case 'link': wrap(ta, '[', '](https://)', 'Linktext'); break;
        case 'code': wrap(ta, '\n```\n', '\n```\n', 'Code'); break;
        case 'table': block(ta, '| Spalte 1 | Spalte 2 |\n| --- | --- |\n| Wert | Wert |'); break;
        case 'callout': block(ta, '> [!' + b.getAttribute('data-kind') + ']\n> Text'); break;
      }
    });
    var inc = bar.querySelector('select[data-md-include]');
    if (inc) {
      inc.addEventListener('change', function () {
        if (inc.value) { block(ta, '{{include:' + inc.value + '}}'); inc.value = ''; }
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
            block(ta, j.markdown);
          })
          .catch(function () { alert('Das Bild konnte nicht hochgeladen werden.'); })
          .finally(function () { up.value = ''; });
      });
    }
  });

  // ---------- Live-Vorschau ----------
  document.querySelectorAll('textarea[data-preview]').forEach(function (ta) {
    var target = document.getElementById(ta.getAttribute('data-preview-target'));
    var timer = null;
    function render() {
      var fd = new FormData();
      fd.append('body', ta.value);
      fd.append('_csrf', csrf());
      fetch(ta.getAttribute('data-preview'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } })
        .then(function (r) { return r.json(); })
        .then(function (j) { target.innerHTML = j.html; })
        .catch(function () {});
    }
    ta.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(render, 400); });
    if (target && !target.innerHTML.trim() && ta.value.trim()) { render(); }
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
