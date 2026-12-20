<?php
declare(strict_types=1);

namespace App;

/**
 * Öffentlicher Ed25519-Schlüssel (Base64) zum Prüfen der Update-Pakete. Leer = nur Prüfsumme.
 * Erzeugen: php tools/release.php keygen (der geheime Schlüssel bleibt ausserhalb des Repositorys).
 */
final class UpdateKey
{
    public const PUBLIC_KEY = '';
}
