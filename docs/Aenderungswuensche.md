# Änderungswünsche

## Offen

| Nr. | Datum | Wunsch | Stand |
| --- | --- | --- | --- |
| 14 | 21.12.2026 | **Eigenes Bild für Kategorien:** statt eines Symbols (Emoji) wahlweise ein eigenes Bild pro Kategorie hochladen – entweder Symbol oder Bild. Vorschlag: im Backend bei der Kategorie «Symbol» oder «Bild» wählen, Bild (PNG/JPG/WebP/SVG nur bereinigt bzw. ohne SVG) wird quadratisch zugeschnitten/verkleinert angezeigt (Kacheln Startseite und Unterthemen, Kopf der Kategorieseite); ohne beides wie heute das Ordnersymbol. Auch über die API setzbar (`image` = Adresse aus `/media`). | aufgenommen |

## Erledigt

| Nr. | Datum | Wunsch | Stand |
| --- | --- | --- | --- |
| 13 | 20.12.2026 | **Brotkrümel (Kategorienpfad) abgrenzen:** der Pfad «Start › 3CX Telefonie › …» über dem Beitragstitel hebt sich zu wenig ab. Vorschlag: eigene schmale Leiste direkt unter der Kopfzeile (weisser bzw. leicht getönter Hintergrund, feine Linie unten, ganze Breite), Pfad darin klein mit Haus-Symbol und Pfeilen ›, aktuelle Kategorie hervorgehoben; danach mehr Abstand zum Titel. Gleich auf Kategorie-, Schlagwort- und Suchseiten. | erledigt (2026.12.1005) |
| 12 | 20.12.2026 | **Beiträge versionieren:** sichtbare Versionsnummer «JJMM-N» pro Beitrag (Monat der letzten Veröffentlichung + Anzahl Veröffentlichungen, z. B. 2612-3), unter dem Beitrag und in der Versionsliste im Backend (Entscheid Urs: Version pro Beitrag, keine feste Beitragsnummer). | erledigt (2026.12.1004) |
| 9 | 20.12.2026 | **Bilder bearbeiten:** im Editor ein Bild anklicken → kleine Bildleiste: Rahmen (an/aus), Ausrichtung (links/mitte/rechts), Grösse zurücksetzen, Beschreibung (Alternativtext) ändern, Bild ersetzen/entfernen. Vorschlag Speicherung: Markdown-Erweiterung nach dem Bild, z. B. `![Text](/media/…){.rahmen .mitte width=480}` – Ausgabe über `Markdown::toHtml` als Klassen bzw. `width`-Attribut (CSP: keine `style`-Attribute). | erledigt (2026.12.1004) |
| 10 | 20.12.2026 | **Bildgrösse durch Ziehen:** Bilder im Editor an einer Ecke ziehen zum Vergrössern/Verkleinern (Seitenverhältnis bleibt, höchstens Blattbreite); gespeichert als `width=…` (siehe Nr. 9), auf dem Handy nie breiter als der Bildschirm. | erledigt (2026.12.1004) |
| 11 | 20.12.2026 | **Schriftfarbe:** Text im Editor einfärben. Vorschlag: feste Auswahl passend zum Design (z. B. Blau, Rot, Orange, Grün, Grau) statt freier Farbwahl – gut lesbar in Hell und Dunkel, einheitlich über alle Beiträge. Speicherung als Markdown-Erweiterung, z. B. `[wichtiger Text]{.rot}`, Ausgabe als `<span class="farbe-rot">`. | erledigt (2026.12.1004) |
| 7 | 20.12.2026 | **Standard-Design hell:** ohne eigene Wahl zeigt die Seite das helle Design (heute: Einstellung des Geräts). Dunkel nur, wenn Besucherinnen und Besucher es im Umschalter wählen. Vorschlag: Umschalter nur noch Hell/Dunkel, Wahl «Automatisch» entfällt oder wird optional in den Einstellungen. | erledigt (2026.12.1003) |
| 8 | 20.12.2026 | **Kopfzeile schöner:** Logo und Titel kleben aneinander («URSUS INFORMATIK GmbH» + «Wissensdatenbank»). Vorschlag: Logo, dann eine feine senkrechte Trennlinie mit Abstand, danach der Titel in leichterer Schrift und Grau (z. B. «Wissensdatenbank» bzw. «Hilfe-Center»); Logo etwas grösser (ca. 40–44 px), Kopfzeile etwas höher; auf dem Handy nur Logo, Titel darunter klein bzw. ausgeblendet. Optional Einstellung «Titel neben dem Logo anzeigen». | erledigt (2026.12.1003) |
| 6 | 20.12.2026 | **Editor wie Word:** Einträge leicht bauen, Bedienung möglichst wie Microsoft Word. Vorschlag: Werkzeugleiste mit Symbolen statt Text, bleibt beim Scrollen oben sichtbar; Formatvorlagen-Auswahl («Standard», «Überschrift 1–3»); aktive Formate hervorgehoben (z. B. «F» gedrückt im fetten Text); Rückgängig/Wiederholen; Tastenkürzel wie Word (Strg+B/I/U/K, Strg+Z/Y); Text aus Word/Outlook einfügen mit bereinigter Formatierung; Bilder und Screenshots per Strg+V oder Ziehen direkt hochladen; Tabellen mit Menü an der Tabelle; Hinweiskasten und Baustein über eine Auswahl «Einfügen»; Inhalt als weisses Blatt dargestellt. Gespeichert wird weiterhin Markdown. «Normal» wird die Standardansicht, Markdown bleibt für Spezialfälle. | erledigt (2026.12.1003) |
| 1 | 20.12.2026 | **Hell/Dunkel wählbar:** Besucherinnen und Besucher wählen im Frontend helles oder dunkles Design (Umschalter in der Kopfzeile; Standard = Einstellung des Geräts; Wahl merken, z. B. im Browser). | erledigt (2026.12.1002) |
| 2 | 20.12.2026 | **Kategorien über die API anlegen** (Import aus phpMyFAQ): `POST /api/v1/categories` (Name, Beschreibung, übergeordnete Kategorie), damit die Struktur nicht von Hand nachgebaut werden muss. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 3 | 20.12.2026 | **Weiterleitungen in Mengen:** alte phpMyFAQ-Adressen (86) per API oder CSV-Import statt einzeln im Backend. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 4 | 20.12.2026 | **Mehrere Entwürfe auf einmal veröffentlichen** (Auswahl in der Beitragsliste), z. B. nach dem Import. | erledigt (2026.12.1002) (Vorschlag Claude) |
| 5 | 20.12.2026 | **Editor umschaltbar:** im Backend zwischen Markdown-Ansicht und normalem Editor (WYSIWYG, wie Word) wechseln – nicht nebeneinander, sondern ein Umschalter. Gespeichert wird weiterhin Markdown (API und Bausteine `{{include:…}}`, Hinweiskästen müssen im normalen Editor bedienbar bleiben). Vorschlag: Editor-Bibliothek vendored in `public/assets/vendor/` (kein CDN, CSP ohne Inline-Skripte); die heutige Vorschau entfällt bzw. wird zur Ansicht «Vorschau». | erledigt (2026.12.1002) |

| Nr. | Datum | Wunsch | Version |
| --- | --- | --- | --- |
