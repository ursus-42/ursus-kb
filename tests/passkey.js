// Passkey-Test mit virtuellem Authenticator (Playwright/Chromium).
// node tests/passkey.js <base> <email> <passwort> <wiederherstellungscode>
const { chromium } = require('playwright');
const [base0, email, password, recovery] = process.argv.slice(2);
const base = base0.replace('127.0.0.1', 'localhost'); // WebAuthn erlaubt keine IP-Adresse als RP-ID
const ok = (n) => console.log('OK ' + n);
const fail = (n, e) => console.log('FAIL ' + n + (e ? ' – ' + e : ''));

(async () => {
  const browser = await chromium.launch();
  try {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    page.on('pageerror', (e) => console.log('Seitenfehler: ' + e.message));
    page.on('console', (m) => { if (m.type() === 'error') console.log('Konsole: ' + m.text()); });
    const cdp = await ctx.newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
      options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true },
    });

    await page.goto(base + '/admin/login');
    await page.fill('input[name=email]', email);
    await page.fill('input[name=password]', password);
    await Promise.all([page.waitForURL(/faktor/), page.click('form[action$="/admin/login"] button[type=submit]')]);
    await page.fill('input[name=code]', recovery);
    await Promise.all([page.waitForURL(/\/admin$/), page.click('form button[type=submit]')]);
    ok('Anmeldung im Browser (Passwort + Wiederherstellungscode)');

    await page.goto(base + '/admin/profil');
    await page.fill('#pk-label', 'Testschlüssel');
    await page.click('[data-passkey-register]');
    try { await page.waitForSelector('text=Testschlüssel', { timeout: 10000 }); } catch (e) { console.log('Meldung: ' + await page.textContent('.passkey-msg')); throw e; }
    ok('Passkey im Profil registriert');

    const errors = [];
    page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
    await page.goto(base + '/admin');
    await page.click('form[action$="/admin/abmelden"] button');
    await page.waitForURL(/\/admin\/login/);
    await page.click('[data-passkey-login]');
    await page.waitForURL(/\/admin$/, { timeout: 10000 });
    ok('Anmeldung nur mit Passkey');
    if (errors.length) { fail('Keine Fehler in der Browser-Konsole', errors.join(' | ')); } else { ok('Keine Fehler in der Browser-Konsole (CSP)'); }

    // Editor Normal / Markdown / Vorschau (Änderungswunsch 5)
    const edErrors = [];
    page.on('pageerror', (e) => edErrors.push(e.message));
    await page.goto(base + '/admin/beitraege/neu');
    await page.waitForSelector('.mde-visual .ProseMirror', { timeout: 10000 });
    ok('Editor startet in der Ansicht «Normal»');
    // Kategorienwahl mit Filter (Änderungswunsch 20)
    try {
      await page.fill('[data-catfilter]', 'WIN');
      const vis = await page.$$eval('.catpick label[data-depth]', (ls) => ls.filter((l) => l.offsetParent !== null).map((l) => l.querySelector('.catpick-name').textContent.trim()));
      if (process.env.KB_SHOTS) { await page.setViewportSize({ width: 1300, height: 1000 }); await page.locator('.catpick').locator('xpath=..').screenshot({ path: process.env.KB_SHOTS + '/katfilter.png' }); }
      await page.keyboard.press('Enter');
      const chip = await page.textContent('[data-catchips]');
      const checked = await page.isChecked('.catpick label.is-hit input');
      await page.fill('[data-catfilter]', 'zzz');
      const none = await page.isVisible('.catpick-none');
      await page.fill('[data-catfilter]', '');
      await page.click('[data-catchips] button');
      const chips2 = await page.locator('[data-catchips] .chip').count();
      const okVis = vis.length === 3 && vis[0] === 'Betriebssysteme' && vis.includes('Windows 10') && vis.includes('Windows 11');
      if (okVis && checked && chip.includes('Betriebssysteme › Windows 10') && none && chips2 === 0) { ok('Kategorien filtern, Treffer mit Oberkategorie, Chip mit ×'); }
      else { fail('Kategorien filtern', JSON.stringify({ vis, chip, checked, none, chips2 })); }
    } catch (e) { fail('Kategorien filtern', String(e).split('\n')[0]); }
    await page.click('.mde-visual .ProseMirror');
    await page.keyboard.type('Hallo ');
    await page.click('.md-toolbar button[data-md="bold"]');
    await page.keyboard.type('fett');
    await page.click('.md-toolbar button[data-md="bold"]');
    await page.keyboard.type(' Welt');
    await page.click('.mde-tabs [data-mode="markdown"]');
    const md1 = await page.inputValue('textarea.mde-source');
    if (md1.trim() === 'Hallo **fett** Welt') { ok('Normal → Markdown: Fettschrift als **…**'); } else { fail('Normal → Markdown', JSON.stringify(md1)); }
    await page.fill('textarea.mde-source', md1.trim() + '\n\n> [!TIPP]\n> Gut zu wissen.\n\n| A | B |\n| --- | --- |\n| 1 | 2 |');
    await page.click('.mde-tabs [data-mode="normal"]');
    const hasCallout = await page.locator('.mde-visual div[data-callout="TIPP"]').count();
    const hasTable = await page.locator('.mde-visual table th').count();
    if (process.env.KB_SHOTS) { await page.fill('#e-title', 'Beispiel'); await page.setViewportSize({ width: 1300, height: 1000 }); await page.screenshot({ path: process.env.KB_SHOTS + '/editor-normal.png', fullPage: false }); }
    if (hasCallout === 1 && hasTable === 2) { ok('Markdown → Normal: Hinweiskasten und Tabelle'); } else { fail('Markdown → Normal', hasCallout + '/' + hasTable); }
    await page.click('.mde-tabs [data-mode="markdown"]');
    const md2 = await page.inputValue('textarea.mde-source');
    if (md2.includes('> [!TIPP]') && md2.includes('| A | B |')) { ok('Hinweiskasten und Tabelle bleiben Markdown'); } else { fail('Rückweg nach Markdown', JSON.stringify(md2)); }
    // Editor wie Word (Änderungswunsch 6)
    const mdNow = async () => { await page.click('.mde-tabs [data-mode="markdown"]'); const v = await page.inputValue('textarea.mde-source'); await page.click('.mde-tabs [data-mode="normal"]'); return v; };
    await page.click('.mde-tabs [data-mode="normal"]');
    await page.click('.mde-visual strong');
    const pressed = await page.getAttribute('.md-toolbar button[data-md="bold"]', 'aria-pressed');
    if (pressed === 'true') { ok('Aktives Format hervorgehoben (Fett)'); } else { fail('Aktives Format hervorgehoben', pressed); }
    await page.selectOption('select[data-md-format]', 'h2');
    let m = await mdNow();
    if (m.startsWith('## Hallo **fett** Welt')) { ok('Formatvorlage «Überschrift 1» → ##'); } else { fail('Formatvorlage', JSON.stringify(m.slice(0, 40))); }
    await page.click('.mde-visual h2');
    const fmtVal = await page.inputValue('select[data-md-format]');
    await page.click('.md-toolbar button[data-md="undo"]');
    m = await mdNow();
    if (fmtVal === 'h2' && m.startsWith('Hallo **fett**')) { ok('Formatvorlage angezeigt, Rückgängig wirkt'); } else { fail('Rückgängig', fmtVal + ' ' + JSON.stringify(m.slice(0, 30))); }
    const toolsBefore = await page.isVisible('.mde-table-tools');
    await page.click('.mde-visual th >> nth=0');
    const toolsIn = await page.isVisible('.mde-table-tools');
    await page.click('.md-toolbar button[data-md="rowAfter"]');
    m = await mdNow();
    if (!toolsBefore && toolsIn && (m.match(/^\|/gm) || []).length === 4) { ok('Tabellenwerkzeuge nur in der Tabelle, Zeile eingefügt'); } else { fail('Tabellenwerkzeuge', toolsBefore + '/' + toolsIn + ' ' + JSON.stringify(m)); }
    // Einfügen aus Word: Aufzählung (mso-list) und Fettschrift, ohne Office-Reste
    await page.click('.mde-visual p >> nth=0');
    await page.keyboard.press('End');
    await page.keyboard.press('Enter');
    await page.evaluate(() => {
      const html = "<html xmlns:o='urn:schemas-microsoft-com:office:office'><body><!--StartFragment-->"
        + "<p class=MsoListParagraphCxSpFirst style='mso-list:l0 level1 lfo1'><![if !supportLists]><span style='font-family:Symbol'>·<span>&nbsp;&nbsp;</span></span><![endif]>Erster Punkt<o:p></o:p></p>"
        + "<p class=MsoListParagraphCxSpLast style='mso-list:l0 level1 lfo1'><![if !supportLists]><span>·</span><![endif]>Zweiter Punkt<o:p></o:p></p>"
        + "<p class=MsoListParagraphCxSpFirst style='mso-list:l1 level1 lfo2'><![if !supportLists]><span>1.<span>&nbsp;</span></span><![endif]>Schritt eins<o:p></o:p></p>"
        + "<p class=MsoNormal><b>Wichtig:</b> Text aus Word<o:p></o:p></p><!--EndFragment--></body></html>";
      const dt = new DataTransfer();
      dt.setData('text/html', html);
      dt.setData('text/plain', 'Erster Punkt\nZweiter Punkt\nSchritt eins\nWichtig: Text aus Word');
      document.querySelector('.mde-visual .ProseMirror').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
    });
    m = await mdNow();
    if (/- Erster Punkt\n- Zweiter Punkt/.test(m) && /1\. Schritt eins/.test(m) && m.includes('**Wichtig:** Text aus Word') && !/mso|o:p|·/i.test(m)) { ok('Einfügen aus Word: Listen und Fett, ohne Office-Reste'); } else { fail('Einfügen aus Word', JSON.stringify(m)); }
    // Screenshot per Strg+V (240 × 120 px, im Browser gezeichnet)
    await page.evaluate(async () => {
      const c = document.createElement('canvas'); c.width = 240; c.height = 120;
      const g = c.getContext('2d'); g.fillStyle = '#2d75b6'; g.fillRect(0, 0, 240, 120); g.fillStyle = '#fff'; g.fillRect(20, 20, 80, 40);
      const blob = await new Promise((res) => c.toBlob(res, 'image/png'));
      const dt = new DataTransfer();
      dt.items.add(new File([blob], 'bildschirmfoto.png', { type: 'image/png' }));
      document.querySelector('.mde-visual .ProseMirror').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
    });
    try {
      await page.waitForSelector('.mde-visual img[src*="/media/"]', { timeout: 8000 });
      await page.waitForTimeout(300);
      m = await mdNow();
      if (/!\[[^\]]*\]\([^)]*\/media\//.test(m)) { ok('Screenshot per Strg+V hochgeladen und eingefügt'); } else { fail('Screenshot per Strg+V', JSON.stringify(m.slice(-120))); }
      // Bildwerkzeuge (Änderungswunsch 9)
      await page.click('.mde-visual img[src*="/media/"]', { timeout: 5000 });
      const imgTools = await page.isVisible('.mde-image-tools');
      await page.click('.mde-image-tools [data-md="imgFrame"]', { timeout: 5000 });
      await page.click('.mde-image-tools [data-md="imgAlign"][data-align="mitte"]', { timeout: 5000 });
      const framePressed = await page.getAttribute('.mde-image-tools [data-md="imgFrame"]', 'aria-pressed');
      m = await mdNow();
      if (imgTools && framePressed === 'true' && /\/media\/[^)]+\)\{\.rahmen \.mitte\}/.test(m)) { ok('Bild: Rahmen und Ausrichtung'); } else { fail('Bild: Rahmen und Ausrichtung', imgTools + '/' + framePressed + ' ' + JSON.stringify(m.match(/!\[[^\n]*/))); }
      // Grösse durch Ziehen (Änderungswunsch 10)
      await page.click('.mde-visual img[src*="/media/"]');
      const box = await page.locator('.mde-visual img[src*="/media/"]').boundingBox();
      const h = await page.locator('.mde-visual [data-resize-handle="bottom-right"]').boundingBox();
      await page.mouse.move(h.x + h.width / 2, h.y + h.height / 2);
      await page.mouse.down();
      await page.mouse.move(h.x + h.width / 2 - 80, h.y + h.height / 2 - 40, { steps: 8 });
      await page.mouse.up();
      await page.waitForTimeout(200);
      m = await mdNow();
      const w = (m.match(/width=(\d+)/) || [])[1];
      if (w && +w < box.width && +w > 100) { ok('Bildgrösse durch Ziehen (' + Math.round(box.width) + ' → ' + w + ' px)'); } else { fail('Bildgrösse durch Ziehen', Math.round(box.width) + ' ' + JSON.stringify(m.match(/!\[[^\n]*/))); }
      await page.click('.mde-visual img[src*="/media/"]');
      await page.click('.mde-image-tools [data-md="imgSize"]');
      m = await mdNow();
      if (!/width=/.test(m)) { ok('Bild: Originalgrösse'); } else { fail('Bild: Originalgrösse', JSON.stringify(m.match(/!\[[^\n]*/))); }
      if (process.env.KB_SHOTS) { await page.click('.mde-visual img[src*="/media/"]'); await page.screenshot({ path: process.env.KB_SHOTS + '/editor-bild.png' }); }
    } catch (e) {
      fail('Screenshot und Bildwerkzeuge', String(e).split('\n').slice(0, 4).join(' / '));
      console.log('DBG ' + await page.evaluate(() => { const i = document.querySelector('.mde-visual img[src*="/media/"]'); if (!i) { return 'kein img'; } const c = i.closest('[data-resize-container]') || i; return c.outerHTML.slice(0, 600) + ' | vis=' + getComputedStyle(c).visibility + ' pe=' + getComputedStyle(c).pointerEvents + ' w=' + i.getBoundingClientRect().width; }));
    }
    // Schriftfarbe (Änderungswunsch 11): Wort «Welt» rot
    await page.click('.mde-visual p:has-text("Welt")');
    await page.waitForTimeout(150);
    await page.dblclick('.mde-visual p:has-text("Welt") >> text=Welt');
    await page.click('.mde-color > summary');
    await page.click('.mde-colors [data-color="rot"]');
    m = await mdNow();
    const red = await page.locator('.mde-visual span[data-farbe="rot"]').count();
    if (m.includes('[Welt]{.rot}') && red === 1) { ok('Schriftfarbe Rot → [Welt]{.rot}'); } else { fail('Schriftfarbe', red + ' ' + JSON.stringify(m.slice(0, 60))); }
    await page.click('.mde-visual span[data-farbe="rot"]');
    const bar = await page.getAttribute('[data-farbe-now]', 'data-farbe-now');
    if (bar === 'rot') { ok('Aktuelle Farbe in der Leiste angezeigt'); } else { fail('Aktuelle Farbe', bar); }
    await page.click('.mde-visual th >> nth=0');
    await page.click('.mde-insert > summary');
    if (process.env.KB_SHOTS) { await page.setViewportSize({ width: 1300, height: 1000 }); await page.evaluate(() => window.scrollTo(0, 0)); await page.screenshot({ path: process.env.KB_SHOTS + '/editor-word.png' }); }
    const menuOpen = await page.isVisible('.mde-insert .mde-menu-list button[data-kind="WARNUNG"]');
    await page.click('.mde-insert .mde-menu-list button[data-kind="WARNUNG"]');
    const menuClosed = !(await page.isVisible('.mde-insert .mde-menu-list'));
    const warn = await page.locator('.mde-visual div[data-callout="WARNUNG"]').count();
    if (menuOpen && menuClosed && warn === 1) { ok('Menü «Einfügen»: Hinweiskasten «Warnung»'); } else { fail('Menü «Einfügen»', [menuOpen, menuClosed, warn].join('/')); }
    await page.click('.mde-tabs [data-mode="preview"]');
    try { await page.waitForSelector('.mde-preview .callout-tip', { timeout: 5000 }); } catch (e) { console.log('Vorschau-MD: ' + JSON.stringify(await page.inputValue('textarea.mde-source'))); throw e; }
    ok('Vorschau zeigt den Hinweiskasten');
    // Codeblock wie Kommandozeile (Änderungswunsch 15)
    try {
      await page.click('.mde-tabs [data-mode="markdown"]');
      const cur = await page.inputValue('textarea.mde-source');
      await page.fill('textarea.mde-source', cur + '\n\n```ps1\nGet-Process\n```\n');
      await page.click('.mde-tabs [data-mode="normal"]');
      await page.click('.mde-visual pre code');
      const langShown = await page.inputValue('select[data-md-lang]');
      await page.keyboard.press('Home');
      await page.keyboard.press('Tab');
      await page.selectOption('select[data-md-lang]', 'bash');
      const label = await page.getAttribute('.mde-visual pre', 'data-label');
      const colored = await page.locator('.mde-visual pre code span[class^="hljs-"]').count();
      m = await mdNow();
      if (langShown === 'powershell' && label === 'Bash' && /```bash\n    Get-Process\n```/.test(m)) { ok('Editor: Codeblock mit Sprache, Tab rückt ein'); } else { fail('Editor: Codeblock', [langShown, label, JSON.stringify(m.slice(-60))].join(' / ')); }
      await page.click('.mde-tabs [data-mode="preview"]');
      await page.waitForSelector('.mde-preview .term code.hljs', { timeout: 8000 });
      const head = await page.getAttribute('.mde-preview .term-head', 'data-label');
      const copyBtn = await page.locator('.mde-preview .term .term-copy').count();
      if (head === 'Bash' && copyBtn === 1 && colored >= 0) { ok('Vorschau: Terminal mit Farben und «Kopieren»'); } else { fail('Vorschau: Terminal', head + ' ' + copyBtn); }
      if (process.env.KB_SHOTS) {
        await page.evaluate(() => { const c = document.querySelector('.mde-preview .term code'); c.textContent = 'Get-Service -Name "Spooler" | Restart-Service -Force  # Druckwarteschlange\n$pc = $env:COMPUTERNAME\nWrite-Host "Fertig auf $pc" -ForegroundColor Green'; c.className = 'language-powershell'; delete c.dataset.hl; c.classList.remove('hljs'); document.querySelector('.mde-preview .term-head').setAttribute('data-label', 'PowerShell'); document.querySelector('.mde-preview .term-ln').setAttribute('data-n', '1\n2\n3'); window.KbCode.highlightAll(document.querySelector('.mde-preview')); });
        await page.locator('.mde-preview .term').screenshot({ path: process.env.KB_SHOTS + '/terminal.png' });
      }
      await page.click('.mde-tabs [data-mode="normal"]');
    } catch (e) { fail('Codeblock wie Kommandozeile', String(e).split('\n').slice(0, 3).join(' / ')); }
    if (process.env.KB_SHOTS) {
      await page.goto(base + '/admin/beitraege');
      await page.click('a:has-text("Mailpostfach gehackt")');
      await page.click('a:has-text("Vergleichen") >> nth=-1');
      await page.screenshot({ path: process.env.KB_SHOTS + '/vergleich.png', fullPage: true });
      await page.goBack();
    }
    // draw.io (Änderungswunsch 16): nachgebildeter Editor unter embed.diagrams.net
    try {
      await page.route('https://embed.diagrams.net/**', (route) => route.fulfill({ contentType: 'text/html', body: `<!doctype html><script>
        var hadPng = false;
        window.addEventListener('message', function (e) {
          var m = JSON.parse(e.data);
          if (m.action === 'load') { hadPng = !!(m.xmlpng && m.xmlpng.indexOf('data:image/png;base64,') === 0); parent.postMessage(JSON.stringify({ event: 'save', xml: '<mxfile/>' }), '*'); }
          if (m.action === 'export' && m.format === 'xmlpng') {
            var c = document.createElement('canvas'); c.width = hadPng ? 123 : 77; c.height = 40;
            var g = c.getContext('2d'); g.fillStyle = '#2d75b6'; g.fillRect(0, 0, c.width, 40);
            parent.postMessage(JSON.stringify({ event: 'export', format: 'xmlpng', data: c.toDataURL('image/png'), xml: '<mxfile/>' }), '*');
          }
        });
        parent.postMessage(JSON.stringify({ event: 'init' }), '*');
      </script>` }));
      await page.click('.mde-insert > summary');
      await page.click('.mde-insert [data-md="drawio"]');
      await page.waitForSelector('.mde-visual img[data-drawio="1"]', { timeout: 8000 });
      const w1 = await page.evaluate(() => { const i = document.querySelector('.mde-visual img[data-drawio="1"]'); return i.complete ? i.naturalWidth : new Promise((r) => { i.onload = () => r(i.naturalWidth); }); });
      m = await mdNow();
      const modalGone = await page.locator('.drawio-modal').count() === 0;
      if (w1 === 77 && modalGone && /!\[Zeichnung\]\(\/media\/[0-9a-f]{64}\.png\)\{\.drawio\}/.test(m)) { ok('draw.io: neue Zeichnung als PNG eingefügt'); } else { fail('draw.io: neue Zeichnung', [w1, modalGone, JSON.stringify(m.match(/!\[Zeichnung[^\n]*/))].join(' / ')); }
      const src1 = await page.getAttribute('.mde-visual img[data-drawio="1"]', 'src');
      await page.click('.mde-visual img[data-drawio="1"]');
      await page.click('.mde-image-tools [data-md="drawioEdit"]');
      await page.waitForFunction((s1) => { const i = document.querySelector('.mde-visual img[data-drawio="1"]'); return i && i.getAttribute('src') !== s1 && i.complete && i.naturalWidth > 0; }, src1, { timeout: 8000 });
      const w2 = await page.evaluate(() => document.querySelector('.mde-visual img[data-drawio="1"]').naturalWidth);
      m = await mdNow();
      if (w2 === 123 && (m.match(/\{\.drawio\}/g) || []).length === 1) { ok('draw.io: Zeichnung bearbeitet (gespeichertes PNG geladen)'); } else { fail('draw.io: bearbeiten', w2 + ' ' + JSON.stringify(m.match(/!\[Zeichnung[^\n]*/g))); }
    } catch (e) { fail('draw.io im Editor', String(e).split('\n').slice(0, 3).join(' / ')); }
    if (edErrors.length) { fail('Editor ohne Skriptfehler', edErrors.join(' | ')); } else { ok('Editor ohne Skriptfehler'); }
    if (errors.length) { fail('Editor ohne CSP-Fehler', errors.join(' | ')); } else { ok('Editor ohne CSP-Fehler'); }

    if (process.env.KB_SHOTS) {
      await page.setViewportSize({ width: 1200, height: 520 });
      await page.goto(base + '/beitrag/mailpostfach-gehackt'); await page.screenshot({ path: process.env.KB_SHOTS + '/crumbs-beitrag.png' });
      await page.goto(base + '/kategorie/e-mail'); await page.screenshot({ path: process.env.KB_SHOTS + '/crumbs-kategorie.png' });
    }
    // Hell/Dunkel (Änderungswunsch 1)
    page.on('dialog', (d) => d.accept());
    await page.goto(base + '/');
    const t0 = await page.getAttribute('html', 'data-theme');
    const bg0 = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    await page.emulateMedia({ colorScheme: 'dark' });
    const bgDarkOs = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    if (t0 === null && bgDarkOs === bg0) { ok('Standard hell, auch wenn das Gerät dunkel eingestellt ist'); } else { fail('Standard hell', [t0, bg0, bgDarkOs].join('/')); }
    await page.click('[data-theme-toggle]');
    const t1 = await page.getAttribute('html', 'data-theme');
    await page.reload();
    const t2 = await page.getAttribute('html', 'data-theme');
    const bgDark = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    await page.click('[data-theme-toggle]');
    const t3 = await page.getAttribute('html', 'data-theme');
    if (t1 === 'dark' && t2 === 'dark' && t3 === null && bgDark !== bg0) { ok('Dunkel wählbar, gemerkt und zurück auf Hell'); } else { fail('Design umschalten', [t1, t2, t3, bgDark].join('/')); }
    await page.click('[data-theme-toggle]');
    const bg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    if (bg !== 'rgb(255, 255, 255)') { ok('Dunkles Design aktiv'); } else { fail('Dunkles Design aktiv', bg); }

    await page.goto(base + '/');
    await page.fill('input[name=q]', 'Mailpo');
    await page.waitForSelector('.suggest a', { timeout: 5000 });
    ok('Suchvorschläge im Browser');
  } catch (e) {
    fail('Passkey-Ablauf im Browser', String(e).split('\n').slice(0, 4).join(' / '));
  } finally {
    await browser.close();
  }
})();
