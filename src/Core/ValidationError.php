<?php
declare(strict_types=1);

namespace App\Core;

/** Fehler in einer Eingabe: wird dem Benutzer als Meldung gezeigt. */
final class ValidationError extends \RuntimeException
{
}
