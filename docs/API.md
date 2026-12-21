# API (Version 1)

Für Programme wie Claude: Beiträge als **Entwurf** anlegen und ändern, Bilder hochladen, Prüfungen festhalten.
**Veröffentlichen geht nur im Backend** – jede Änderung über die API wartet dort auf Freigabe.

- Basis: `https://<ihre-domain>/api/v1`
- Anmeldung: Header `Authorization: Bearer kb_…` (Schlüssel unter Backend → API-Schlüssel, wird nur einmal angezeigt,
  gespeichert ist nur der Hash; Widerruf jederzeit)
- Daten: JSON (`Content-Type: application/json`), UTF-8
- Fehler: `{"error": "…"}` mit Status 401 (Schlüssel), 404 (nicht gefunden), 422 (ungültige Angaben)
- Jede Änderung landet im Protokoll als `api:<Name des Schlüssels>`.
- Über die API angelegte oder geänderte Beiträge tragen immer den Vermerk «(Mit KI überarbeitet)» (`ai_revised: true`);
  er erscheint klein unter dem Beitrag. Im Backend lässt er sich ausschalten.

## Endpunkte

| Methode | Pfad | Zweck |
| --- | --- | --- |
| GET | `/status` | Verbindung testen: `{ok, version, site, token}` |
| GET | `/categories` | Alle Kategorien mit `id`, `parent_id`, `name`, `slug`, `icon`, `image` (Adresse oder `null`), `path` («E-Mail › Outlook») |
| POST | `/categories` | Kategorie anlegen (201): `{"name": "Client V20", "parent": "3cx-telefonie", "description": "…", "icon": "📞", "position": 2}` – `parent` als ID oder Slug, leer/`null` = oberste Ebene |
| PUT | `/categories/{id}` | Kategorie ändern (nur die mitgeschickten Felder); Zirkel → 422. Darstellung: `"image": "/media/<sha256>.png"` (zuerst über `/media` hochladen; `null` entfernt) oder `"icon": "📞"` – das eine ersetzt das andere |
| GET | `/redirects` | Weiterleitungen mit `source`, `target`, `hits` |
| POST | `/redirects` | Weiterleitung anlegen: `{"source": "/content/4/89/de/alt.html", "target": "/beitrag/neu"}` oder mehrere `{"items": [{…}, …]}` (höchstens 500, alles oder nichts) → `{ok, added}` (201). Bei vollständigen Adressen zählt nur der Pfad. |
| GET | `/articles?q=&status=` | Beiträge (Übersicht), optional Suche und Status `draft`/`published`/`archived` |
| GET | `/articles/{id}` | Ein Beitrag: Übersicht + `published` (öffentlicher Stand) + `working` (Entwurf, sonst = published) |
| POST | `/articles` | Neuen Beitrag als Entwurf anlegen (201) |
| PUT | `/articles/{id}` | Beitrag ändern – bei veröffentlichten nur als Entwurf, öffentlich bleibt der alte Stand |
| POST | `/articles/{id}/review` | Inhaltliche Prüfung festhalten: `{"note": "Links geprüft"}` (Notiz Pflicht) |
| GET | `/reviews/due` | Beiträge, deren Prüfung fällig ist (Abstand in den Einstellungen, Standard 6 Monate) |
| GET | `/snippets` | Bausteine mit `key`, `title`, `include` (`{{include:key}}`) |
| GET | `/snippets/{key}` | Ein Baustein mit Inhalt |
| POST | `/media` | Bild hochladen: Formular-Feld `file` oder JSON `{"name": "bild.png", "data": "<base64>"}` → `{url, absolute_url, width, height}` |
| POST | `/preview` | Markdown darstellen: `{"body": "…"}` → `{html, warnings}` |

### Beitrag (POST/PUT)

```json
{
  "title": "Outlook-Regeln prüfen",
  "summary": "Weiterleitungen nach einem Hack finden.",
  "body": "## Regeln öffnen\n\n…\n\n{{include:support}}",
  "tags": ["Outlook", "Regeln"],
  "categories": ["outlook", 3],
  "slug": "outlook-regeln-pruefen"
}
```

- `summary`: Kurzbeschreibung (1–2 Sätze) – erscheint nur in Übersichten und für Suchmaschinen, nicht im Beitrag. Die Einleitung gehört deshalb in den Inhalt (`body`).
- `categories`: IDs oder Slugs. Veröffentlichen braucht mindestens eine Kategorie.
- `slug` optional (sonst aus dem Titel). Wird die Adresse eines veröffentlichten Beitrags geändert, leitet die alte weiter.
- Bei PUT nur die Felder schicken, die sich ändern.
- Einzelner Beitrag: `version` = `{n, label, at}` (Label «JJMM-N»), `null` solange nie veröffentlicht.
- Antwort: Übersicht des Beitrags plus `warnings` (z. B. «Baustein «x» gibt es nicht.»).

## Inhalt (Markdown)

Üblicher Markdown-Umfang (Zwischentitel `##`/`###`, Listen, Tabellen, Code, Links, Bilder). HTML wird **nicht** übernommen,
sondern als Text angezeigt. Dazu:

- **Hinweiskästen:** `> [!HINWEIS]`, `> [!TIPP]`, `> [!WICHTIG]`, `> [!WARNUNG]`, `> [!ACHTUNG]` (auch englisch NOTE, TIP,
  IMPORTANT, WARNING, CAUTION), jeweils gefolgt von Zeilen mit `> Text`.
- **Bausteine:** `{{include:schluessel}}` bindet einen Baustein ein (bis 3 Ebenen, Zirkel werden erkannt).
- **Inhaltsverzeichnis:** erscheint automatisch ab drei Zwischentiteln `##`.
- **Bilder:** zuerst über `/media` hochladen, dann `![Beschreibung](/media/…)`. Optional dahinter `{.rahmen}`,
  `{.links}`/`{.mitte}`/`{.rechts}` und `width=480`, z. B. `![Fenster](/media/…){.rahmen .mitte width=480}`.
- **Schriftfarbe:** `[Text]{.rot}` – nur `blau`, `rot`, `orange`, `gruen`, `grau`.
- **Code:** Codeblock mit Sprache, z. B. ```powershell, ```cmd, ```bash, ```sql, ```json, ```xml, ```php, ```javascript,
  ```python, ```ini, ```yaml – erscheint als Terminal mit Farben und Zeilennummern; ohne Sprache ohne Farben.
- **Zeichnungen:** draw.io-PNG aus `/media` mit `{.drawio}`, z. B. `![Netzwerk](/media/…){.drawio}` (im Backend bearbeitbar).
- Beiträge an Kundinnen und Kunden in der **Sie-Form**.

## Beispiel

```bash
curl -s https://kb.example.ch/api/v1/articles \
  -H "Authorization: Bearer $KB_TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"Drucker offline","body":"## Ursache\n\n…","categories":["drucker-und-scanner"]}'
```
