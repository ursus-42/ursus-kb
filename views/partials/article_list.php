<?php /** @var list<array<string,mixed>> $articles */ ?>
<ul class="alist">
<?php foreach ($articles as $a): ?>
  <li>
    <a href="<?= url('/beitrag/' . $a['slug']) ?>">
      <?= icon('doc') ?>
      <span class="alist-text">
        <span class="alist-title"><?= e($a['title']) ?></span>
        <?php if (!empty($a['excerpt'])): ?><span class="alist-sub"><?= $a['excerpt'] ?></span>
        <?php elseif ($a['summary'] !== ''): ?><span class="alist-sub"><?= e($a['summary']) ?></span><?php endif ?>
      </span>
    </a>
  </li>
<?php endforeach ?>
</ul>
