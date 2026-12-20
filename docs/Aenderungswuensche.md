# Änderungswünsche

## Offen

| Nr. | Datum | Wunsch | Stand |
| --- | --- | --- | --- |

## Erledigt

| Nr. | Datum | Wunsch | Stand |
| --- | --- | --- | --- |
| 6 | 20.12.2026 | **Editor wie Word:** Einträge leicht bauen, Bedienung möglichst wie Microsoft Word. Vorschlag: Werkzeugleiste mit Symbolen statt Text, bleibt beim Scrollen oben sichtbar; Formatvorlagen-Auswahl («Standard», «Überschrift 1–3»); aktive Formate hervorgehoben (z. B. «F» gedrückt im fetten Text); Rückgängig/Wiederholen; Tastenkürzel wie Word (Strg+B/I/U/K, Strg+Z/Y); Text aus Word/Outlook einfügen mit bereinigter Formatierung; Bilder und Screenshots per Strg+V oder Ziehen direkt hochladen; Tabellen mit Menü an der Tabelle; Hinweiskasten und Baustein über eine Auswahl «Einfügen»; Inhalt als weisses Blatt dargestellt. Gespeichert wird weiterhin Markdown. «Normal» wird die Standardansicht, Markdown bleibt für Spezialfälle. | erledigt (2026.12.1003) |
| 1 | 20.12.2026 | **Hell/Dunkel wählbar:** Besucherinnen und Besucher wählen im Frontend helles oder dunkles Design (Umschalter in der Kopfzeile; Standard = Einstellung des Geräts; Wahl merken, z. B. im Browser). | erledigt (2026.12.1002) |
| 2 | 20.12.2026 | **Kategorien über die API anlegen** (Import aus phpMyFAQ): `POST /api/v1/categories` (Name, Beschreibung, übergeordnete Kategorie), damit die Struktur nicht von Hand nachgebaut werden muss. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 3 | 20.12.2026 | **Weiterleitungen in Mengen:** alte phpMyFAQ-Adressen (86) per API oder CSV-Import statt einzeln im Backend. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 4 | 20.12.2026 | **Mehrere Entwürfe auf einmal veröffentlichen** (Auswahl in der Beitragsliste), z. B. nach dem Import. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 5 | 20.12.2026 | **Editor umschaltbar:** im Backend zwischen Markdown-Ansicht und normalem Editor (WYSIWYG, wie Word) wechseln – nicht nebeneinander, sondern ein Umschalter. Gespeichert wird weiterhin Markdown (API und Bausteine `{{include:…}}`, Hinweiskästen müssen im normalen Editor bedienbar bleiben). Vorschlag: Editor-Bibliothek vendored in `public/assets/vendor/` (kein CDN, CSP ohne Inline-Skripte); die heutige Vorschau entfällt bzw. wird zur Ansicht «Vorschau». | erledigt (2026.12.1002) |

| Nr. | Datum | Wunsch | Version |
| --- | --- | --- | --- |
