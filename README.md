# ursus-kb – Wissensdatenbank

Öffentliche Hilfethemen für Kundinnen und Kunden der Ursus Informatik GmbH, mit Redaktion im Backend.
Einfache PHP-/MySQL-App ohne Framework und ohne Composer: hochladen, Installationsskript im Browser aufrufen, fertig.

- **Frontend** (öffentlich): Suche zuoberst als Einstieg, darunter Themenbereiche und Schlagworte; Kategorien mit
  Unterkategorien, Beiträge (ein Beitrag kann in mehreren Kategorien stehen), Aufrufzähler, Kommentare mit Mailbestätigung
  oder Kundenkonto.
- **Backend** (`/admin`): Beiträge im Editor «Normal» (wie Word) oder «Markdown» mit Vorschau, Sammel-Veröffentlichung, Entwurf → Veröffentlichen, Versionen, Bausteine
  (`{{include:schluessel}}`, an mehreren Orten wiederverwendbar), Bilder, Kommentare freischalten, Benutzer, Einstellungen,
  API-Schlüssel, Weiterleitungen, Aktualisierung, Protokoll.
- **Anmeldung Redaktion:** Passkey oder Passwort + Code aus der Authenticator-App (TOTP), Wiederherstellungscodes.
- **API** für Claude: legt Beiträge nur als **Entwurf** an, veröffentlicht wird im Backend. Siehe [`docs/API.md`](docs/API.md).
- **Selbst-Aktualisierung** aus diesem öffentlichen Repository (GitHub-Releases, Prüfsumme, optional Signatur) oder mit `git pull`.

Lizenz: GPL-3.0 (siehe `LICENSE`).

## Voraussetzungen

- PHP 8.1 oder neuer mit `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `zip`, `zlib` (empfohlen: `sodium`, `gd`, `curl`)
- MySQL 8 oder MariaDB 10.6+ (leere Datenbank mit eigenem Benutzer)
- Apache mit `mod_rewrite` (`.htaccess` wird mitgeliefert) oder nginx (siehe unten)
- HTTPS (Passkeys funktionieren nur über HTTPS)

## Installation

1. Neueste Version unter **Releases** herunterladen (`ursus-kb-<version>.zip`) und entpacken.
2. Alles per FTP/SFTP auf den Server laden.
   - **Empfohlen:** Dokumentstamm (DocumentRoot) der Domain auf den Ordner `public/` setzen.
   - Geht das beim Hoster nicht, leitet die mitgelieferte `.htaccess` im Hauptordner alles nach `public/` weiter;
     die Ordner `src`, `views`, `storage` usw. sind dann per `.htaccess` gesperrt.
3. Der Ordner `storage/` und der Hauptordner (für `config.php`) müssen für PHP beschreibbar sein.
4. `https://ihre-domain/install` aufrufen: Datenbank angeben, Namen der Seite und erstes Admin-Konto erfassen.
5. Beim ersten Anmelden richtet das Admin-Konto einen **Passkey** oder eine **Authenticator-App** ein (Pflicht).
6. Unter **Einstellungen** Mailversand (SMTP) eintragen und eine Testmail senden – ohne Mail gehen keine Kommentar-Codes raus.
7. Cronjob einrichten (täglich), z. B. `17 3 * * * php /pfad/zu/ursus-kb/cli/cron.php`.

Die Zugangsdaten zur Datenbank stehen nur in `config.php` auf dem Server (wird vom Installer angelegt, nie im Repository).
`config.php` und `storage/` bleiben bei Updates unverändert.

### nginx

Ohne `.htaccess` diese Regeln selbst setzen (Dokumentstamm = `public/`):

```nginx
root /pfad/zu/ursus-kb/public;
location / { try_files $uri /index.php?$query_string; }
location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_pass unix:/run/php/php-fpm.sock; }
```

## Aktualisieren

Unter **Backend → Aktualisierung**:

- **Nach Updates suchen** fragt die GitHub-Releases dieses Repositorys ab.
- **Jetzt aktualisieren** lädt das Paket, prüft die SHA-256-Prüfsumme (und die Signatur, falls ein Schlüssel hinterlegt ist),
  sichert Datenbank und Programm nach `storage/backups/`, ersetzt die Programmdateien, spielt neue Datenbank-Migrationen ein
  und stellt bei einem Fehler den alten Stand wieder her.
- Ist die App als **git-Klon** installiert und darf PHP `git` ausführen, geht es auch mit `git pull --ff-only`.
- **Automatisch:** In den Einstellungen «automatisch aktualisieren» einschalten – dann installiert der tägliche Cronjob neue
  Versionen. Manuell auf der Kommandozeile: `php cli/cron.php --update` (nur prüfen: `--check`).

## Neue Version veröffentlichen (Entwicklung)

1. `src/Version.php` erhöhen, `CHANGELOG.md` ergänzen, Tests laufen lassen, committen.
2. Nach `main` pushen. Nennt `src/Version.php` eine Version, für die es noch kein Release gibt, baut die GitHub Action
   `.github/workflows/release.yml` das Paket (`php tools/release.php build`), signiert es, falls das
   Repository-Secret `UPDATE_SIGNING_KEY` gesetzt ist, und legt Tag und Release mit dem Abschnitt aus `CHANGELOG.md` an
   (Voraussetzung: Settings → Actions → General → Workflow permissions = «Read and write permissions»).
   Der Text des Releases erscheint im Backend. (Von Hand: `php tools/release.php build --key=…` und die Dateien anhängen.)

**Signatur (empfohlen):** einmalig `php tools/release.php keygen`. Den öffentlichen Schlüssel in `src/UpdateKey.php` eintragen
und als Version veröffentlichen, den geheimen Schlüssel sicher ablegen (KeePass) und als Repository-Secret `UPDATE_SIGNING_KEY`
hinterlegen (GitHub → Settings → Secrets and variables → Actions) – **nie** ins Repository. Ab dann installieren
alle Installationen nur noch signierte Pakete.

## Entwicklung und Tests

```bash
php -S 127.0.0.1:8099 -t public tests/router.php      # Entwicklungsserver (KB_CONFIG=/pfad/config.php möglich)
sh tools/editor/build.sh                               # Editor-Bündel neu bauen (Node.js, nur bei Änderungen am Editor)
php tests/acceptance.php                               # Abnahmetests (braucht MySQL/MariaDB, siehe Kopf der Datei)
```

Die Tests legen die Datenbank `kb_test` neu an, starten die App aus einer Kopie, einen Ersatz für die GitHub-API und –
falls vorhanden – Chromium über Playwright für den Passkey-Test.

## Sicherheit

- Inhalte werden als Markdown gespeichert und sicher dargestellt (HTML wird escapt, `javascript:`-Links entschärft).
- Strenge Content-Security-Policy (keine Inline-Skripte), CSRF-Schutz bei jedem POST, Sitzungs-Cookies `HttpOnly`/`SameSite`.
- Passwörter mit bcrypt, TOTP-Geheimnis und SMTP-Passwort verschlüsselt, API-Schlüssel und Wiederherstellungscodes nur als Hash.
- Sperre nach 5 Fehlversuchen (15 Minuten), Mail-Codes höchstens 5 pro Stunde und Adresse.
- Aufrufzähler ohne IP-Adressen; Bots und Redaktion zählen nicht.
- Sicherheitslücken bitte nicht als öffentliches Issue melden, sondern direkt an Ursus Informatik.
