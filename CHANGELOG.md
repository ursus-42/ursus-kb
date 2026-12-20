# Änderungen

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
