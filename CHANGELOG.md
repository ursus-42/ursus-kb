# Änderungen

## 2026.12.1010

- Impressum-Link im Fuss (neue Einstellung, wie der Datenschutz-Link) (Änderungswunsch 21).
- Kundinnen und Kunden können unter «Mein Konto» ihr Konto samt eigenen Kommentaren selbst löschen (Wunsch 22).
- Kurzer Haftungshinweis unter jedem Beitrag und Kommentarregeln beim Kommentarformular; beide Texte unter
  Einstellungen → «Inhalte und Kommentare» änderbar, leer = ausgeblendet (Wunsch 23).
- Redaktion: «90 Tage auf diesem Gerät angemeldet bleiben» bei der Anmeldung (Passwort + Faktor bzw. Passkey); Cookie
  `kb_staff` wird bei jeder Nutzung erneuert. Profil «Angemeldete Geräte» mit Abmelden einzeln/alle; Abmelden,
  Passwortwechsel und Sperren beenden gemerkte Anmeldungen (Wunsch 24, Migration 003).

## 2026.12.1009

- Schlagworte übernehmen beim Veröffentlichen die neue Schreibweise, z. B. «outlook» → «Outlook» (Fehler B2).
- Neue Seite **Backend → Schlagworte**: umbenennen (auch in Entwürfen, alte Adresse leitet weiter), auf einen vorhandenen
  Namen umbenennen führt zusammen, löschen entfernt das Schlagwort aus allen Beiträgen; protokolliert.

## 2026.12.1008

- Kurzbeschreibung nur noch in Übersichten (Kategorie, Startseite, Suche, Schlagwort) und als Beschreibung für Suchmaschinen,
  nicht mehr oben im Beitrag (Änderungswunsch 17) – behebt die doppelt angezeigte Einleitung (Fehler B1).
- «Themen» statt «Unterthemen» auf den Kacheln und der Kategorieseite (Wunsch 18).
- Alte Versionen eines Beitrags im Backend ansehen, mit der aktuellen Fassung vergleichen (entfernt/hinzugefügt farbig) und
  als Entwurf wiederherstellen (Wunsch 19). Kategorien, Schlagworte und Adresse bleiben; protokolliert.
- Kategorienwahl im Beitrag mit Filter, gewählten Kategorien als Chips (mit ×), fester Höhe und zuklappbaren
  Hauptkategorien; Enter wählt den ersten Treffer (Wunsch 20).

## 2026.12.1007

- Codeblock wie Kommandozeile (Änderungswunsch 15): Codeblöcke erscheinen als dunkles Terminal-Fenster mit Kopfzeile
  (Sprache, z. B. «PowerShell», «Eingabeaufforderung», «Bash»), Zeilennummern, farbiger Hervorhebung (highlight.js 11.11.1,
  BSD-3) und Knopf «Kopieren» (ohne Zeilennummern). Im Editor Sprachwahl am Codeblock, Tab/Shift+Tab rückt ein/aus, Farben
  schon beim Schreiben. Markdown wie bisher: ```powershell (auch ps1, cmd/bat, bash/sh, sql, json, xml/html, php, js, python, ini, yaml).
- draw.io-Zeichnungen (Änderungswunsch 16): «Einfügen → Zeichnung» öffnet draw.io (embed.diagrams.net) im Fenster;
  gespeichert wird ein PNG mit eingebetteter Zeichnung in `/media` (`![Zeichnung](/media/…){.drawio}`), im Frontend ein
  normales Bild. Bild anklicken → «Zeichnung bearbeiten». draw.io lädt nur im Backend (CSP `frame-src` nur dort).

## 2026.12.1006

- Kategorien mit eigenem Bild (Änderungswunsch 14): im Backend pro Kategorie «Ordnersymbol», «Symbol (Emoji)» oder
  «Eigenes Bild» wählen – entweder oder. Das Bild (PNG, JPG, GIF, WebP) erscheint quadratisch in den Kacheln der Startseite
  und der Unterthemen, im Kopf der Kategorieseite und in der Kategorienliste. Über die API mit `image` (Adresse aus `/media`).
- Datenbank: neue Spalte `categories.image_id` (Migration 002, spielt das Update ein).

## 2026.12.1005

- Brotkrümel als eigene Leiste unter der Kopfzeile (Änderungswunsch 13): leicht grauer Hintergrund über die ganze Breite,
  feine Linie unten, «Start» mit Haus-Symbol, aktuelle Kategorie bzw. Seite hervorgehoben, mehr Abstand zum Titel.
  Auf Beitrags-, Kategorie-, Schlagwort- und Suchseiten.

## 2026.12.1004

- Bilder bearbeiten (Änderungswunsch 9): Bild im Editor anklicken → Bildleiste mit Rahmen, Ausrichtung links/mitte/rechts,
  Originalgrösse, Beschreibung, Ersetzen und Entfernen. Markdown: `![Beschreibung](/media/…){.rahmen .mitte width=480}`.
- Bildgrösse durch Ziehen an einer Ecke, Seitenverhältnis bleibt, nie breiter als die Seite (Wunsch 10).
- Schriftfarbe mit fester Auswahl Blau, Rot, Orange, Grün, Grau – in Hell und Dunkel gut lesbar (Wunsch 11).
  Markdown: `[Text]{.rot}`; andere Angaben in geschweiften Klammern bleiben Text.
- Beiträge tragen eine Version «JJMM-N» (Monat der letzten Veröffentlichung, Anzahl Veröffentlichungen), sichtbar unter dem
  Beitrag, in der Versionsliste im Backend und als `version` in der API (Wunsch 12).
- Bilder erhalten keinen Rahmen mehr automatisch – nur noch mit «Rahmen».

## 2026.12.1003

- Editor wie Word (Änderungswunsch 6): Werkzeugleiste mit Symbolen, bleibt beim Scrollen oben; Formatvorlagen
  «Standard», «Überschrift 1–3», «Code»; aktive Formate hervorgehoben; Rückgängig/Wiederholen; Tastenkürzel wie Word
  (Strg+B/I/K/Z/Y); Text aus Word und Outlook wird beim Einfügen bereinigt (Aufzählungen werden echte Listen);
  Bilder und Screenshots per Strg+V oder Ziehen direkt hochgeladen; Tabellenwerkzeuge erscheinen in der Tabelle;
  Menü «Einfügen» für Hinweiskästen, Tabelle, Codeblock, Trennlinie und Bausteine; Inhalt als Blatt dargestellt.
- Zwei Hinweiskästen direkt hintereinander werden wieder getrennt dargestellt.
- Standard-Design ist hell, auch wenn das Gerät dunkel eingestellt ist; der Umschalter wechselt zwischen Hell und Dunkel (Wunsch 7).
- Kopfzeile: Logo und Titel mit Abstand und feiner Trennlinie, Titel leichter in Grau, Logo grösser; auf dem Handy nur
  das Logo. Neue Einstellung «Titel neben dem Logo anzeigen» (Wunsch 8).

## 2026.12.1002

- Editor umschaltbar: «Normal» (wie Word), «Markdown» und «Vorschau» statt Markdown und Vorschau nebeneinander. Gespeichert
  wird weiterhin Markdown; Hinweiskästen, Tabellen, Bilder und Bausteine sind im normalen Editor bedienbar. Die Ansicht merkt
  sich der Browser. Editor-Bündel (TipTap, MIT) liegt im Paket, kein fremder Server (Änderungswunsch 5).
- Hell/Dunkel: Umschalter in der Kopfzeile und im Backend (Automatisch → Hell → Dunkel), Wahl im Browser gemerkt (Wunsch 1).
- API: Kategorien anlegen und ändern (`POST /categories`, `PUT /categories/{id}`), Weiterleitungen auflisten und – auch
  mehrere auf einmal – anlegen (`GET/POST /redirects`) (Wünsche 2 und 3).
- Backend: Weiterleitungen als Liste einfügen («alte Adresse ; neue Adresse» pro Zeile), mehrere Entwürfe in der
  Beitragsliste auswählen und gemeinsam veröffentlichen (Wünsche 3 und 4).

## 2026.12.1001 – erste Version

- Öffentliches Frontend: Suche mit Vorschlägen, Themenbereiche, Schlagworte, Kategorien mit Unterkategorien,
  Beiträge in mehreren Kategorien, Inhaltsverzeichnis, Hinweiskästen, Aufrufzähler, Sitemap.
- Kommentare nur mit bestätigter Mailadresse (Code per Mail) oder Kundenkonto, Freischaltung durch die Redaktion.
- Backend: Beiträge (Markdown, Vorschau, Entwurf/Veröffentlichen, Versionen, Prüfung), Kategorien, Bausteine (Includes),
  Bilder, Kommentare, Benutzer, Einstellungen, API-Schlüssel, Weiterleitungen, Protokoll.
- Anmeldung mit Passkey oder Passwort + TOTP, Wiederherstellungscodes.
- API für Entwürfe (Claude), Vermerk «(Mit KI überarbeitet)».
- Installationsskript, Selbst-Aktualisierung über GitHub-Releases oder git, Sicherung vor jedem Update.
