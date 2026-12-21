<?php
/**
 * Editor mit Umschalter Normal (WYSIWYG) / Markdown / Vorschau. Gespeichert wird immer das Markdown im Textfeld.
 * @var string $id @var string $name @var string $value @var string $label @var int $rows @var list<array> $snippets
 */
$snippets ??= [];
?>
<div class="mde" data-md-editor data-preview="<?= e(url('/admin/vorschau')) ?>">
  <div class="mde-head">
    <label for="<?= e($id) ?>" class="mde-label"><?= e($label) ?><span class="req">*</span></label>
    <div class="mde-tabs" role="tablist" aria-label="Ansicht des Editors">
      <button type="button" role="tab" data-mode="normal" aria-selected="false">Normal</button>
      <button type="button" role="tab" data-mode="markdown" aria-selected="true">Markdown</button>
      <button type="button" role="tab" data-mode="preview" aria-selected="false">Vorschau</button>
    </div>
  </div>
  <?php $b = static fn(string $md, string $ic, string $label, string $key = '', string $extra = ''): string =>
      '<button type="button" data-md="' . $md . '"' . $extra . ' title="' . e($label . ($key !== '' ? ' (' . $key . ')' : '')) . '" aria-label="' . e($label) . '">' . icon($ic) . '</button>'; ?>
  <div class="md-toolbar" role="toolbar" aria-label="Formatierung">
    <span class="tb-group mde-normal-only">
      <?= $b('undo', 'undo', 'Rückgängig', 'Strg+Z') ?><?= $b('redo', 'redo', 'Wiederholen', 'Strg+Y') ?>
    </span>
    <span class="tb-group">
      <select data-md-format aria-label="Formatvorlage" title="Formatvorlage">
        <option value="p">Standard</option>
        <option value="h2">Überschrift 1</option>
        <option value="h3">Überschrift 2</option>
        <option value="h4">Überschrift 3</option>
        <option value="codeblock">Code</option>
      </select>
    </span>
    <span class="tb-group">
      <?= $b('bold', 'bold', 'Fett', 'Strg+B', ' aria-pressed="false"') ?><?= $b('italic', 'italic', 'Kursiv', 'Strg+I', ' aria-pressed="false"') ?><?= $b('strike', 'strike', 'Durchgestrichen', 'Strg+Umschalt+S', ' aria-pressed="false"') ?><?= $b('code', 'code', 'Code im Text', 'Strg+E', ' aria-pressed="false"') ?>
    </span>
    <details class="mde-menu mde-color" title="Schriftfarbe">
      <summary aria-label="Schriftfarbe"><span class="mde-a">A</span><span class="mde-a-bar" data-farbe-now=""></span><?= icon('chevron') ?></summary>
      <div class="mde-menu-list mde-colors" role="menu">
        <?php foreach (\App\Domain\Markdown::FARBEN as $f): ?>
        <button type="button" role="menuitem" data-md="farbe" data-color="<?= e($f) ?>"><span class="sw-farbe farbe-bg-<?= e($f) ?>"></span><span class="farbe-<?= e($f) ?>"><?= e(['blau' => 'Blau', 'rot' => 'Rot', 'orange' => 'Orange', 'gruen' => 'Grün', 'grau' => 'Grau'][$f]) ?></span></button>
        <?php endforeach ?>
        <hr>
        <button type="button" role="menuitem" data-md="farbe" data-color=""><span class="sw-farbe sw-none"></span>Keine Farbe</button>
      </div>
    </details>
    <span class="tb-group">
      <?= $b('ul', 'list-ul', 'Aufzählung', '', ' aria-pressed="false"') ?><?= $b('ol', 'list-ol', 'Nummerierung', '', ' aria-pressed="false"') ?>
    </span>
    <span class="tb-group">
      <?= $b('link', 'link', 'Link', 'Strg+K', ' aria-pressed="false"') ?>
      <label class="md-upload" title="Bild einfügen (auch mit Strg+V oder Ziehen)"><?= icon('image') ?><span class="sr-only">Bild einfügen</span><input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-upload="<?= e(url('/admin/bilder')) ?>"></label>
      <?= $b('table', 'table', 'Tabelle einfügen') ?>
    </span>
    <details class="mde-menu mde-insert">
      <summary><?= icon('plus') ?> Einfügen <?= icon('chevron') ?></summary>
      <div class="mde-menu-list" role="menu">
        <button type="button" role="menuitem" data-md="callout" data-kind="HINWEIS"><span class="sw sw-info"></span>Hinweis</button>
        <button type="button" role="menuitem" data-md="callout" data-kind="TIPP"><span class="sw sw-tip"></span>Tipp</button>
        <button type="button" role="menuitem" data-md="callout" data-kind="WICHTIG"><span class="sw sw-important"></span>Wichtig</button>
        <button type="button" role="menuitem" data-md="callout" data-kind="WARNUNG"><span class="sw sw-warning"></span>Warnung</button>
        <button type="button" role="menuitem" data-md="callout" data-kind="ACHTUNG"><span class="sw sw-danger"></span>Achtung</button>
        <hr>
        <button type="button" role="menuitem" data-md="table"><?= icon('table') ?>Tabelle</button>
        <button type="button" role="menuitem" data-md="codeblock"><?= icon('code') ?>Codeblock</button>
        <button type="button" role="menuitem" data-md="hr"><?= icon('minus') ?>Trennlinie</button>
        <button type="button" role="menuitem" data-md="drawio"><?= icon('diagram') ?>Zeichnung (draw.io)</button>
        <?php if ($snippets !== []): ?>
        <hr>
        <label class="mde-menu-label"><?= icon('snippet') ?>Baustein
          <select data-md-include><option value="">auswählen …</option>
            <?php foreach ($snippets as $s): ?><option value="<?= e($s['skey']) ?>"><?= e($s['title']) ?> (<?= e($s['skey']) ?>)</option><?php endforeach ?>
          </select>
        </label>
        <?php endif ?>
      </div>
    </details>
    <span class="tb-group mde-image-tools" hidden>
      <span class="tb-label">Bild:</span>
      <button type="button" data-md="imgFrame" aria-pressed="false" title="Rahmen ein/aus">Rahmen</button>
      <button type="button" data-md="imgAlign" data-align="links" aria-pressed="false" title="Links ausrichten">Links</button>
      <button type="button" data-md="imgAlign" data-align="mitte" aria-pressed="false" title="Zentrieren">Mitte</button>
      <button type="button" data-md="imgAlign" data-align="rechts" aria-pressed="false" title="Rechts ausrichten">Rechts</button>
      <button type="button" data-md="imgSize" title="Originalgrösse (zum Verkleinern an einer Ecke ziehen)">Originalgrösse</button>
      <button type="button" data-md="imgAlt" title="Beschreibung (Alternativtext) ändern">Beschreibung …</button>
      <label class="md-upload md-text" title="Anderes Bild wählen">Ersetzen …<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-replace></label>
      <button type="button" data-md="drawioEdit" title="Zeichnung in draw.io bearbeiten" hidden>Zeichnung bearbeiten …</button>
      <button type="button" data-md="imgDelete" title="Bild entfernen">Entfernen</button>
    </span>
    <span class="tb-group mde-code-tools" hidden>
      <label class="tb-label" for="<?= e($id) ?>-lang">Code:</label>
      <select id="<?= e($id) ?>-lang" data-md-lang title="Sprache des Codeblocks (Farben und Kopfzeile)">
        <option value="">ohne Sprache</option>
        <?php foreach (\App\Domain\Markdown::CODE_LANGS as $k => $l): if ($k === 'plaintext') { continue; } ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach ?>
      </select>
      <span class="tb-hint">Tab rückt ein, Shift+Tab aus</span>
    </span>
    <span class="tb-group mde-table-tools" hidden>
      <span class="tb-label">Tabelle:</span>
      <button type="button" data-md="rowBefore" title="Zeile oberhalb einfügen">+ Zeile oben</button>
      <button type="button" data-md="rowAfter" title="Zeile unterhalb einfügen">+ Zeile unten</button>
      <button type="button" data-md="colBefore" title="Spalte links einfügen">+ Spalte links</button>
      <button type="button" data-md="colAfter" title="Spalte rechts einfügen">+ Spalte rechts</button>
      <button type="button" data-md="delrow" title="Zeile löschen">− Zeile</button>
      <button type="button" data-md="delcol" title="Spalte löschen">− Spalte</button>
      <button type="button" data-md="deltable" title="Ganze Tabelle löschen">Tabelle löschen</button>
    </span>
  </div>
  <div class="mde-visual content" hidden></div>
  <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= (int)$rows ?>" class="mono mde-source"><?= e($value) ?></textarea>
  <div class="mde-preview content preview-box" hidden aria-live="polite"></div>
  <details class="help small">
    <summary>Hilfe zum Editor</summary>
    <p><strong>Normal</strong> bearbeitet den Text wie in Word (Strg+B fett, Strg+I kursiv, Strg+K Link, Strg+Z/Y rückgängig/wiederholen;
      Bilder und Screenshots mit Strg+V oder per Ziehen; Text aus Word und Outlook wird beim Einfügen bereinigt). Steht der Cursor in einer Tabelle,
      erscheinen die Tabellenwerkzeuge; ein angeklicktes Bild zeigt die Bildwerkzeuge (Rahmen, Ausrichtung, Beschreibung) und lässt sich an
      den Ecken grösser oder kleiner ziehen. <strong>Markdown</strong> zeigt die gespeicherte Form, <strong>Vorschau</strong> zeigt
      den Beitrag wie öffentlich (mit eingebundenen Bausteinen). Die gewählte Ansicht merkt sich der Browser.</p>
    <p>Markdown: <code>## Zwischentitel</code>, <code>**fett**</code>, <code>*kursiv*</code>, <code>- Liste</code>, <code>1. Liste</code>, <code>[Text](https://…)</code>,
      <code>![Beschreibung](/media/…)</code>, Tabellen mit <code>| a | b |</code>, Code mit <code>```</code>.<br>
      Hinweiskasten: <code>&gt; [!HINWEIS]</code> bzw. TIPP, WICHTIG, WARNUNG, ACHTUNG – Folgezeilen mit <code>&gt;</code>.<br>
      Baustein einbinden: <code>{{include:schluessel}}</code> auf eigener Zeile.<br>
      Bild mit Rahmen, zentriert, 480 px breit: <code>![Text](/media/…){.rahmen .mitte width=480}</code>; Schriftfarbe: <code>[Text]{.rot}</code>
      (blau, rot, orange, gruen, grau).</p>
  </details>
</div>
