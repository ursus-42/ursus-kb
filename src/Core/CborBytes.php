<?php
declare(strict_types=1);

namespace App\Core;

final class CborBytes
{
    public function __construct(public readonly string $data)
    {
    }
}
