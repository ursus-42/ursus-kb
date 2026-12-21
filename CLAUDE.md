# ursus-kb – Hinweise für Claude

Öffentliche Wissensdatenbank (Hilfethemen für Kundinnen und Kunden) der Ursus Informatik GmbH. Ansprechpartner: Urs
(Du-Form, Deutsch, Schweizer Schreibweise «ss»). Texte für Kundinnen und Kunden in der **Sie-Form**.
Plattform-Wunsch 23 in `ursus-42/ursus-plattform` (`ROADMAP.md`).

**Öffentliches Repository (GPL-3.0):** keine Secrets, Kundendaten, internen Hostnamen, Zugangsdaten, keine Inhalte der
Wissensdatenbank, keine Marke/Logos. `config.php` und `storage/` nie committen.

## Grundsätze

- **Eigenständig:** kein ursus-core, kein Composer, kein Framework. Läuft auf gewöhnlichem Webhosting (PHP ≥ 8.1, MySQL/MariaDB).
  Fremdcode nur vendored in `lib/` bzw. `public/assets/vendor/` mit Lizenzhinweis (Parsedown 1.7.4 MIT, qrcode-generator MIT,
  Editor-Bündel TipTap/tiptap-markdown MIT, highlight.js/lowlight BSD-3/MIT in `vendor/editor/` – Quelle `tools/editor/src.js`, neu bauen mit `tools/editor/build.sh`,
  `node_modules` nie committen).
- Editor (`views/admin/_md_editor.php`, `admin.js`): Ansichten Normal/Markdown/Vorschau, gespeichert wird immer das Markdown im
  Textfeld. Neue Markdown-Erweiterungen brauchen einen Knoten in `tools/editor/src.js` (Hinweiskasten `callout`, Baustein `include`, Bild `KbImage` mit
  `{.rahmen .mitte width=N}`, Schriftfarbe `Farbe` `[Text]{.rot}` – Palette `Markdown::FARBEN`, nie freie Farben).
- Codeblock (Wunsch 15): Sprachen in `tools/editor/languages.js` und `Markdown::CODE_LANGS` gleich halten; Ausgabe als `.term`
  (`Markdown::terminals`, Beschriftung/Zeilennummern nur in Attributen), Farben im Frontend über `highlight.bundle.js` (KbCode, lädt `app.js`).
- draw.io (Wunsch 16): `embed.diagrams.net` im Fenster (`admin.js` `openDrawio`, Herkunft prüfen), PNG mit Zeichnung (xmlpng) in `/media`,
  Markdown `{.drawio}`; CSP `frame-src` nur unter `/admin`, Besucher laden draw.io nie.
- Schlagworte: `Tags::sync` führt die Schreibweise nach (B2); Backend «Schlagworte» = `Tags::rename` (zusammenführen, Entwürfe, Weiterleitung) und `Tags::delete`.
- Kurzbeschreibung (`summary`) nur in Übersichten und `<meta description>`, nie oben im Beitrag (Wunsch 17, Fehler B1).
- Design Hell/Dunkel: Standard hell (Vorgabe Urs), dunkel nur gewählt – `theme.js` (synchron im `<head>`, `localStorage kb-theme`
  = `dark`) + `theme_toggle()`; dunkle Farben in `app.css` nur unter `[data-theme="dark"]`, kein `prefers-color-scheme`.
- **Inhalt = Markdown**, Ausgabe nur über `Domain\Markdown::toHtml` (Parsedown im Safe-Mode; Hinweiskästen, Bausteine
  `{{include:key}}` max. 3 Ebenen, Inhaltsverzeichnis). Nie HTML aus Eingaben ausgeben, `e()` für jede Ausgabe.
- **Entwurf → Veröffentlichen:** Änderungen an veröffentlichten Beiträgen liegen in `articles.draft_json`, bis jemand im Backend
  veröffentlicht (`Articles::publish` schreibt `article_revisions`; ansehen/vergleichen/wiederherstellen als Entwurf: `Articles::revisions/restoreRevision`, `Domain\Diff`). Die API (`Controller\ApiController`) schreibt **nur Entwürfe**
  und setzt `ai_revised = 1` → Vermerk `ai_note` «(Mit KI überarbeitet)» klein unter dem Beitrag (Regel von Urs: bei jedem
  Eintrag, den Claude anlegt oder bearbeitet).
- **Strenge CSP** (`script-src 'self'; style-src 'self'`): keine Inline-Skripte oder `style=`-Attribute in Views; Klassen bzw.
  `data-*` in `public/assets/app.js`/`admin.js`.
- CSRF bei jedem POST (`_csrf` bzw. Header `X-CSRF-Token`), Guards `Auth::requireStaff/requireAdmin` in jeder Backend-Methode.
- Jede Datenänderung → `Audit::log()`. Schema-Änderungen nur als neue `migrations/NNN_*.sql` (der Updater spielt sie ein).
  PDO ohne Emulation: benannte Platzhalter pro Statement nur einmal.
- Rollen: `admin` (alles), `editor` (Inhalte, Kommentare), `customer` (nur Kommentare/Konto, nie Backend).
- Anmeldung Redaktion: Passwort + TOTP oder Passkey (`Core\WebAuthn`, eigene Umsetzung ES256/RS256, Attestation none);
  Faktor bei erster Anmeldung Pflicht. Kunden: Code per Mail (`Domain\EmailCodes`).
  «90 Tage angemeldet bleiben» Redaktion: Cookie `kb_staff`, `remember_tokens.kind = 'staff'`, `Auth::resumeStaff` (in `App`, rotiert),
  Geräteliste im Profil; `Auth::revokeRemembered` bei Abmelden, Passwortwechsel, Sperre.
- Rechtliches (Wünsche 21–23): Einstellungen `imprint_url`, `article_disclaimer`, `comment_rules` (leer = aus); Kunden löschen ihr Konto selbst (`/konto/loeschen`, Kommentare und Codes mit).
- Aufrufzähler `Domain\Views`: pro Sitzung höchstens alle 30 Min., ohne Bots/Redaktion, keine IP-Adressen.
- Updater `Domain\Updater`: GitHub-Release `ursus-kb-<ver>.zip` + `.sha256` (+ `.sig` Ed25519, wenn `UpdateKey::PUBLIC_KEY`
  gesetzt), Sicherung `Domain\Backup`, Ersatz der Ordner in `Backup::CODE_DIRS`. Neue Ordner/Dateien im Hauptordner dort eintragen.

## Arbeitsweise mit Urs

- Version `JJJJ.MM.Build` in `src/Version.php` bei jeder Version erhöhen, `CHANGELOG.md` nachführen; `asset()` hängt die
  Version an CSS/JS an.
- Änderungswünsche zuerst in `docs/Aenderungswuensche.md` unter «Offen» aufnehmen, Fehler in `docs/Fehlermeldungen.md`;
  umgesetzt wird erst auf Auftrag.
- Themen für die Wissensdatenbank schreibt Claude über die API als Entwurf (`docs/API.md`); Urs gibt im Backend frei.
  Prüfungen: `GET /api/v1/reviews/due`, danach `POST /articles/{id}/review` mit Notiz.

## Testen

```bash
php tests/acceptance.php     # MySQL/MariaDB nötig (Standard: Benutzer kb/kbtest, Root ohne Passwort zum Anlegen von kb_test)
```

Erwartet: alle Prüfungen grün (aktuell 260, inkl. Passkey mit Playwright/Chromium, falls vorhanden). Neue Funktionen bekommen eine Prüfung.
