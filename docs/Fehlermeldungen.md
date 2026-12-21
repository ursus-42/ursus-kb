# Fehlermeldungen

## Offen

| Nr. | Datum | Fehler und Ursache | Stand |
| --- | --- | --- | --- |

## Erledigt

| Nr. | Datum | Fehler | Version |
| --- | --- | --- | --- |
| B2 | 21.12.2026 | **Schreibweise eines Schlagworts lässt sich nicht ändern:** `Tags::sync` sucht das Schlagwort über den Slug und übernimmt den vorhandenen Namen; «Outlook» bleibt so «outlook», solange irgendein Beitrag das alte Schlagwort hat (betrifft die aus phpMyFAQ übernommenen kleingeschriebenen: mail, outlook, microsoft 365, spam, joomla, phishing, exchange, powershell, sicherheit, spf, passwort …). Vorschlag: beim Speichern den Namen auf die neue Schreibweise nachführen; dazu im Backend eine Schlagwortliste zum Umbenennen/Zusammenführen. | 2026.12.1009 |
| B1 | 21.12.2026 | **Einleitung doppelt angezeigt** (z. B. «Windows reparieren»): die Kurzbeschreibung erscheint als Einleitung (`p.lead`) über dem Beitrag, und derselbe Text steht nochmals als erster Absatz im Inhalt. Ursache: beim Import aus phpMyFAQ bzw. bei der Überarbeitung wurde die Kurzbeschreibung aus dem ersten Absatz gebildet, der Absatz blieb im Inhalt. Betroffen: 41 von 86 Beiträgen. Lösung (Entscheid Urs): Kurzbeschreibung im Beitrag nicht mehr anzeigen (Wunsch 17), Inhalte bleiben unverändert. | 2026.12.1008 |
