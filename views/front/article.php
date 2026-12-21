<?php
/** @var array $article @var string $html @var list<array> $toc @var list<array> $categories @var list<array> $path @var list<string> $tags @var list<array> $comments @var ?array $commentCode @var ?array $user */
use App\Core\Auth;
use App\Core\View;
$a = $article;
?>
<?= View::partial('partials/breadcrumbs', ['path' => $path]) ?>
<article class="wrap page article-page">
  <?php if ($a['status'] !== 'published'): ?>
    <div class="alert alert-warn" role="note"><?= icon('warn') ?><span>Vorschau – dieser Beitrag ist <?= $a['status'] === 'archived' ? 'archiviert' : 'noch nicht veröffentlicht' ?> und für Besucher nicht sichtbar.</span></div>
  <?php elseif (Auth::isStaff() && $a['draft_json'] !== null): ?>
    <div class="alert alert-warn" role="note"><?= icon('info') ?><span>Es gibt einen unveröffentlichten Entwurf. <a href="<?= url('/admin/beitraege/' . $a['id']) ?>">Im Backend ansehen</a></span></div>
  <?php endif ?>

  <div class="article-grid<?= $toc !== [] ? ' has-toc' : '' ?>">
    <div class="article-main">
      <header class="article-head">
        <h1><?= e($a['title']) ?></h1>
        <p class="article-meta">
          <span><?= icon('clock') ?> Aktualisiert am <?= fmt_date($a['updated_at']) ?></span>
          <?php if (!empty($version)): ?><span class="article-version" title="Version <?= e($version['label']) ?>: <?= (int)$version['n'] ?>. Fassung, veröffentlicht <?= e(fmt_date($version['at'])) ?>"><?= icon('doc') ?> Version <?= e($version['label']) ?></span><?php endif ?>
          <span><?= icon('eye') ?> <?= fmt_number((int)$a['views']) ?> Mal gelesen</span>
          <?php if ($comments !== []): ?><span><?= icon('chat') ?> <a href="#kommentare"><?= plural(count($comments), 'Kommentar', 'Kommentare') ?></a></span><?php endif ?>
          <?php if (Auth::isStaff()): ?><span><a href="<?= url('/admin/beitraege/' . $a['id']) ?>"><?= icon('gear') ?> Bearbeiten</a></span><?php endif ?>
        </p>
      </header>

      <div class="content">
        <?= $html ?>
      </div>

      <?php if ((int)$a['ai_revised'] === 1): ?>
        <p class="ai-note"><small><?= e(setting('ai_note') ?: '(Mit KI überarbeitet)') ?></small></p>
      <?php endif ?>
      <?php if (setting('article_disclaimer') !== ''): ?>
        <p class="disclaimer"><?= icon('info') ?> <small><?= e(setting('article_disclaimer')) ?></small></p>
      <?php endif ?>

      <footer class="article-foot">
        <?php if ($categories !== []): ?>
        <p><span class="muted">Themen:</span>
          <?php foreach ($categories as $c): ?><a class="chip" href="<?= url('/kategorie/' . $c['slug']) ?>"><?= icon('folder') ?><?= e($c['name']) ?></a><?php endforeach ?>
        </p>
        <?php endif ?>
        <?php if ($tags !== []): ?>
        <p><span class="muted">Schlagworte:</span>
          <?php foreach ($tags as $t): ?><a class="chip" href="<?= url('/schlagwort/' . slugify($t, 90)) ?>"><?= icon('tag') ?><?= e($t) ?></a><?php endforeach ?>
        </p>
        <?php endif ?>
      </footer>

      <?php if ($a['status'] === 'published' && setting('comments_enabled') === '1'): ?>
      <section class="comments" id="kommentare" aria-labelledby="h-kommentare">
        <h2 id="h-kommentare"><?= icon('chat') ?> Kommentare<?= $comments !== [] ? ' (' . count($comments) . ')' : '' ?></h2>
        <?php foreach ($comments as $c): ?>
          <div class="comment">
            <p class="comment-head"><strong><?= e($c['name']) ?></strong> <span class="muted"><?= fmt_date($c['created_at'], true) ?></span></p>
            <div class="comment-body"><?= nl2br(e($c['body'])) ?></div>
          </div>
        <?php endforeach ?>

        <?php if ($commentCode !== null): ?>
          <form class="card form" method="post" action="<?= url('/beitrag/' . $a['slug'] . '/kommentar/bestaetigen') ?>">
            <?= csrf_field() ?>
            <h3>Mailadresse bestätigen</h3>
            <p>Wir haben einen 6-stelligen Code an <strong><?= e($commentCode['email']) ?></strong> geschickt.</p>
            <label for="c-code">Code<span class="req">*</span></label>
            <input id="c-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required>
            <button class="btn btn-primary" type="submit">Bestätigen</button>
          </form>
        <?php else: ?>
          <form class="card form comment-form" method="post" action="<?= url('/beitrag/' . $a['slug'] . '/kommentar') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="back" value="<?= e('/beitrag/' . $a['slug'] . '#kommentare') ?>">
            <h3>Kommentar schreiben</h3>
            <?php if (setting('comment_rules') !== ''): ?><p class="comment-rules small"><?= e(setting('comment_rules')) ?></p><?php endif ?>
            <?php if ($user !== null): ?>
              <p class="muted">Sie schreiben als <strong><?= e($user['name']) ?></strong>.</p>
            <?php else: ?>
              <p class="muted">Ihre Mailadresse bestätigen Sie mit einem Code, den wir Ihnen schicken. Sie wird nicht veröffentlicht.
                Mit einem <a href="<?= url('/konto') ?>">Konto</a> geht es ohne Code.</p>
              <div class="row2">
                <div><label for="c-name">Name<span class="req">*</span></label><input id="c-name" name="name" maxlength="120" required value="<?= e(old('name')) ?>"></div>
                <div><label for="c-email">Mailadresse<span class="req">*</span></label><input id="c-email" type="email" name="email" maxlength="190" required value="<?= e(old('email')) ?>" autocomplete="email"></div>
              </div>
            <?php endif ?>
            <label for="c-body">Kommentar<span class="req">*</span></label>
            <textarea id="c-body" name="body" rows="4" maxlength="3000" required><?= e(old('body')) ?></textarea>
            <div class="hp" aria-hidden="true"><label for="c-web">Webseite</label><input id="c-web" name="website" tabindex="-1" autocomplete="off"></div>
            <?php if ($user === null): ?>
              <label class="check"><input type="checkbox" name="register" value="1"> Konto anlegen, damit ich beim nächsten Mal keinen Code brauche</label>
            <?php endif ?>
            <?php if (setting('comments_moderated') === '1'): ?><p class="muted small">Kommentare erscheinen nach unserer Freischaltung.</p><?php endif ?>
            <button class="btn btn-primary" type="submit"><?= $user !== null ? 'Kommentar senden' : 'Code anfordern und senden' ?></button>
          </form>
        <?php endif ?>
      </section>
      <?php endif ?>
    </div>

    <?php if ($toc !== []): ?>
    <aside class="toc" aria-label="Inhalt">
      <p class="toc-title">Inhalt</p>
      <ol>
        <?php foreach ($toc as $t): ?><li><a href="#<?= e($t['id']) ?>"><?= e($t['text']) ?></a></li><?php endforeach ?>
      </ol>
    </aside>
    <?php endif ?>
  </div>
</article>
