# Änderungswünsche

## Offen

| Nr. | Datum | Wunsch | Stand |
| --- | --- | --- | --- |
| 1 | 20.12.2026 | **Hell/Dunkel wählbar:** Besucherinnen und Besucher wählen im Frontend helles oder dunkles Design (Umschalter in der Kopfzeile; Standard = Einstellung des Geräts; Wahl merken, z. B. im Browser). | aufgenommen |
| 2 | 20.12.2026 | **Kategorien über die API anlegen** (Import aus phpMyFAQ): `POST /api/v1/categories` (Name, Beschreibung, übergeordnete Kategorie), damit die Struktur nicht von Hand nachgebaut werden muss. | aufgenommen (Vorschlag Claude) |
| 3 | 20.12.2026 | **Weiterleitungen in Mengen:** alte phpMyFAQ-Adressen (86) per API oder CSV-Import statt einzeln im Backend. | aufgenommen (Vorschlag Claude) |
| 4 | 20.12.2026 | **Mehrere Entwürfe auf einmal veröffentlichen** (Auswahl in der Beitragsliste), z. B. nach dem Import. | aufgenommen (Vorschlag Claude) |
| 5 | 20.12.2026 | **Editor umschaltbar:** im Backend zwischen Markdown-Ansicht und normalem Editor (WYSIWYG, wie Word) wechseln – nicht nebeneinander, sondern ein Umschalter. Gespeichert wird weiterhin Markdown (API und Bausteine `{{include:…}}`, Hinweiskästen müssen im normalen Editor bedienbar bleiben). Vorschlag: Editor-Bibliothek vendored in `public/assets/vendor/` (kein CDN, CSP ohne Inline-Skripte); die heutige Vorschau entfällt bzw. wird zur Ansicht «Vorschau». | aufgenommen |

## Erledigt

| Nr. | Datum | Wunsch | Version |
| --- | --- | --- | --- |
