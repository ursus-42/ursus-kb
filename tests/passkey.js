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
