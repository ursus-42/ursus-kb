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
    await page.click('.mde-tabs [data-mode="preview"]');
    await page.waitForSelector('.mde-preview .callout-tip', { timeout: 5000 });
    ok('Vorschau zeigt den Hinweiskasten');
    if (edErrors.length) { fail('Editor ohne Skriptfehler', edErrors.join(' | ')); } else { ok('Editor ohne Skriptfehler'); }
    if (errors.length) { fail('Editor ohne CSP-Fehler', errors.join(' | ')); } else { ok('Editor ohne CSP-Fehler'); }

    // Hell/Dunkel (Änderungswunsch 1)
    page.on('dialog', (d) => d.accept());
    await page.goto(base + '/');
    await page.click('[data-theme-toggle]');
    const t1 = await page.getAttribute('html', 'data-theme');
    await page.reload();
    const t2 = await page.getAttribute('html', 'data-theme');
    await page.click('[data-theme-toggle]');
    const t3 = await page.getAttribute('html', 'data-theme');
    if (t1 === 'light' && t2 === 'light' && t3 === 'dark') { ok('Design umschaltbar und gemerkt'); } else { fail('Design umschalten', [t1, t2, t3].join('/')); }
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
