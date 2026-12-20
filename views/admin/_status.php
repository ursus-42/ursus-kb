<?php /** @var array $a */ ?>
<?php if ($a['status'] === 'draft'): ?><span class="badge badge-info"><?= icon('doc') ?> Entwurf</span>
<?php elseif ($a['status'] === 'archived'): ?><span class="badge"><?= icon('x') ?> Archiviert</span>
<?php else: ?><span class="badge badge-ok"><?= icon('check') ?> Veröffentlicht</span><?php if ($a['draft_json'] !== null): ?> <span class="badge badge-warn"><?= icon('warn') ?> Änderung offen</span><?php endif ?>
<?php endif ?>
