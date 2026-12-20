<?php /** @var string $q */ ?>
<form class="bigsearch" action="<?= url('/suche') ?>" method="get" role="search">
  <label class="sr-only" for="q">Wonach suchen Sie?</label>
  <span class="bigsearch-ic"><?= icon('search') ?></span>
  <input id="q" type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="Wonach suchen Sie? z. B. «Passwort ändern»" autocomplete="off" data-suggest <?= !empty($autofocus) ? 'autofocus' : '' ?>>
  <button type="submit" class="btn btn-primary">Suchen</button>
</form>
