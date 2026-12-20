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
    // Screenshot per Strg+V
    await page.evaluate(() => {
      const b64 = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFElEQVR4nGP8z8DAwMDAxMDAwMAAAB0AA/8OJbsAAAAASUVORK5CYII=';
      const bin = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0));
      const dt = new DataTransfer();
      dt.items.add(new File([bin], 'bildschirmfoto.png', { type: 'image/png' }));
      document.querySelector('.mde-visual .ProseMirror').dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
    });
    try {
      await page.waitForSelector('.mde-visual img', { timeout: 8000 });
      m = await mdNow();
      if (/!\[[^\]]*\]\([^)]*\/media\//.test(m)) { ok('Screenshot per Strg+V hochgeladen und eingefügt'); } else { fail('Screenshot per Strg+V', JSON.stringify(m.slice(-120))); }
    } catch (e) { fail('Screenshot per Strg+V', 'kein Bild im Editor'); }
    await page.click('.mde-visual th >> nth=0');
    await page.click('.mde-menu > summary');
    if (process.env.KB_SHOTS) { await page.setViewportSize({ width: 1300, height: 1000 }); await page.evaluate(() => window.scrollTo(0, 0)); await page.screenshot({ path: process.env.KB_SHOTS + '/editor-word.png' }); }
    const menuOpen = await page.isVisible('.mde-menu-list button[data-kind="WARNUNG"]');
    await page.click('.mde-menu-list button[data-kind="WARNUNG"]');
    const menuClosed = !(await page.isVisible('.mde-menu-list'));
    const warn = await page.locator('.mde-visual div[data-callout="WARNUNG"]').count();
    if (menuOpen && menuClosed && warn === 1) { ok('Menü «Einfügen»: Hinweiskasten «Warnung»'); } else { fail('Menü «Einfügen»', [menuOpen, menuClosed, warn].join('/')); }
    await page.click('.mde-tabs [data-mode="preview"]');
    try { await page.waitForSelector('.mde-preview .callout-tip', { timeout: 5000 }); } catch (e) { console.log('Vorschau-MD: ' + JSON.stringify(await page.inputValue('textarea.mde-source'))); throw e; }
    ok('Vorschau zeigt den Hinweiskasten');
    if (edErrors.length) { fail('Editor ohne Skriptfehler', edErrors.join(' | ')); } else { ok('Editor ohne Skriptfehler'); }
    if (errors.length) { fail('Editor ohne CSP-Fehler', errors.join(' | ')); } else { ok('Editor ohne CSP-Fehler'); }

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
    fail('Passkey-Ablauf im Browser', String(e).split('\n')[0]);
  } finally {
    await browser.close();
  }
})();
