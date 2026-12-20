<?php
declare(strict_types=1);

namespace App\Core;

/** Bricht die Verarbeitung ab und leitet weiter. */
final class Redirect extends \RuntimeException
{
    public function __construct(public readonly string $to)
    {
        parent::__construct('redirect');
    }
}
