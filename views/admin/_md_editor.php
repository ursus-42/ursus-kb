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
  <div class="md-toolbar" role="toolbar" aria-label="Formatierung">
    <button type="button" data-md="h2" title="Zwischentitel">H2</button>
    <button type="button" data-md="h3" title="Untertitel">H3</button>
    <button type="button" data-md="bold" title="Fett"><b>F</b></button>
    <button type="button" data-md="italic" title="Kursiv"><i>K</i></button>
    <button type="button" data-md="ul" title="Liste">• Liste</button>
    <button type="button" data-md="ol" title="Nummerierte Liste">1. Liste</button>
    <button type="button" data-md="link" title="Link">Link</button>
    <button type="button" data-md="code" title="Code (Auswahl: im Text, sonst Block)">Code</button>
    <button type="button" data-md="table" title="Tabelle">Tabelle</button>
    <span class="mde-normal-only">
      <button type="button" data-md="row" title="Zeile unterhalb einfügen">+ Zeile</button>
      <button type="button" data-md="col" title="Spalte rechts einfügen">+ Spalte</button>
      <button type="button" data-md="delrow" title="Zeile löschen">− Zeile</button>
      <button type="button" data-md="delcol" title="Spalte löschen">− Spalte</button>
    </span>
    <span class="md-sep"></span>
    <button type="button" data-md="callout" data-kind="HINWEIS">Hinweis</button>
    <button type="button" data-md="callout" data-kind="TIPP">Tipp</button>
    <button type="button" data-md="callout" data-kind="WARNUNG">Warnung</button>
    <button type="button" data-md="callout" data-kind="ACHTUNG">Achtung</button>
    <span class="md-sep"></span>
    <label class="md-upload">Bild …<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-upload="<?= e(url('/admin/bilder')) ?>"></label>
    <?php if ($snippets !== []): ?>
    <select data-md-include aria-label="Baustein einfügen"><option value="">Baustein …</option>
      <?php foreach ($snippets as $s): ?><option value="<?= e($s['skey']) ?>"><?= e($s['title']) ?> (<?= e($s['skey']) ?>)</option><?php endforeach ?>
    </select>
    <?php endif ?>
  </div>
  <div class="mde-visual content" hidden></div>
  <textarea id="<?= e($id) ?>" name="<?= e($name) ?>" rows="<?= (int)$rows ?>" class="mono mde-source"><?= e($value) ?></textarea>
  <div class="mde-preview content preview-box" hidden aria-live="polite"></div>
  <details class="help small">
    <summary>Hilfe zum Editor</summary>
    <p><strong>Normal</strong> bearbeitet den Text wie in Word, <strong>Markdown</strong> zeigt die gespeicherte Form, <strong>Vorschau</strong> zeigt
      den Beitrag wie öffentlich (mit eingebundenen Bausteinen). Die gewählte Ansicht merkt sich der Browser.</p>
    <p>Markdown: <code>## Zwischentitel</code>, <code>**fett**</code>, <code>*kursiv*</code>, <code>- Liste</code>, <code>1. Liste</code>, <code>[Text](https://…)</code>,
      <code>![Beschreibung](/media/…)</code>, Tabellen mit <code>| a | b |</code>, Code mit <code>```</code>.<br>
      Hinweiskasten: <code>&gt; [!HINWEIS]</code> bzw. TIPP, WICHTIG, WARNUNG, ACHTUNG – Folgezeilen mit <code>&gt;</code>.<br>
      Baustein einbinden: <code>{{include:schluessel}}</code> auf eigener Zeile.</p>
  </details>
</div>
