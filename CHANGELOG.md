# Änderungen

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
