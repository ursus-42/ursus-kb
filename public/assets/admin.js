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
  // Formatvorlage im Markdown-Textfeld: vorhandene #-Präfixe der markierten Zeilen ersetzen
  function setHeadingPrefix(ta, prefix) {
    var s = ta.selectionStart, e = ta.selectionEnd, v = ta.value;
    var ls = v.lastIndexOf('\n', s - 1) + 1;
    var le = v.indexOf('\n', e); if (le < 0) { le = v.length; }
    var out = v.slice(ls, le).split('\n').map(function (l) { return prefix + l.replace(/^#{1,6}\s+/, ''); }).join('\n');
    ta.value = v.slice(0, ls) + out + v.slice(le);
    ta.focus();
    fire(ta);
  }
  function mdAction(ta, what, b) {
    switch (what) {
      case 'bold': wrap(ta, '**', '**', 'fett'); break;
      case 'italic': wrap(ta, '*', '*', 'kursiv'); break;
      case 'strike': wrap(ta, '~~', '~~', 'durchgestrichen'); break;
      case 'ul': linePrefix(ta, '- '); break;
      case 'ol': linePrefix(ta, '', true); break;
      case 'link': wrap(ta, '[', '](https://)', 'Linktext'); break;
      case 'code': wrap(ta, '`', '`', 'Code'); break;
      case 'codeblock': wrap(ta, '\n```\n', '\n```\n', 'Code'); break;
      case 'hr': block(ta, '---'); break;
      case 'table': block(ta, '| Spalte 1 | Spalte 2 |\n| --- | --- |\n| Wert | Wert |'); break;
      case 'callout': block(ta, '> [!' + b.getAttribute('data-kind') + ']\n> Text'); break;
      case 'farbe': if (b.getAttribute('data-color')) { wrap(ta, '[', ']{.' + b.getAttribute('data-color') + '}', 'Text'); } break;
    }
  }
  function visualAction(ed, what, b) {
    var c = ed.chain().focus();
    // Bild bleibt nach einer Änderung ausgewählt (Bildleiste bleibt sichtbar)
    function imgUpdate(attrs) {
      var pos = ed.state.selection.from;
      ed.chain().focus().updateAttributes('image', attrs).setNodeSelection(pos).run();
    }
    switch (what) {
      case 'undo': c.undo().run(); break;
      case 'redo': c.redo().run(); break;
      case 'bold': c.toggleBold().run(); break;
      case 'italic': c.toggleItalic().run(); break;
      case 'strike': c.toggleStrike().run(); break;
      case 'code': c.toggleCode().run(); break;
      case 'codeblock': c.toggleCodeBlock().run(); break;
      case 'ul': c.toggleBulletList().run(); break;
      case 'ol': c.toggleOrderedList().run(); break;
      case 'hr': c.setHorizontalRule().run(); break;
      case 'link': editLink(ed); break;
      case 'table': c.insertTable({ rows: 3, cols: 2, withHeaderRow: true }).run(); break;
      case 'rowBefore': c.addRowBefore().run(); break;
      case 'rowAfter': c.addRowAfter().run(); break;
      case 'colBefore': c.addColumnBefore().run(); break;
      case 'colAfter': c.addColumnAfter().run(); break;
      case 'delrow': c.deleteRow().run(); break;
      case 'delcol': c.deleteColumn().run(); break;
      case 'deltable': c.deleteTable().run(); break;
      case 'callout': c.setCallout(b.getAttribute('data-kind')).run(); break;
      case 'farbe': if (b.getAttribute('data-color')) { c.setFarbe(b.getAttribute('data-color')).run(); } else { c.unsetFarbe().run(); } break;
      case 'imgFrame': imgUpdate({ frame: !ed.getAttributes('image').frame }); break;
      case 'imgAlign': {
        var al = b.getAttribute('data-align');
        imgUpdate({ align: ed.getAttributes('image').align === al ? null : al });
        break;
      }
      case 'imgSize': imgUpdate({ width: null, height: null }); break;
      case 'imgAlt': {
        var alt = window.prompt('Beschreibung des Bildes (für Screenreader und Suchmaschinen):', ed.getAttributes('image').alt || '');
        if (alt !== null) { ed.chain().focus().updateAttributes('image', { alt: alt.trim() }).run(); } else { ed.commands.focus(); }
        break;
      }
      case 'imgDelete': c.deleteSelection().run(); break;
    }
  }
  function editLink(ed) {
    var old = ed.getAttributes('link').href || 'https://';
    var href = window.prompt('Adresse des Links (leer = Link entfernen):', old);
    if (href === null) { ed.commands.focus(); return; }
    href = href.trim();
    var c = ed.chain().focus();
    if (href === '') { c.extendMarkRange('link').unsetLink().run(); return; }
    if (ed.state.selection.empty && !ed.isActive('link')) {
      c.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href: href } }] }).run();
    } else {
      c.extendMarkRange('link').setLink({ href: href }).run();
    }
  }
  // Bild hochladen → Promise mit {src, alt} (oder null)
  function uploadImage(url, file) {
    var fd = new FormData();
    fd.append('file', file);
    fd.append('_csrf', csrf());
    return fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': csrf() } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.error) { alert(j.error); return null; }
        var alt = (j.markdown.match(/^!\[([^\]]*)\]/) || [])[1] || '';
        return { src: j.url, alt: alt, markdown: j.markdown };
      })
      .catch(function () { alert('Das Bild konnte nicht hochgeladen werden.'); return null; });
  }
  // draw.io-Zeichnungen (Änderungswunsch 16): Editor von embed.diagrams.net im Fenster, Austausch nur per postMessage.
  // Gespeichert wird ein PNG mit eingebetteter Zeichnung (xmlpng) in /media – im Frontend ein normales Bild.
  var DRAWIO = 'https://embed.diagrams.net';
  function openDrawio(pngDataUrl) {
    return new Promise(function (resolve) {
      var wrap = document.createElement('div');
      wrap.className = 'drawio-modal';
      wrap.setAttribute('role', 'dialog');
      wrap.setAttribute('aria-label', 'Zeichnung bearbeiten (draw.io)');
      var frame = document.createElement('iframe');
      frame.title = 'draw.io';
      frame.src = DRAWIO + '/?embed=1&proto=json&spin=1&lang=de&saveAndExit=1&noSaveBtn=1&libraries=1&ui=kennedy';
      wrap.appendChild(frame);
      document.body.appendChild(wrap);
      document.documentElement.classList.add('has-modal');
      var done = false;
      function close(result) {
        if (done) { return; }
        done = true;
        window.removeEventListener('message', onMsg);
        wrap.remove();
        document.documentElement.classList.remove('has-modal');
        resolve(result);
      }
      function post(o) { frame.contentWindow.postMessage(JSON.stringify(o), DRAWIO); }
      function onMsg(ev) {
        if (ev.origin !== DRAWIO || ev.source !== frame.contentWindow || typeof ev.data !== 'string') { return; }
        var m; try { m = JSON.parse(ev.data); } catch (e) { return; }
        if (m.event === 'init') { post(pngDataUrl ? { action: 'load', autosave: 0, xmlpng: pngDataUrl, title: 'Zeichnung' } : { action: 'load', autosave: 0, xml: '', title: 'Zeichnung' }); }
        else if (m.event === 'save') { post({ action: 'export', format: 'xmlpng', spinKey: 'saving', scale: 1, border: 10 }); }
        else if (m.event === 'export') {
          var d = String(m.data || '');
          if (d.indexOf('data:image/png;base64,') !== 0) { close(null); return; }
          var bin = atob(d.slice(22)), arr = new Uint8Array(bin.length);
          for (var i = 0; i < bin.length; i++) { arr[i] = bin.charCodeAt(i); }
          close(new File([arr], 'zeichnung.png', { type: 'image/png' }));
        }
        else if (m.event === 'exit') { close(null); }
      }
      window.addEventListener('message', onMsg);
    });
  }
  function toDataUrl(src) {
    return fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.blob(); }).then(function (b) {
      return new Promise(function (res) { var fr = new FileReader(); fr.onload = function () { res(String(fr.result)); }; fr.readAsDataURL(b); });
    });
  }
  var ACTIVE = { bold: 'bold', italic: 'italic', strike: 'strike', code: 'code', ul: 'bulletList', ol: 'orderedList', link: 'link' };

  document.querySelectorAll('[data-md-editor]').forEach(function (box) {
    var ta = box.querySelector('textarea.mde-source');
    var visual = box.querySelector('.mde-visual');
    var preview = box.querySelector('.mde-preview');
    var bar = box.querySelector('.md-toolbar');
    var tabs = box.querySelectorAll('.mde-tabs [data-mode]');
    var fmt = bar.querySelector('select[data-md-format]');
    var tableTools = bar.querySelector('.mde-table-tools');
    var imageTools = bar.querySelector('.mde-image-tools');
    var codeTools = bar.querySelector('.mde-code-tools');
    var langSel = bar.querySelector('select[data-md-lang]');
    var colorBar = bar.querySelector('[data-farbe-now]');
    var menus = bar.querySelectorAll('details.mde-menu');
    var up = bar.querySelector('input[data-upload]');
    var api = null, synced = ta.value, mode = 'markdown';
    var hasVisual = !!(window.KbEditor && window.KbEditor.create);

    function refresh() {
      if (!api || mode !== 'normal') {
        bar.querySelectorAll('[aria-pressed]').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
        tableTools.hidden = true;
        imageTools.hidden = true;
        codeTools.hidden = true;
        colorBar.setAttribute('data-farbe-now', '');
        return;
      }
      var ed = api.editor;
      Object.keys(ACTIVE).forEach(function (k) {
        var btn = bar.querySelector('button[data-md="' + k + '"][aria-pressed]');
        if (btn) { btn.setAttribute('aria-pressed', ed.isActive(ACTIVE[k]) ? 'true' : 'false'); }
      });
      var v = 'p';
      [2, 3, 4].forEach(function (l) { if (ed.isActive('heading', { level: l })) { v = 'h' + l; } });
      if (ed.isActive('heading', { level: 1 })) { v = 'h2'; }
      if (ed.isActive('codeBlock')) { v = 'codeblock'; }
      fmt.value = v;
      tableTools.hidden = !ed.isActive('table');
      var isCode = ed.isActive('codeBlock');
      codeTools.hidden = !isCode;
      if (isCode) {
        var lg = String(ed.getAttributes('codeBlock').language || '').toLowerCase();
        langSel.value = window.KbEditor.canonical(lg) || '';
      }
      var isImg = ed.isActive('image');
      imageTools.hidden = !isImg;
      if (isImg) {
        var ia = ed.getAttributes('image');
        imageTools.querySelector('[data-md="drawioEdit"]').hidden = !ia.drawio;
        imageTools.querySelector('[data-md="imgFrame"]').setAttribute('aria-pressed', ia.frame ? 'true' : 'false');
        imageTools.querySelectorAll('[data-md="imgAlign"]').forEach(function (x) { x.setAttribute('aria-pressed', ia.align === x.getAttribute('data-align') ? 'true' : 'false'); });
      }
      colorBar.setAttribute('data-farbe-now', ed.getAttributes('farbe').color || '');
      bar.querySelector('button[data-md="undo"]').disabled = !ed.can().undo();
      bar.querySelector('button[data-md="redo"]').disabled = !ed.can().redo();
    }
    function ensureVisual() {
      if (api || !hasVisual) { return; }
      try {
        api = window.KbEditor.create(visual, ta.value, {
          onChange: function () { ta.value = synced = api.getMarkdown(); fire(ta); },
          upload: function (file) { return up ? uploadImage(up.getAttribute('data-upload'), file) : Promise.resolve(null); }
        });
        synced = ta.value;
        api.editor.on('transaction', refresh);
        api.editor.on('focus', refresh);
        visual.addEventListener('keydown', function (e) {
          if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k') { e.preventDefault(); editLink(api.editor); }
        });
      } catch (err) { hasVisual = false; api = null; }
    }
    function renderPreview() {
      var fd = new FormData();
      fd.append('body', ta.value);
      fd.append('_csrf', csrf());
      preview.textContent = 'Vorschau wird geladen …';
      fetch(box.getAttribute('data-preview'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf() } })
        .then(function (r) { return r.json(); })
        .then(function (j) { preview.innerHTML = j.html; if (window.kbTerminals) { window.kbTerminals(preview); } })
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
      refresh();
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
      if (what === 'drawio' || what === 'drawioEdit') { drawio(what === 'drawioEdit'); menus.forEach(function (mn) { mn.open = false; }); return; }
      if (mode === 'normal' && api) { visualAction(api.editor, what, b); } else { mdAction(ta, what, b); }
      menus.forEach(function (mn) { if (mn.contains(b)) { mn.open = false; } });
    });
    fmt.addEventListener('change', function () {
      var v = fmt.value;
      if (mode === 'normal' && api) {
        var c = api.editor.chain().focus();
        if (v === 'p') { c.setParagraph().run(); }
        else if (v === 'codeblock') { c.setCodeBlock().run(); }
        else { c.setHeading({ level: parseInt(v.slice(1), 10) }).run(); }
      } else if (v === 'codeblock') {
        wrap(ta, '\n```\n', '\n```\n', 'Code');
      } else {
        setHeadingPrefix(ta, v === 'p' ? '' : '#'.repeat(parseInt(v.slice(1), 10)) + ' ');
      }
    });
    langSel.addEventListener('change', function () {
      if (mode === 'normal' && api) { api.editor.chain().focus().updateAttributes('codeBlock', { language: langSel.value || null }).run(); }
    });
    // Menü «Einfügen» schliesst bei Klick daneben oder Escape
    menus.forEach(function (menu) {
      document.addEventListener('click', function (e) { if (menu.open && !menu.contains(e.target)) { menu.open = false; } });
      menu.addEventListener('keydown', function (e) { if (e.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); } });
      menu.addEventListener('toggle', function () { if (menu.open) { menus.forEach(function (o) { if (o !== menu) { o.open = false; } }); } });
    });
    var inc = bar.querySelector('select[data-md-include]');
    if (inc) {
      inc.addEventListener('change', function () {
        if (!inc.value) { return; }
        if (mode === 'normal' && api) { api.editor.chain().focus().insertInclude(inc.value).run(); } else { block(ta, '{{include:' + inc.value + '}}'); }
        inc.value = '';
        menus.forEach(function (mn) { mn.open = false; });
      });
    }
    if (up) {
      up.addEventListener('change', function () {
        if (!up.files.length) { return; }
        uploadImage(up.getAttribute('data-upload'), up.files[0]).then(function (img) {
          if (!img) { return; }
          if (mode === 'normal' && api) { api.editor.chain().focus().setImage({ src: img.src, alt: img.alt }).run(); } else { block(ta, img.markdown); }
        }).finally(function () { up.value = ''; });
      });
    }
    var repl = bar.querySelector('input[data-replace]');
    if (repl && up) {
      repl.addEventListener('change', function () {
        if (!repl.files.length || !api) { return; }
        uploadImage(up.getAttribute('data-upload'), repl.files[0]).then(function (img) {
          if (img) { api.editor.chain().focus().updateAttributes('image', { src: img.src, alt: api.editor.getAttributes('image').alt || img.alt }).run(); }
        }).finally(function () { repl.value = ''; });
      });
    }
    function drawio(edit) {
      if (!up) { return; }
      var ed = mode === 'normal' && api ? api.editor : null;
      var pos = ed ? ed.state.selection.from : null;
      var attrs = edit && ed ? ed.getAttributes('image') : null;
      (attrs && attrs.src ? toDataUrl(attrs.src) : Promise.resolve(null)).then(openDrawio).then(function (file) {
        if (!file) { if (ed) { ed.commands.focus(); } return; }
        return uploadImage(up.getAttribute('data-upload'), file).then(function (img) {
          if (!img) { return; }
          if (ed && attrs) {
            ed.chain().focus().setNodeSelection(pos).updateAttributes('image', { src: img.src, drawio: true }).setNodeSelection(pos).run();
          } else if (ed) {
            ed.chain().focus().insertContent({ type: 'image', attrs: { src: img.src, alt: 'Zeichnung', drawio: true } }).run();
          } else {
            block(ta, '![Zeichnung](' + img.src + '){.drawio}');
          }
        });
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
        var rem = document.querySelector('[data-remember]');
        return post(btn.getAttribute('data-passkey-verify'), {
          remember: !!(rem && rem.checked),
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

// Kategorie: Darstellung Ordner / Symbol / Bild (Änderungswunsch 14)
(function () {
  document.querySelectorAll('[data-look]').forEach(function (fs) {
    function upd() {
      var v = (fs.querySelector('input[name="look"]:checked') || {}).value;
      fs.querySelectorAll('[data-look-part]').forEach(function (p) { p.hidden = p.getAttribute('data-look-part') !== v; });
    }
    fs.addEventListener('change', function (ev) {
      if (ev.target.name === 'image' && ev.target.files.length) { fs.querySelector('input[name="look"][value="image"]').checked = true; }
      upd();
    });
    upd();
  });
})();

/* Kategorienwahl: Filter, gewählte als Chips, Hauptkategorien zuklappbar (Änderungswunsch 20) */
(function () {
  var box = document.querySelector('[data-catpick]');
  var input = document.querySelector('[data-catfilter]');
  var chips = document.querySelector('[data-catchips]');
  if (!box || !input) { return; }
  var rows = Array.prototype.slice.call(box.querySelectorAll('label[data-depth]'));
  var none = box.querySelector('.catpick-none');
  var fold = function (t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
  // Eltern bestimmen (Liste ist in Baumreihenfolge)
  var stack = [];
  rows.forEach(function (row) {
    var d = +row.getAttribute('data-depth');
    stack.length = d;
    row._parents = stack.slice();
    row._name = row.querySelector('.catpick-name').textContent;
    row._children = [];
    if (d > 0 && stack[d - 1]) { stack[d - 1]._children.push(row); }
    stack[d] = row;
  });
  var descendants = function (row) {
    var out = [];
    row._children.forEach(function (c) { out.push(c); out = out.concat(descendants(c)); });
    return out;
  };
  // Zuklappen für Hauptkategorien mit Unterkategorien
  rows.forEach(function (row) {
    if (row._children.length === 0 || +row.getAttribute('data-depth') !== 0) { return; }
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'catpick-fold'; b.setAttribute('aria-expanded', 'true');
    b.setAttribute('aria-label', row._name + ' auf- oder zuklappen'); b.textContent = '▾';
    b.addEventListener('click', function (e) {
      e.preventDefault();
      var open = b.getAttribute('aria-expanded') !== 'true';
      b.setAttribute('aria-expanded', open ? 'true' : 'false'); b.textContent = open ? '▾' : '▸';
      descendants(row).forEach(function (c) { c.classList.toggle('is-folded', !open); });
    });
    row.insertBefore(b, row.firstChild);
  });
  var apply = function () {
    var q = fold(input.value.trim());
    var shown = 0;
    rows.forEach(function (row) { row.classList.remove('is-hit'); row.hidden = q !== ''; });
    rows.forEach(function (row) {
      if (q === '' ) { shown++; return; }
      if (fold(row._name).indexOf(q) === -1) { return; }
      row.hidden = false; row.classList.add('is-hit'); shown++;
      row._parents.forEach(function (p) { if (p) { p.hidden = false; } });
    });
    box.classList.toggle('is-filtered', q !== '');
    if (none) { none.hidden = shown > 0; }
  };
  var renderChips = function () {
    if (!chips) { return; }
    chips.textContent = '';
    rows.forEach(function (row) {
      var cb = row.querySelector('input');
      if (!cb.checked) { return; }
      var c = document.createElement('span'); c.className = 'chip catpick-chip';
      var path = row._parents.filter(Boolean).map(function (p) { return p._name; }).concat([row._name]).join(' › ');
      c.appendChild(document.createTextNode(path));
      var x = document.createElement('button'); x.type = 'button'; x.textContent = '×';
      x.setAttribute('aria-label', row._name + ' entfernen');
      x.addEventListener('click', function () { cb.checked = false; renderChips(); });
      c.appendChild(x); chips.appendChild(c);
    });
  };
  input.addEventListener('input', apply);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { // Enter wählt den einzigen bzw. ersten Treffer, statt das Formular zu senden
      e.preventDefault();
      var hit = box.querySelector('label.is-hit input');
      if (hit) { hit.checked = !hit.checked; renderChips(); }
    }
    if (e.key === 'Escape') { input.value = ''; apply(); }
  });
  box.addEventListener('change', renderChips);
  renderChips();
})();
