<?php /** @var list<array{0:string,1:string}> $flash */ ?>
<?php foreach ($flash as [$type, $msg]): ?>
<div class="alert alert-<?= $type === 'error' ? 'error' : 'ok' ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
  <?= icon($type === 'error' ? 'warn' : 'check') ?><span><?= e($msg) ?></span>
</div>
<?php endforeach ?>
